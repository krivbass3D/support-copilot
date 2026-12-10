<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\JsonResponse;
use Krivbass3d\SupportCopilot\Conversations\Chat;

/**
 * POST /support-copilot/ask {question, locale?, order?, email?, conversation?}
 * → answer with citations, product facts, order cards and the conversation
 * token for follow-up questions, plus the request id the answer can be
 * rated with (POST /feedback). Rate limited (see "limits").
 */
class AskController
{
    public function __invoke(AskRequest $request, Chat $chat, CustomerResolver $customers): JsonResponse
    {
        [$answer, $token, $requestId] = $chat->ask(
            $request->question(),
            $request->answerLocale(),
            $customers->resolve($request),
            $request->conversationToken(),
        );

        return response()->json($answer->toArray(withDebug: DebugAccess::allowed($request)) + ['conversation' => $token, 'request' => $requestId]);
    }
}
