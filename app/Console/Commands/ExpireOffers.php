<?php

namespace App\Console\Commands;

use App\Services\OrderWorkflow;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Q4, T3.6: open price offers past `valid_until` expire, and their orders
 * go back to Menunggu penawaran. Scheduled hourly in routes/console.php;
 * the host's cron must run `php artisan schedule:run` every minute (T7.1).
 */
#[Signature('offers:expire')]
#[Description('Tandai penawaran harga yang lewat masa berlaku sebagai kedaluwarsa')]
class ExpireOffers extends Command
{
    public function handle(OrderWorkflow $workflow): int
    {
        $count = $workflow->expireOffers();

        $this->info($count === 0 ? 'Tidak ada penawaran yang kedaluwarsa.' : "{$count} penawaran ditandai kedaluwarsa.");

        return self::SUCCESS;
    }
}
