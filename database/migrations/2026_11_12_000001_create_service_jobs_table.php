<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('service_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('customer_phone');

            // Hardware details
            $table->string('category'); // laptops, desktops, projectors, printers, accessories, other_ict
            $table->string('device_brand');
            $table->string('device_model');
            $table->string('serial_number')->nullable();
            $table->string('service_type'); // repair, maintenance, troubleshooting, software_setup
            $table->text('reported_fault');
            $table->text('accessories_included')->nullable();

            // Operational status
            $table->string('status')->default('booked');
            $table->string('priority')->default('standard'); // standard, urgent
            $table->foreignId('assigned_technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();

            // Safe diagnostic tracking flag (zero plaintext passcodes)
            $table->boolean('device_passcode_provided')->default(false);
            $table->text('diagnostic_notes')->nullable();
            $table->text('cancellation_reason')->nullable();

            $table->softDeletes();
            $table->timestamps();

            $table->index(['status', 'priority']);
            $table->index('assigned_technician_id');
            $table->index(['customer_email', 'customer_phone']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_jobs');
    }
};
