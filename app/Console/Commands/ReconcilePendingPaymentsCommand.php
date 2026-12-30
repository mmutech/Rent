<?php

namespace App\Console\Commands;

use App\Actions\Payments\ReconcilePendingPayments;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payments:reconcile-pending')]
#[Description('Verify recent pending online gateway payments and secure matching bookings')]
class ReconcilePendingPaymentsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ReconcilePendingPayments $reconciler): int
    {
        $completed = $reconciler->sweepPending();

        $this->info("Settled {$completed} pending payment(s).");

        return self::SUCCESS;
    }
}
