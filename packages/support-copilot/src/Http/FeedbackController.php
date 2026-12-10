<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Http\JsonResponse;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;
use Krivbass3d\SupportCopilot\Events\FeedbackGiven;
use Krivbass3d\SupportCopilot\Models\Feedback;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Krivbass3d\SupportCopilot\Security\PiiMasker;

/**
 * POST /support-copilot/feedback: thumbs up / down (and an optional comment
 * for a thumbs down) on one answer. Only the holder of the conversation
 * token can rate its answers; rating again replaces the earlier rating.
 * Thumbs-down answers can be exported as eval case drafts
 * (`copilot:feedback-export`).
 */
class FeedbackController
{
    public function __invoke(FeedbackRequest $request, ConversationStore $conversations, CustomerResolver $customers, PiiMasker $pii): JsonResponse
    {
        abort_unless((bool) config('support-copilot.feedback.enabled', true), 404);

        // A verified guest's conversation needs the same order again (see ConversationStore::find()).
        $customer = $customers->resolveGuestPayload($request, (array) ($request->validated('guest') ?? []));
        $conversation = $conversations->find($request->conversationToken(), $customer);

        $log = $conversation === null ? null : RequestLog::query()
            ->production()
            ->whereKey($request->requestId())
            ->where('conversation_id', $conversation->id)
            ->first();

        // Same answer for "no such conversation" and "not your answer".
        abort_if($log === null, 404);

        $comment = $request->comment();

        $feedback = Feedback::query()->updateOrCreate(['request_id' => $log->id], [
            'rating' => $request->rating(),
            'comment' => $comment === null ? null : $pii->mask($comment)->text,
        ]);

        // A failing listener is reported, but never breaks the rating.
        rescue(fn () => event(new FeedbackGiven($feedback)));

        return response()->json(['rating' => $feedback->rating]);
    }
}
