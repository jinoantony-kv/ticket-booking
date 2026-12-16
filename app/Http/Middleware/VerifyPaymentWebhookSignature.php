<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects payment webhooks whose HMAC-SHA256 signature does not match, or that are too old to be
 * anything but a replay. The signature covers "{timestamp}.{raw body}".
 */
class VerifyPaymentWebhookSignature
{
    public const string SIGNATURE_HEADER = 'X-Payment-Signature';

    public const string TIMESTAMP_HEADER = 'X-Payment-Timestamp';

    /**
     * How far (in seconds) the timestamp may be from the current time.
     */
    public const int TOLERANCE_SECONDS = 300;

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $timestamp = $request->header(self::TIMESTAMP_HEADER);
        $signature = $request->header(self::SIGNATURE_HEADER);

        abort_if(
            ! is_string($timestamp) || ! ctype_digit($timestamp) || ! is_string($signature),
            401,
            'Missing webhook signature.',
        );

        abort_if(
            abs(now()->getTimestamp() - (int) $timestamp) > self::TOLERANCE_SECONDS,
            401,
            'Webhook timestamp is outside the allowed window.',
        );

        abort_unless(
            hash_equals(self::sign($request->getContent(), (int) $timestamp), $signature),
            401,
            'Invalid webhook signature.',
        );

        return $next($request);
    }

    /**
     * Compute the signature the payment provider sends for the given body and timestamp.
     */
    public static function sign(string $payload, int $timestamp): string
    {
        $secret = config('services.payments.webhook_secret');

        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('PAYMENT_WEBHOOK_SECRET is not configured.');
        }

        return hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
    }
}
