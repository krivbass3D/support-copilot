<?php

use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Tests\Fixtures\User;

/**
 * Splits an SSE body into [event, data] pairs.
 *
 * @return list<array{0: string, 1: array<string, mixed>}>
 */
function sseEvents(string $body): array
{
    preg_match_all("/event: (\\w+)\ndata: (.*)\n\n/", $body, $matches, PREG_SET_ORDER);

    return array_map(fn (array $match) => [$match[1], json_decode($match[2], true)], $matches);
}

/**
 * Service mock that reports two stages and records the customer context.
 */
function streamingService(?CustomerContext &$seen = null, ?Closure $answer = null): void
{
    $service = Mockery::mock(AnswerService::class);
    $service->allows('ask')->andReturnUsing(function (string $question, string $locale, CustomerContext $customer, ?Closure $progress = null) use (&$seen, $answer) {
        $seen = $customer;
        $progress?->__invoke('searching');
        $progress?->__invoke('thinking');

        return $answer !== null ? $answer() : new Answer(
            AnswerStatus::Answered,
            'Die Lieferung nach Österreich dauert 3–5 Werktage [1].',
            $locale,
            [new Citation(1, 'Lieferzeiten', '/de/hilfe/versand#lieferzeiten', 'help', 'versand#lieferzeiten')],
            debug: ['secret' => 'internal'],
        );
    });
    $service->allows('verificationFailed')->andReturnUsing(fn (string $locale) => new Answer(AnswerStatus::OrderNotFound, 'Keine Bestellung gefunden.', $locale));
    app()->instance(AnswerService::class, $service);
}

beforeEach(function () {
    config(['support-copilot.widget.stream_delay_ms' => 0, 'app.debug' => false]);
});

it('streams status, text pieces and the complete answer without a CSRF token', function () {
    streamingService();

    $response = $this->post('/support-copilot/ask/stream', ['question' => 'Wie lange dauert die Lieferung nach Österreich?', 'locale' => 'de']);

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('text/event-stream');

    $events = sseEvents($response->streamedContent());
    $names = array_column($events, 0);

    expect(array_slice($names, 0, 2))->toBe(['status', 'status'])
        ->and($events[0][1])->toBe(['stage' => 'searching'])
        ->and(end($names))->toBe('done')
        ->and(array_count_values($names)['delta'])->toBeGreaterThan(1);

    $text = implode('', array_map(fn (array $event) => $event[1]['text'], array_filter($events, fn (array $event) => $event[0] === 'delta')));
    $done = end($events)[1];

    expect($text)->toBe('Die Lieferung nach Österreich dauert 3–5 Werktage [1].')
        ->and($done['text'])->toBe($text)
        ->and($done['status'])->toBe('answered')
        ->and($done['citations'][0]['url'])->toBe('/de/hilfe/versand#lieferzeiten')
        ->and($done)->not->toHaveKey('debug');
});

it('validates before the stream starts', function () {
    streamingService();

    $this->postJson('/support-copilot/ask/stream', ['question' => 'a'])->assertUnprocessable()->assertJsonValidationErrors('question');
    $this->postJson('/support-copilot/ask/stream', ['question' => 'Wo ist mein Paket?', 'order' => 'WH-AAAAAA'])->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('shares the rate limit with the JSON endpoint', function () {
    streamingService();
    config(['support-copilot.limits.requests_per_minute' => 2]);

    $this->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])->assertOk();
    $this->post('/support-copilot/ask/stream', ['question' => 'Lieferzeit?'])->assertOk();
    $this->postJson('/support-copilot/ask/stream', ['question' => 'Lieferzeit?'])->assertTooManyRequests();
});

it('answers as the signed-in user or a verified guest', function () {
    $seen = null;
    streamingService($seen);

    $orders = Mockery::mock(OrderGateway::class);
    $orders->allows('verifyGuest')->with('WH-ABC123', 'anna@example.test')->andReturn('WH-ABC123');
    app()->instance(OrderGateway::class, $orders);

    $this->post('/support-copilot/ask/stream', ['question' => 'Wo ist mein Paket?', 'order' => 'WH-ABC123', 'email' => 'anna@example.test'])->streamedContent();
    expect($seen?->verifiedReference)->toBe('WH-ABC123');

    $user = User::factory()->create();
    $this->actingAs($user)->post('/support-copilot/ask/stream', ['question' => 'Wo ist mein Paket?'])->streamedContent();
    expect($seen?->userId)->toBe($user->id);
});

it('streams a failed guest check and limits attempts', function () {
    $seen = null;
    streamingService($seen);
    config(['support-copilot.orders.guest_attempts_per_minute' => 1]);

    $orders = Mockery::mock(OrderGateway::class);
    $orders->allows('verifyGuest')->andReturnNull();
    app()->instance(OrderGateway::class, $orders);

    $payload = ['question' => 'Wo ist mein Paket?', 'order' => 'WH-AAAAAA', 'email' => 'wrong@example.test'];

    $events = sseEvents($this->post('/support-copilot/ask/stream', $payload)->streamedContent());
    expect(end($events)[1]['status'])->toBe('order_not_found');

    $this->postJson('/support-copilot/ask/stream', $payload)->assertTooManyRequests();
    expect($seen)->toBeNull();
});

it('sends an error event when answering fails after the stream started', function () {
    streamingService(answer: fn () => throw new RuntimeException('boom'));

    $events = sseEvents($this->post('/support-copilot/ask/stream', ['question' => 'Lieferzeit?'])->streamedContent());

    expect(array_column($events, 0))->toBe(['status', 'status', 'error']);
});
