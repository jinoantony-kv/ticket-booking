<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Jobs\SendSimulatedPaymentWebhook;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Local-only: lets the playground ask the simulated provider to send its webhook. The browser cannot
 * sign webhooks itself without exposing the secret, so the signed request is sent from a queued job.
 */
class DevPaymentSimulationController extends Controller
{
    public function __invoke(Request $request, Payment $payment): JsonResponse
    {
        abort_unless($payment->booking->user_id === $request->user()->id, 403);
        abort_unless($payment->status === PaymentStatus::Pending, 409, 'This payment has already been processed.');

        $outcome = $request->validate([
            'outcome' => ['required', Rule::in(['succeeded', 'failed'])],
        ])['outcome'];

        SendSimulatedPaymentWebhook::dispatch($payment, succeeded: $outcome === 'succeeded');

        return response()->json(['message' => 'The simulated provider will send the webhook shortly.'], 202);
    }
}
