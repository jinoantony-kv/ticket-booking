<?php

namespace App\Console\Commands;

use App\Jobs\SendSimulatedPaymentWebhook;
use App\Models\Payment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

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

        $response = (new SendSimulatedPaymentWebhook($payment, succeeded: ! $this->option('fail')))->send();

        $this->line("Webhook responded with HTTP {$response->status()}.");

        return $response->successful() ? self::SUCCESS : self::FAILURE;
    }
}
