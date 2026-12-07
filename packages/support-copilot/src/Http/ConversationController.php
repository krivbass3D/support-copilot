<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;

/**
 * POST /support-copilot/conversation {conversation, guest?}: handoff status and
 * operator replies for the widget. POST so the token never appears in a
 * URL or access log. An unknown token looks like a conversation without
 * a handoff.
 */
class ConversationController
{
    public function __invoke(Request $request, ConversationStore $conversations, CustomerResolver $customers): JsonResponse
    {
        $data = $request->validate([
            'conversation' => ['required', 'string', 'alpha_num', 'max:64'],
            ...CustomerResolver::guestRules(),
        ]);

        // A verified guest's conversation (order data, operator replies) needs the same order again.
        $customer = $customers->resolveGuestPayload($request, (array) ($data['guest'] ?? []));

        $conversation = $conversations->find((string) $data['conversation'], $customer);

        return response()->json([
            'handoff' => $conversation?->handoff_status?->value,
            'replies' => $conversation !== null ? $conversations->operatorReplies($conversation) : [],
        ]);
    }
}
