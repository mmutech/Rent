<?php

namespace App\Http\Controllers\Payments;

use App\Actions\Bookings\ManageBookingReservation;
use App\Actions\Payments\ProcessPaymentWebhook;
use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\PaymentProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class PaymentWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        string $provider,
        ProcessPaymentWebhook $processor,
        ManageBookingReservation $reservations,
    ): JsonResponse {
        $model = PaymentProvider::query()->where('slug', $provider)->first()
            ?? PaymentProvider::query()->where('driver', $provider)->first();

        if (! $model) {
            return response()->json(['message' => 'Unknown payment provider.'], 404);
        }

        try {
            $handled = $processor->handle($model, $request);
        } catch (PaymentGatewayException $e) {
            $status = $e->getCode() === 401 ? 401 : 422;

            return response()->json(['message' => $e->getMessage()], $status);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Unable to process webhook at this time.'], 500);
        }

        $reservations->expireDue();

        return response()->json(['received' => true, 'handled' => $handled]);
    }
}
