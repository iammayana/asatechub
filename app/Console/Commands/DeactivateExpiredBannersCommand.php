<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BannerManagementService;
use Illuminate\Console\Command;

/**
 * Scheduled command that deactivates active homepage banners past expiry_date (Africa/Lagos).
 */
class DeactivateExpiredBannersCommand extends Command
{
    protected $signature = 'banners:deactivate-expired';

    protected $description = 'Deactivate any active homepage banners whose expiry_date has passed.';

    public function handle(BannerManagementService $banners): int
    {
        $count = $banners->deactivateExpired();
        $this->info("Deactivated {$count} expired banner(s).");

        return self::SUCCESS;
    }
}
