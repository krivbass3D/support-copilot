<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Krivbass3d\SupportCopilot\Answering\AnswerService;

/**
 * POST /support-copilot/ask {question, locale?} → answer with citations and
 * product facts. Stateless and rate limited (see "limits" in the config).
 */
class AskController
{
    public function __invoke(Request $request, AnswerService $service): JsonResponse
    {
        /** @var list<string> $locales */
        $locales = (array) config('support-copilot.locales');

        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:'.(int) config('support-copilot.answering.max_question_chars', 500)],
            'locale' => ['nullable', 'string', Rule::in($locales)],
        ]);

        $answer = $service->ask((string) $data['question'], (string) ($data['locale'] ?? $locales[0] ?? 'de'));

        return response()->json($answer->toArray(withDebug: (bool) config('app.debug')));
    }
}
