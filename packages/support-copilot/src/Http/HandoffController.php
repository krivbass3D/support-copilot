<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;

/**
 * POST /support-copilot/handoff: the customer asks for a human operator.
 * The conversation lands in the admin queue; the operator answers by
 * e-mail and in the widget. Calling it again updates e-mail and note.
 */
class HandoffController
{
    public function __invoke(HandoffRequest $request, ConversationStore $conversations, CustomerResolver $customers): JsonResponse
    {
        abort_unless((bool) config('support-copilot.handoff.enabled', true), 404);

        // A verified guest's conversation needs the same order again (see ConversationStore::find()).
        $customer = $customers->resolveGuestPayload($request, (array) ($request->validated('guest') ?? []));

        $conversation = $conversations->find($request->conversationToken(), $customer);
        $token = $request->conversationToken();

        if ($conversation === null || ! $conversations->hasMessages($conversation)) {
            // Nothing asked yet: the note is the only thing the operator gets.
            if ($request->note() === null) {
                throw ValidationException::withMessages(['note' => __('validation.required', ['attribute' => 'note'])]);
            }

            [$conversation, $token] = $conversations->open($conversation !== null ? $token : null, $request->answerLocale(), $customer);
        }

        $conversations->requestHandoff($conversation, $request->contactEmail(), $request->note(), $request->reason());

        return response()->json([
            'conversation' => $token,
            'handoff' => $conversation->handoff_status?->value,
        ]);
    }
}
