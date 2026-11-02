<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\OrderExpiryService;
use Illuminate\Console\Command;

class ExpireUnpaidOrdersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'orders:expire-unpaid';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Expire overdue awaiting-payment orders and release reserved inventory atomically';

    /**
     * Execute the console command.
     */
    public function handle(OrderExpiryService $expiryService): int
    {
        $this->info('Checking for overdue awaiting-payment orders...');

        $expiredCount = $expiryService->expireOverdueOrders();

        if ($expiredCount > 0) {
            $this->info("Successfully expired {$expiredCount} overdue order(s) and released reserved inventory.");
        } else {
            $this->line('No overdue awaiting-payment orders found.');
        }

        return Command::SUCCESS;
    }
}
