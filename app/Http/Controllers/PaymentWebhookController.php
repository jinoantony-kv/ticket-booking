<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Receives payment results from the (simulated) payment provider. The signature is verified by the
 * VerifyPaymentWebhookSignature middleware before this runs.
 */
class PaymentWebhookController extends Controller
{
    public const string TYPE_SUCCEEDED = 'payment.succeeded';

    public const string TYPE_FAILED = 'payment.failed';

    public function __invoke(Request $request): Response
    {
        $webhook = $request->validate([
            'id' => ['required', 'string'],
            'type' => ['required', Rule::in([self::TYPE_SUCCEEDED, self::TYPE_FAILED])],
            'data.reference' => ['required', 'string'],
            'data.amount' => ['required', 'numeric'],
        ]);

        DB::transaction(function () use ($webhook) {
            $payment = Payment::query()
                ->where('provider_reference', $webhook['data']['reference'])
                ->lockForUpdate()
                ->firstOrFail();

            // Providers redeliver webhooks; anything already handled is acknowledged and ignored.
            if ($payment->status !== PaymentStatus::Pending) {
                return;
            }

            abort_unless(
                number_format((float) $webhook['data']['amount'], 2, '.', '') === $payment->amount,
                422,
                'Amount does not match the payment.',
            );

            $booking = Booking::query()->lockForUpdate()->findOrFail($payment->booking_id);

            if ($webhook['type'] === self::TYPE_FAILED) {
                $payment->update(['status' => PaymentStatus::Failed, 'payload' => $webhook]);
                $booking->releaseHold(BookingStatus::Failed);

                return;
            }

            if ($booking->confirm()) {
                $payment->update(['status' => PaymentStatus::Succeeded, 'payload' => $webhook]);

                return;
            }

            // The seats are gone (or the booking was cancelled / already paid): simulate a refund.
            $payment->update(['status' => PaymentStatus::Refunded, 'payload' => $webhook]);
            Log::info('Simulated refund for payment that could not be applied to its booking.', [
                'payment_reference' => $payment->provider_reference,
                'booking_id' => $booking->id,
                'booking_status' => $booking->status->value,
            ]);
        });

        return response()->noContent();
    }
}
