<?php

declare(strict_types=1);

namespace App\Services\Exports;

use Carbon\Carbon;

class ExportBrandingService
{
    // Color Tokens (HEX)
    public const COLOR_NAVY = '#050B50';
    public const COLOR_BLUE = '#0737A6';
    public const COLOR_CYAN = '#00C8F8';
    public const COLOR_INK = '#0F172A';
    public const COLOR_MUTED = '#64748B';
    public const COLOR_SURFACE = '#FFFFFF';
    public const COLOR_SURFACE_ALT = '#F8FAFC';
    public const COLOR_BORDER = '#E2E8F0';
    public const COLOR_SUCCESS = '#15803D';
    public const COLOR_WARNING = '#B45309';
    public const COLOR_DANGER = '#B91C1C';

    // Color Tokens for PhpSpreadsheet (ARGB format: AARRGGBB)
    public const ARGB_NAVY = 'FF050B50';
    public const ARGB_BLUE = 'FF0737A6';
    public const ARGB_CYAN = 'FF00C8F8';
    public const ARGB_INK = 'FF0F172A';
    public const ARGB_MUTED = 'FF64748B';
    public const ARGB_WHITE = 'FFFFFFFF';
    public const ARGB_SURFACE_ALT = 'FFF8FAFC';
    public const ARGB_BORDER = 'FFE2E8F0';
    public const ARGB_SUCCESS = 'FF15803D';
    public const ARGB_WARNING = 'FFB45309';
    public const ARGB_DANGER = 'FFB91C1C';

    // Corporate Identity
    public const COMPANY_NAME = 'ASATECHUB';
    public const TAGLINE = 'Technology • Reliability • Customer Satisfaction';
    public const POSITIONING = 'Your Partner for Computer Products and ICT Solutions';
    public const LOCATION = 'Kaduna State, Nigeria';
    public const DOMAIN = 'asatechub.com';

    // Disclosures & Governance Policies
    public const DISCLOSURE_CATEGORY_ATTRIBUTION = "Sales are grouped by each product's current category. Historical category changes are not preserved in this report. Unassigned products appear under Uncategorized.";
    public const DISCLOSURE_COST_BASIS_METHODOLOGY = "Estimated gross profit and margin calculations use current catalog cost prices. Historical acquisition cost at the time of sale is not preserved in the current schema. Products without a recorded cost price are marked unrecorded rather than assuming 0 cost.";
    public const DISCLOSURE_LEDGER_SEPARATION = "Product order payments only. Future service repair and maintenance payments will be tracked on an independent ledger in accordance with corporate accounting policy.";
    public const DISCLOSURE_AUDIT_RETENTION = "Audit retention duration remains under review. Existing audit records are preserved, and no automated deletion, pruning or archival is authorized.";

    /**
     * Format a given date/time in WAT (Africa/Lagos) timezone.
     */
    public static function formatWat(mixed $date = null, string $format = 'd M Y, H:i:s \W\A\T'): string
    {
        $timezone = 'Africa/Lagos';

        if ($date === null) {
            return now($timezone)->format($format);
        }

        if ($date instanceof Carbon) {
            return $date->copy()->setTimezone($timezone)->format($format);
        }

        return Carbon::parse((string) $date)->setTimezone($timezone)->format($format);
    }
}
