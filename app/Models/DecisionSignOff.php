<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class DecisionSignOff extends Model
{
    use HasFactory;

    public const STATUS_UNSIGNED = 'unsigned';
    public const STATUS_SIGNED_OFF = 'signed_off';

    public const DECISION_SERVICE_PAYMENT_TIMING = 'service_payment_timing';
    public const DECISION_DIAGNOSIS_FEE = 'diagnosis_fee';
    public const DECISION_COLLECTION_VERIFICATION = 'collection_verification';
    public const DECISION_DELIVERY_PARTNER_FEES = 'delivery_partner_fees';
    public const DECISION_BIN_LOCATIONS = 'bin_locations';
    public const DECISION_QUOTE_VALIDITY = 'quote_validity';
    public const DECISION_BULK_DISCOUNT = 'bulk_discount';
    public const DECISION_MINIMUM_QUANTITY = 'minimum_quantity';

    public const EIGHT_DECISIONS = [
        self::DECISION_SERVICE_PAYMENT_TIMING => [
            'title' => 'Service Payment Timing',
            'recommended' => 'pay-on-ready',
            'options' => ['pay-on-ready', 'pay-before-work'],
            'description' => 'Determines whether service payment is requested upon job completion (pay-on-ready) or before repairs begin (pay-before-work).',
        ],
        self::DECISION_DIAGNOSIS_FEE => [
            'title' => 'Diagnosis Fee on Declined Estimate',
            'recommended' => 'fee_credited_if_repair_proceeds',
            'options' => ['fee_credited_if_repair_proceeds', 'no_fee', 'fee_not_credited'],
            'description' => 'Determines inspection/diagnosis fee policy when customer declines a repair estimate.',
        ],
        self::DECISION_COLLECTION_VERIFICATION => [
            'title' => 'Customer In-Store Collection Verification Method',
            'recommended' => 'single_use_collection_code',
            'options' => ['single_use_collection_code', 'reference_and_id', 'reference_only'],
            'description' => 'Verification standard required for releasing collected orders and repaired equipment.',
        ],
        self::DECISION_DELIVERY_PARTNER_FEES => [
            'title' => 'Delivery Partner Model and Fee Architecture',
            'recommended' => 'in_house_local_plus_manual_courier_flat_fees',
            'options' => ['in_house_local_plus_manual_courier_flat_fees', 'collection_only_outside_local'],
            'description' => 'Delivery execution model: in-house local dispatch and manual external courier handover with flat rate zones.',
        ],
        self::DECISION_BIN_LOCATIONS => [
            'title' => 'Warehouse Bin Location Management',
            'recommended' => 'none_at_launch',
            'options' => ['none_at_launch', 'zone_shelf_bin_structured'],
            'description' => 'Whether physical bin tracking is printed on pick lists at launch or omitted for simple inventory.',
        ],
        self::DECISION_QUOTE_VALIDITY => [
            'title' => 'Institutional Quote Validity Period',
            'recommended' => 'fixed_default_plus_per_quote_override',
            'options' => ['fixed_default_plus_per_quote_override', 'per_quote_only_discretionary'],
            'description' => 'Default validity window for sent institutional quotes, with locked sent version immutability.',
        ],
        self::DECISION_BULK_DISCOUNT => [
            'title' => 'Bulk and Institutional Pricing Discount Model',
            'recommended' => 'no_automatic_discount_per_line_pricing',
            'options' => ['no_automatic_discount_per_line_pricing', 'tiered_quantity_matrix'],
            'description' => 'Whether bulk quotes use discretionary admin per-line unit pricing or automatic percentage discounting.',
        ],
        self::DECISION_MINIMUM_QUANTITY => [
            'title' => 'Minimum Quantity Threshold for Quote Requests',
            'recommended' => 'no_enforced_minimum_at_launch',
            'options' => ['no_enforced_minimum_at_launch', 'per_quote_minimum_threshold'],
            'description' => 'Whether quote requests enforce a minimum quantity barrier or allow single-unit high-value institutional requests.',
        ],
    ];

    protected $fillable = [
        'decision_key',
        'title',
        'description',
        'recommended_option',
        'options',
        'selected_option',
        'status',
        'signed_by',
        'signed_at',
        'signoff_notes',
    ];

    protected $casts = [
        'options' => 'array',
        'signed_at' => 'datetime',
    ];

    public function signedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function isSignedOff(): bool
    {
        return $this->status === self::STATUS_SIGNED_OFF && !empty($this->selected_option);
    }

    /**
     * Formal Owner sign-off action.
     */
    public function signOff(string $selectedOption, User $signer, ?string $notes = null): void
    {
        if (!in_array($selectedOption, $this->options, true)) {
            throw new InvalidArgumentException("Selected option [{$selectedOption}] is not valid for decision [{$this->decision_key}].");
        }

        $oldValues = $this->toArray();

        $this->update([
            'selected_option' => $selectedOption,
            'status' => self::STATUS_SIGNED_OFF,
            'signed_by' => $signer->id,
            'signed_at' => now(),
            'signoff_notes' => $notes,
        ]);

        AuditLog::record(
            action: 'decision.signed_off',
            auditable: $this,
            oldValues: $oldValues,
            newValues: $this->fresh()->toArray(),
            userId: $signer->id
        );
    }
}
