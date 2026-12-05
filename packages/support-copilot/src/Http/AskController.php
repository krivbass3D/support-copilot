<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\JsonResponse;
use Krivbass3d\SupportCopilot\Answering\AnswerService;

/**
 * POST /support-copilot/ask {question, locale?, order?, email?} → answer with
 * citations, product facts and order cards. Rate limited (see "limits").
 */
class AskController
{
    public function __invoke(AskRequest $request, AnswerService $service, CustomerResolver $customers): JsonResponse
    {
        $locale = $request->answerLocale();
        $customer = $customers->resolve($request);

        $answer = $customer === null
            ? $service->verificationFailed($locale)
            : $service->ask($request->question(), $locale, $customer);

        return response()->json($answer->toArray(withDebug: (bool) config('app.debug')));
    }
}
