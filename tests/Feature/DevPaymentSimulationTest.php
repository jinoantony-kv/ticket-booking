<?php

use App\Enums\PaymentStatus;
use App\Jobs\SendSimulatedPaymentWebhook;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('owner can ask the simulated provider to send a webhook', function (string $outcome, bool $succeeded) {
    Queue::fake();
    $payment = Payment::factory()->create();
    Sanctum::actingAs($payment->booking->user);

    $this->postJson("/api/dev/payments/{$payment->provider_reference}/simulate", ['outcome' => $outcome])
        ->assertAccepted();

    Queue::assertPushed(SendSimulatedPaymentWebhook::class, fn ($job) => $job->payment->is($payment)
        && $job->succeeded === $succeeded);
})->with([
    'success' => ['succeeded', true],
    'failure' => ['failed', false],
]);

test('other users cannot trigger the webhook', function () {
    Queue::fake();
    $payment = Payment::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/dev/payments/{$payment->provider_reference}/simulate", ['outcome' => 'succeeded'])
        ->assertForbidden();

    Queue::assertNothingPushed();
});

test('processed payments cannot be simulated again', function () {
    Queue::fake();
    $payment = Payment::factory()->create(['status' => PaymentStatus::Succeeded]);
    Sanctum::actingAs($payment->booking->user);

    $this->postJson("/api/dev/payments/{$payment->provider_reference}/simulate", ['outcome' => 'succeeded'])
        ->assertConflict();

    Queue::assertNothingPushed();
});

test('the playground page is served outside production', function () {
    $this->withoutVite();

    $this->get('/playground')->assertOk()->assertSee('Booking playground');
});
