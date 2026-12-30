<?php

namespace App\Http\Middleware;

use App\Actions\Bookings\ManageBookingReservation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ExpireStaleBookingReservations
{
    /**
     * Expire overdue unpaid reservations before handling the request so bookings and
     * property availability stay accurate even outside the scheduler.
     *
     * Webhook and callback routes verify first so a just-settled payment can secure its
     * booking before overdue reservations are swept.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('webhooks.payment', 'payment.callback')) {
            $lock = Cache::lock('booking-reservation-expiry-sweep', 30);

            if ($lock->get()) {
                try {
                    app(ManageBookingReservation::class)->expireDue();
                } finally {
                    $lock->release();
                }
            }
        }

        return $next($request);
    }
}
