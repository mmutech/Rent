<?php

namespace App\Console\Commands;

use App\Actions\Bookings\ManageBookingReservation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bookings:expire-reservations')]
#[Description('Expire unpaid booking reservations after 30 minutes and return properties to available')]
class ExpireBookingReservations extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ManageBookingReservation $reservations): int
    {
        $expiredCount = $reservations->expireDue();

        $this->info("Expired {$expiredCount} unpaid reservation(s).");

        return self::SUCCESS;
    }
}
