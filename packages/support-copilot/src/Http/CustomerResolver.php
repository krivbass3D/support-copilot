<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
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
        return $this->resolveWith($request, (string) ($request->validated('order') ?? ''), (string) ($request->validated('email') ?? ''));
    }

    /**
     * Handoff and operator replies: the widget sends the guest check it holds
     * in memory as {guest: {order, email}}. A missing or failed check means
     * anonymous, so a verified guest's conversation stays closed to the token alone.
     *
     * @param  array<string, mixed>  $guest  validated "guest" payload
     *
     * @throws ThrottleRequestsException too many failed guest checks
     */
    public function resolveGuestPayload(Request $request, array $guest): CustomerContext
    {
        return $this->resolveWith($request, (string) ($guest['order'] ?? ''), (string) ($guest['email'] ?? ''))
            ?? CustomerContext::anonymous();
    }

    /**
     * Validation rules for the optional {guest: {order, email}} payload.
     *
     * @return array<string, mixed>
     */
    public static function guestRules(): array
    {
        return [
            'guest' => ['nullable', 'array'],
            'guest.order' => ['nullable', 'string', 'max:20', 'required_with:guest.email'],
            'guest.email' => ['nullable', 'string', 'email', 'max:255', 'required_with:guest.order'],
        ];
    }

    /**
     * @throws ThrottleRequestsException
     */
    private function resolveWith(Request $request, string $order, string $email): ?CustomerContext
    {
        if ($request->user() !== null) {
            return CustomerContext::user((int) $request->user()->getAuthIdentifier());
        }

        if ($order === '') {
            return CustomerContext::anonymous();
        }

        $key = 'support-copilot-orders:'.$request->ip();
        $maxAttempts = max(1, (int) config('support-copilot.orders.guest_attempts_per_minute', 5));

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            throw new ThrottleRequestsException('Too many attempts.', headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }

        $reference = $this->orders->verifyGuest($order, $email);

        if ($reference === null) {
            RateLimiter::hit($key, 60);

            return null;
        }

        return CustomerContext::guestOrder($reference);
    }
}
