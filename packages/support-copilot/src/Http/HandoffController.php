<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;

/**
 * POST /support-copilot/handoff: the customer asks for a human operator.
 * The conversation lands in the admin queue; the operator answers by
 * e-mail and in the widget. Calling it again updates e-mail and note.
 */
class HandoffController
{
    public function __invoke(HandoffRequest $request, ConversationStore $conversations): JsonResponse
    {
        abort_unless((bool) config('support-copilot.handoff.enabled', true), 404);

        $customer = $request->user() !== null
            ? CustomerContext::user((int) $request->user()->getAuthIdentifier())
            : CustomerContext::anonymous();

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
