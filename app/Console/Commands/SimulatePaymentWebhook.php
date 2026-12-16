<?php

namespace App\Console\Commands;

use App\Http\Controllers\PaymentWebhookController;
use App\Http\Middleware\VerifyPaymentWebhookSignature;
use App\Models\Payment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

#[Signature('payments:simulate {reference : The payment reference returned by the pay endpoint} {--fail : Simulate a declined payment}')]
#[Description('Act as the payment provider: send a signed webhook for a payment to this application')]
class SimulatePaymentWebhook extends Command
{
    public function handle(): int
    {
        $payment = Payment::query()->where('provider_reference', $this->argument('reference'))->first();

        if (! $payment) {
            $this->error('No payment found with that reference.');

            return self::FAILURE;
        }

        $body = json_encode([
            'id' => 'evt_'.Str::random(24),
            'type' => $this->option('fail')
                ? PaymentWebhookController::TYPE_FAILED
                : PaymentWebhookController::TYPE_SUCCEEDED,
            'data' => [
                'reference' => $payment->provider_reference,
                'amount' => $payment->amount,
            ],
        ], JSON_THROW_ON_ERROR);
        $timestamp = now()->getTimestamp();

        $response = Http::withHeaders([
            VerifyPaymentWebhookSignature::TIMESTAMP_HEADER => (string) $timestamp,
            VerifyPaymentWebhookSignature::SIGNATURE_HEADER => VerifyPaymentWebhookSignature::sign($body, $timestamp),
        ])
            ->acceptJson()
            ->withBody($body, 'application/json')
            ->post(route('webhooks.payments'));

        $this->line("Webhook responded with HTTP {$response->status()}.");

        return $response->successful() ? self::SUCCESS : self::FAILURE;
    }
}
