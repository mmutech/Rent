<?php

namespace App\Http\Controllers\Payments;

use App\Actions\Bookings\ManageBookingReservation;
use App\Actions\Payments\ReconcilePendingPayments;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentCallbackController extends Controller
{
    public function __invoke(
        Request $request,
        string $provider,
        ReconcilePendingPayments $reconciler,
        ManageBookingReservation $reservations,
    ): RedirectResponse {
        $model = PaymentProvider::query()->where('slug', $provider)->first()
            ?? PaymentProvider::query()->where('driver', $provider)->first();

        if (! $model) {
            return redirect()->route('login');
        }

        $reference = $request->query('reference') ?? $request->query('trxref');

        $payment = is_string($reference) && $reference !== ''
            ? Payment::query()
                ->where('payment_provider_id', $model->id)
                ->where(function ($query) use ($reference): void {
                    $query->where('reference_number', $reference)
                        ->orWhere('gateway_reference', $reference);
                })
                ->first()
            : null;

        if (! $payment) {
            return redirect()->route('payment.index')
                ->with('error', 'Payment reference could not be found for this provider.');
        }

        $settled = $reconciler->reconcile($payment, force: true);

        if (! $settled) {
            $payment->refresh();
        }

        $reservations->expireDue();
        $payment->refresh();

        if ($payment->status === Payment::STATUS_COMPLETED) {
            return redirect()
                ->route('payment.show', $payment)
                ->with('success', 'Payment confirmed! Your booking reservation is now secured.');
        }

        return redirect()
            ->route('payment.gateway', $payment)
            ->with($settled ? 'success' : 'info', $settled
                ? 'Payment confirmed.'
                : 'We could not confirm payment yet. If you have already transferred the funds, click "Check Payment Status" in a moment.');
    }
}
