<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;

/**
 * POST /support-copilot/ask {question, locale?, order?, email?} → answer with
 * citations, product facts and order cards. Rate limited (see "limits").
 *
 * Who is asking is decided here, never by the model: the signed-in user of
 * the session, or a guest whose order number + e-mail match (failed checks
 * are limited per IP), otherwise anonymous.
 */
class AskController
{
    public function __invoke(Request $request, AnswerService $service, OrderGateway $orders): JsonResponse
    {
        /** @var list<string> $locales */
        $locales = (array) config('support-copilot.locales');

        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:'.(int) config('support-copilot.answering.max_question_chars', 500)],
            'locale' => ['nullable', 'string', Rule::in($locales)],
            'order' => ['nullable', 'string', 'max:20', 'required_with:email'],
            'email' => ['nullable', 'string', 'email', 'max:255', 'required_with:order'],
        ]);

        $locale = (string) ($data['locale'] ?? $locales[0] ?? 'de');
        $customer = CustomerContext::anonymous();

        if ($request->user() !== null) {
            $customer = CustomerContext::user((int) $request->user()->getAuthIdentifier());
        } elseif (filled($data['order'] ?? null)) {
            $key = 'support-copilot-orders:'.$request->ip();
            $maxAttempts = max(1, (int) config('support-copilot.orders.guest_attempts_per_minute', 5));

            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                return response()->json(['message' => 'Too many attempts.'], 429, ['Retry-After' => RateLimiter::availableIn($key)]);
            }

            $reference = $orders->verifyGuest((string) $data['order'], (string) $data['email']);

            if ($reference === null) {
                RateLimiter::hit($key, 60);

                return response()->json($service->verificationFailed($locale)->toArray(withDebug: (bool) config('app.debug')));
            }

            $customer = CustomerContext::guestOrder($reference);
        }

        $answer = $service->ask((string) $data['question'], $locale, $customer);

        return response()->json($answer->toArray(withDebug: (bool) config('app.debug')));
    }
}
