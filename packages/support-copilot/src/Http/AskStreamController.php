<?php

namespace Krivbass3d\SupportCopilot\Http;

use Illuminate\Support\Facades\Log;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Conversations\Chat;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * POST /support-copilot/ask/stream: the same answer as /ask, as Server-Sent Events.
 *
 *   status {stage}  searching | orders | thinking | checking (real pipeline progress)
 *   delta  {text}   the answer text in small pieces
 *   done   {...}    the whole answer as /ask returns it (text, citations, products, orders, request id)
 *   error  {}       something failed after the stream started
 *
 * The text is sent only after CitationGuard and OutputGuard checked the
 * complete answer, so nothing unchecked reaches the browser. Validation,
 * rate limits and the guest check run before the stream starts and answer
 * with the usual 422 / 429 JSON.
 */
class AskStreamController
{
    public function __invoke(AskRequest $request, Chat $chat, CustomerResolver $customers): StreamedResponse
    {
        $locale = $request->answerLocale();
        $question = $request->question();
        $customer = $customers->resolve($request);
        $token = $request->conversationToken();
        $debug = DebugAccess::allowed($request);

        return response()->stream(function () use ($chat, $question, $locale, $customer, $token, $debug): void {
            try {
                [$answer, $token, $requestId] = $chat->ask(
                    $question,
                    $locale,
                    $customer,
                    $token,
                    fn (string $stage) => $this->send('status', ['stage' => $stage]),
                    'stream',
                );

                $this->sendText($answer);
                $this->send('done', $answer->toArray(withDebug: $debug) + ['conversation' => $token, 'request' => $requestId]);
            } catch (Throwable $e) {
                Log::warning('Support copilot: streaming answer failed', ['exception' => $e::class, 'message' => $e->getMessage()]);
                $this->send('error', []);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function sendText(Answer $answer): void
    {
        $delay = max(0, (int) config('support-copilot.widget.stream_delay_ms', 0)) * 1000;

        // A few words per event: the text appears progressively, without one event per character.
        $words = preg_split('/(?<=\s)(?=\S)/u', $answer->text) ?: [$answer->text];

        foreach (array_chunk($words, 3) as $chunk) {
            $this->send('delta', ['text' => implode('', $chunk)]);

            if ($delay > 0) {
                usleep($delay);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(string $event, array $data): void
    {
        echo "event: {$event}\n";
        echo 'data: '.json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n\n";

        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }
}
