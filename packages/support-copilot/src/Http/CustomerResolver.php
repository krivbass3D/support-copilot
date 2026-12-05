<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\RateLimiter;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;

/**
 * Who is asking is decided here, never by the model: the signed-in user of
 * the session, or a guest whose order number + e-mail match (failed checks
 * are limited per IP), otherwise anonymous.
 */
class CustomerResolver
{
    public function __construct(private readonly OrderGateway $orders) {}

    /**
     * @return CustomerContext|null null when the guest check failed
     *
     * @throws ThrottleRequestsException too many failed guest checks
     */
    public function resolve(AskRequest $request): ?CustomerContext
    {
        if ($request->user() !== null) {
            return CustomerContext::user((int) $request->user()->getAuthIdentifier());
        }

        $order = (string) ($request->validated('order') ?? '');

        if ($order === '') {
            return CustomerContext::anonymous();
        }

        $key = 'support-copilot-orders:'.$request->ip();
        $maxAttempts = max(1, (int) config('support-copilot.orders.guest_attempts_per_minute', 5));

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            throw new ThrottleRequestsException('Too many attempts.', headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }

        $reference = $this->orders->verifyGuest($order, (string) $request->validated('email'));

        if ($reference === null) {
            RateLimiter::hit($key, 60);

            return null;
        }

        return CustomerContext::guestOrder($reference);
    }
}
