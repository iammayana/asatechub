<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LaunchSetting extends Model
{
    use HasFactory;

    public const STATUS_MISSING = 'missing';
    public const STATUS_CONFIGURED = 'configured';
    public const STATUS_VERIFIED = 'verified';

    public const GROUP_BUSINESS = 'business';
    public const GROUP_BANK = 'bank';
    public const GROUP_DELIVERY = 'delivery';
    public const GROUP_POLICY = 'policy';
    public const GROUP_QUOTES_STOCK = 'quotes_stock';
    public const GROUP_BRANDING = 'branding';
    public const GROUP_CONTENT = 'content';

    protected $fillable = [
        'key',
        'group',
        'label',
        'value',
        'is_secret',
        'is_required_for_launch',
        'status',
        'help_text',
        'updated_by',
    ];

    protected $casts = [
        'is_secret' => 'boolean',
        'is_required_for_launch' => 'boolean',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get value safely, masking secrets (e.g., bank accounts) unless explicit unmasking is permitted.
     */
    public function getSafeValue(bool $allowUnmask = false): ?string
    {
        if ($this->value === null || $this->value === '') {
            return null;
        }

        if ($this->is_secret && !$allowUnmask) {
            $len = strlen($this->value);
            if ($len >= 4) {
                return '••••' . substr($this->value, -4);
            }
            return '••••';
        }

        return $this->value;
    }

    /**
     * Check if this setting is considered missing.
     */
    public function isMissing(): bool
    {
        return $this->status === self::STATUS_MISSING || empty(trim((string)$this->value));
    }

    /**
     * Get a setting value by key, supporting both dot-notation and underscore formats.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        $setting = static::where('key', $key)->first();
        if ($setting && $setting->value !== null && $setting->value !== '') {
            return $setting->value;
        }

        // Support dot vs underscore aliases (e.g. bank.name vs bank_name)
        $altKey = str_contains($key, '.') ? str_replace('.', '_', $key) : str_replace('_', '.', $key);
        $altSetting = static::where('key', $altKey)->first();
        if ($altSetting && $altSetting->value !== null && $altSetting->value !== '') {
            return $altSetting->value;
        }

        return $default;
    }

    /**
     * Set a launch setting value safely, creating with default label/group if missing.
     */
    public static function set(string $key, ?string $value, ?string $group = null, ?string $label = null): void
    {
        $setting = static::where('key', $key)->first();
        if ($setting) {
            $setting->value = $value;
            $setting->status = empty(trim((string)$value)) ? self::STATUS_MISSING : self::STATUS_CONFIGURED;
            $setting->save();
            return;
        }

        static::create([
            'key' => $key,
            'group' => $group ?? self::GROUP_BUSINESS,
            'label' => $label ?? ucwords(str_replace(['.', '_'], ' ', $key)),
            'value' => $value,
            'status' => empty(trim((string)$value)) ? self::STATUS_MISSING : self::STATUS_CONFIGURED,
        ]);
    }

    /**
     * Check if bank details are configured for checkout.
     */
    public static function areBankDetailsConfigured(): bool
    {
        $bankName = static::get('bank.name') ?? static::get('bank_name');
        $accountName = static::get('bank.account_name') ?? static::get('account_name');
        $accountNumber = static::get('bank.account_number') ?? static::get('account_number');

        return !empty(trim((string)$bankName)) &&
               !empty(trim((string)$accountName)) &&
               !empty(trim((string)$accountNumber));
    }

    /**
     * Atomically retrieves the configured receiving bank details in a single query.
     * Returns null if any required field is missing or empty.
     *
     * @return array{bank_name: string, account_name: string, account_number: string}|null
     */
    public static function getActiveBankSnapshot(): ?array
    {
        $settings = static::whereIn('key', [
            'bank_name', 'bank.name',
            'account_name', 'bank.account_name',
            'account_number', 'bank.account_number',
        ])->get()->keyBy('key');

        $bankName = $settings->get('bank_name')?->value
            ?? $settings->get('bank.name')?->value;
        $accountName = $settings->get('account_name')?->value
            ?? $settings->get('bank.account_name')?->value;
        $accountNumber = $settings->get('account_number')?->value
            ?? $settings->get('bank.account_number')?->value;

        if (empty(trim((string)$bankName)) || empty(trim((string)$accountName)) || empty(trim((string)$accountNumber))) {
            return null;
        }

        return [
            'bank_name' => trim((string)$bankName),
            'account_name' => trim((string)$accountName),
            'account_number' => trim((string)$accountNumber),
        ];
    }
}
