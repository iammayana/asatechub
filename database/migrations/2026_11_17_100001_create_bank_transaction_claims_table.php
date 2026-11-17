<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Creates the shared atomic credit-claim registry across retail orders and service repairs.
     */
    public function up(): void
    {
        Schema::create('bank_transaction_claims', function (Blueprint $table) {
            $table->id();

            // Canonical unhashed identifier: sprintf('%s:%s:%s', strtolower($bank), $sanitizedAccount, strtoupper($txId))
            // Enforces that one real bank credit cannot be credited more than once across the entire platform.
            $table->string('claim_identifier', 255)->unique('uq_bank_transaction_claim_identifier');

            // Polymorphic claimable reference: 'order' or 'service_job'
            $table->string('claimable_type', 50);
            $table->unsignedBigInteger('claimable_id');
            $table->string('reference', 50); // ASH-YYYY-XXXX or SRV-YYYY-XXXX

            // Bank statement details independently verified by staff
            $table->string('receiving_bank_name', 100);
            $table->string('receiving_account_number', 50);
            $table->string('bank_transaction_id', 100);
            $table->unsignedBigInteger('verified_amount_kobo');

            // Staff user who performed independent bank verification
            $table->foreignId('claimed_by_id')
                ->constrained('users')
                ->onDelete('restrict');
            $table->timestamp('claimed_at')->useCurrent();

            // Immutability: Reversal transitions status to 'reversed' but retains the row and unique constraint permanently.
            $table->enum('status', ['active', 'reversed'])->default('active');
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('restrict');
            $table->text('reversal_reason')->nullable();

            // Reassignment audit trail: tracks provenance if an Owner reassigns a credit
            $table->foreignId('reassigned_from_id')
                ->nullable()
                ->constrained('bank_transaction_claims')
                ->onDelete('restrict');
            $table->text('reassignment_reason')->nullable();

            $table->index(['claimable_type', 'claimable_id'], 'idx_btc_claimable');
            $table->index('reference', 'idx_btc_reference');
            $table->index('status', 'idx_btc_status');
        });

        // Historical Backfill: Safely seed existing approved retail credits into bank_transaction_claims
        $this->backfillHistoricalRetailCredits();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_transaction_claims');
    }

    /**
     * Safely backfills legacy retail approved credit records with strict fail-closed validation.
     */
    private function backfillHistoricalRetailCredits(): void
    {
        if (!Schema::hasTable('payment_verifications') || !Schema::hasTable('orders')) {
            return;
        }

        // 1. Collision Pre-Check on Historical Data
        $duplicates = DB::table('payment_verifications')
            ->select('approved_credit_identifier', DB::raw('count(*) as count'))
            ->where('action', 'approved')
            ->whereNotNull('approved_credit_identifier')
            ->where('approved_credit_identifier', '!=', '')
            ->groupBy('approved_credit_identifier')
            ->having('count', '>', 1)
            ->get();

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot backfill bank_transaction_claims: Historical duplicate approved_credit_identifier detected in payment_verifications: ' .
                $duplicates->pluck('approved_credit_identifier')->implode(', ')
            );
        }

        // 2. Anomaly Audit: Log approved records lacking reliable transaction identity without synthesizing 'UNKNOWN'
        $anomalies = DB::table('payment_verifications')
            ->where('action', 'approved')
            ->where(function ($q) {
                $q->whereNull('approved_credit_identifier')
                    ->orWhere('approved_credit_identifier', '')
                    ->orWhereNull('bank_transaction_id')
                    ->orWhere('bank_transaction_id', '');
            })
            ->get(['id', 'order_id', 'receiving_bank_name', 'receiving_account_number']);

        if ($anomalies->isNotEmpty()) {
            Log::warning('Historical retail approved credits lacking verifiable bank transaction identifiers skipped from auto-backfill: ' . $anomalies->pluck('id')->implode(', '));
        }

        // 3. Exact Canonical Backfill (Only records with valid non-empty identifier and real transaction ID)
        DB::statement("
            INSERT INTO `bank_transaction_claims` (
                `claim_identifier`,
                `claimable_type`,
                `claimable_id`,
                `reference`,
                `receiving_bank_name`,
                `receiving_account_number`,
                `bank_transaction_id`,
                `verified_amount_kobo`,
                `claimed_by_id`,
                `claimed_at`,
                `status`
            )
            SELECT
                pv.approved_credit_identifier,
                'order',
                pv.order_id,
                o.reference,
                pv.receiving_bank_name,
                pv.receiving_account_number,
                pv.bank_transaction_id,
                pv.verified_amount_kobo,
                pv.staff_id,
                pv.verified_at,
                'active'
            FROM `payment_verifications` pv
            JOIN `orders` o ON o.id = pv.order_id
            WHERE pv.action = 'approved'
              AND pv.approved_credit_identifier IS NOT NULL
              AND pv.approved_credit_identifier != ''
              AND pv.bank_transaction_id IS NOT NULL
              AND pv.bank_transaction_id != ''
        ");
    }
};
