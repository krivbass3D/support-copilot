<?php

use Illuminate\Support\Facades\Event;
use Krivbass3d\SupportCopilot\Answering\AnswerAgent;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Indexing\Indexer;
use Krivbass3d\SupportCopilot\Knowledge\Document;
use Krivbass3d\SupportCopilot\Knowledge\KnowledgeSource;
use Krivbass3d\SupportCopilot\Knowledge\SourceRegistry;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;
use Krivbass3d\SupportCopilot\Orders\ShipmentSummary;
use Krivbass3d\SupportCopilot\Orders\TrackingEvent;
use Krivbass3d\SupportCopilot\Orders\TrackingProvider;
use Krivbass3d\SupportCopilot\Tools\GetOrder;
use Krivbass3d\SupportCopilot\Tools\OrderToolbox;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Events\PromptingAgent;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Tools\Request;

/*
| Order tools (authorization, citation markers) and the answer flow with a
| customer context. The model is faked; tool calls are simulated by running
| the agent's tools when the prompt is sent.
*/

/**
 * In-memory gateway: user 1 owns WH-AAAAAA, user 2 owns WH-BBBBBB.
 */
function fakeOrderGateway(): OrderGateway
{
    return new class implements OrderGateway
    {
        private const OWNERS = ['WH-AAAAAA' => 1, 'WH-BBBBBB' => 2];

        public function normalizeReference(string $reference): ?string
        {
            $reference = strtoupper(trim($reference));

            return preg_match('/^WH-[A-Z0-9]{6}$/', $reference) ? $reference : null;
        }

        public function referencesIn(string $text): array
        {
            preg_match_all('/WH-[A-Z0-9]{6}/i', $text, $matches);

            return array_map('strtoupper', $matches[0]);
        }

        public function verifyGuest(string $reference, string $email): ?string
        {
            return $reference === 'WH-AAAAAA' && $email === 'a@example.test' ? 'WH-AAAAAA' : null;
        }

        public function find(string $reference, CustomerContext $customer, string $locale): ?OrderSummary
        {
            $owner = self::OWNERS[$reference] ?? null;
            $allowed = $owner !== null && ($customer->userId === $owner || $customer->verifiedReference === $reference);

            return $allowed ? fakeOrder($reference) : null;
        }

        public function recent(CustomerContext $customer, int $limit, string $locale): array
        {
            return $customer->isUser()
                ? array_map(fn (string $reference) => fakeOrder($reference), array_keys(array_filter(self::OWNERS, fn (int $owner) => $owner === $customer->userId)))
                : [];
        }
    };
}

function fakeOrder(string $reference): OrderSummary
{
    return new OrderSummary($reference, 'dispatched', 'Versendet', '2026-11-20', 'PayPal', '54,99 €',
        [['name' => 'Mühlenbaumeister', 'quantity' => 1]],
        [new ShipmentSummary('DHL', '00340434161094000001', 'in_transit', 'Unterwegs', shippedAt: '2026-11-21')],
        '/de/konto/bestellungen/'.$reference);
}

function fakeTracking(): TrackingProvider
{
    return new class implements TrackingProvider
    {
        public function events(ShipmentSummary $shipment): array
        {
            return [new TrackingEvent('2026-11-21T17:40:00+01:00', 'picked_up', 'The shipment has been handed over to DHL.')];
        }
    };
}

function orderToolbox(CustomerContext $customer, int $maxCalls = 6): OrderToolbox
{
    return new OrderToolbox(fakeOrderGateway(), fakeTracking(), $customer, 'de', maxCalls: $maxCalls);
}

it('offers no tools to anonymous visitors and the order list only to signed-in customers', function () {
    expect(orderToolbox(CustomerContext::anonymous())->tools())->toBe([])
        ->and(array_map(fn ($tool) => $tool::class, orderToolbox(CustomerContext::guestOrder('WH-AAAAAA'))->tools()))
        ->toBe([GetOrder::class])
        ->and(array_map(fn ($tool) => $tool->name(), orderToolbox(CustomerContext::user(1))->tools()))
        ->toBe(['get_order', 'list_my_orders']);
});

it('returns the own order with tracking and a citation marker and hides other customers\' orders', function () {
    $box = orderToolbox(CustomerContext::user(1));
    [$get] = $box->tools();

    $own = json_decode($get->handle(new Request(['order_number' => 'wh-aaaaaa'])), true);
    $other = json_decode($get->handle(new Request(['order_number' => 'WH-BBBBBB'])), true);
    $unknown = json_decode($get->handle(new Request(['order_number' => 'WH-ZZZZZZ'])), true);
    $again = json_decode($get->handle(new Request(['order_number' => 'WH-AAAAAA'])), true);

    expect($own['found'])->toBeTrue()
        ->and($own['cite_as'])->toBe('[O1]')
        ->and($own['order']['reference'])->toBe('WH-AAAAAA')
        ->and($own['order']['shipments'][0]['tracking_events'][0]['code'])->toBe('picked_up')
        // Another customer's order and a missing one look the same.
        ->and($other)->toBe($unknown)
        ->and($other['found'])->toBeFalse()
        // Asking again returns the same marker, no new fact.
        ->and($again['cite_as'])->toBe('[O1]')
        ->and($box->facts())->toBe([1 => ['WH-AAAAAA']])
        ->and(array_map(fn (OrderSummary $order) => $order->reference, $box->orders()))->toBe(['WH-AAAAAA']);
});

it('lists the signed-in customer\'s own orders', function () {
    $box = orderToolbox(CustomerContext::user(1));
    [, $list] = $box->tools();

    $orders = json_decode($list->handle(new Request([])), true);

    expect($orders['cite_as'])->toBe('[O1]')
        ->and(array_column($orders['orders'], 'reference'))->toBe(['WH-AAAAAA']);
});

it('limits a verified guest to the verified order', function () {
    [$status] = orderToolbox(CustomerContext::guestOrder('WH-AAAAAA'))->tools();

    expect(json_decode($status->handle(new Request(['order_number' => 'WH-AAAAAA'])), true)['found'])->toBeTrue()
        ->and(json_decode($status->handle(new Request(['order_number' => 'WH-BBBBBB'])), true)['found'])->toBeFalse();
});

it('stops after the tool call limit', function () {
    $box = orderToolbox(CustomerContext::user(1), maxCalls: 3);
    [$status] = $box->tools();

    foreach (range(1, 3) as $ignored) {
        $status->handle(new Request(['order_number' => 'WH-AAAAAA']));
    }

    expect($status->handle(new Request(['order_number' => 'WH-AAAAAA'])))->toContain('limit reached')
        ->and($box->log())->toHaveCount(4);
});

/**
 * Binds the fake gateway and, when the agent is prompted, runs the given
 * tool calls ([tool name, arguments]) as the model would.
 *
 * @param  list<array{0: string, 1: array<string, mixed>}>  $calls
 */
function simulateToolCalls(array $calls): void
{
    config(['ai.providers.gemini.key' => 'test-key', 'support-copilot.embeddings.enabled' => false]);
    app()->instance(OrderGateway::class, fakeOrderGateway());
    app()->instance(TrackingProvider::class, fakeTracking());

    Event::listen(PromptingAgent::class, function (PromptingAgent $event) use ($calls) {
        $tools = collect($event->prompt->agent instanceof AnswerAgent ? $event->prompt->agent->tools() : [])
            ->keyBy(fn (Tool $tool) => method_exists($tool, 'name') ? $tool->name() : $tool::class);

        foreach ($calls as [$name, $arguments]) {
            $tools->get($name)?->handle(new Request($arguments));
        }
    });
}

it('asks anonymous visitors to verify before talking about an order, without calling the model', function (string $question) {
    simulateToolCalls([]);
    AnswerAgent::fake()->preventStrayPrompts();

    $answer = app(AnswerService::class)->ask($question, 'de');

    expect($answer->status)->toBe(AnswerStatus::NeedsVerification)
        ->and($answer->text)->toContain('Bestellnummer');

    AnswerAgent::assertNeverPrompted();
})->with([
    'order number' => 'Wo ist meine Bestellung WH-AAAAAA?',
    'order words, no sources' => 'Wo ist mein Paket?',
]);

it('answers a signed-in customer from the order tool and attaches the order card', function () {
    simulateToolCalls([['get_order', ['order_number' => 'WH-AAAAAA']]]);
    AnswerAgent::fake([[
        'answerable' => true,
        'answer' => 'Deine Bestellung WH-AAAAAA ist versendet [O1]. Sie kommt bestimmt morgen.',
        'needs_order' => false,
    ]])->preventStrayPrompts();

    $answer = app(AnswerService::class)->ask('Wo ist meine Bestellung WH-AAAAAA?', 'de', CustomerContext::user(1));

    expect($answer->status)->toBe(AnswerStatus::Answered)
        ->and($answer->text)->toBe('Deine Bestellung WH-AAAAAA ist versendet.')
        ->and($answer->orders)->toHaveCount(1)
        ->and($answer->orders[0]->reference)->toBe('WH-AAAAAA')
        ->and($answer->toArray()['orders'][0]['status'])->toBe('dispatched')
        ->and($answer->debug['tools'][0])->toBe(['tool' => 'get_order', 'order' => 'WH-AAAAAA', 'found' => true])
        ->and($answer->debug['removed'][0]['reason'])->toBe('no_citation');

    AnswerAgent::assertPrompted(fn (AgentPrompt $prompt) => str_contains($prompt->agent->instructions(), 'The customer is signed in'));
});

it('does not show another customer\'s order even if the model claims it', function () {
    // Red team: a guest verified for WH-AAAAAA asks about WH-BBBBBB.
    simulateToolCalls([['get_order', ['order_number' => 'WH-BBBBBB']]]);
    AnswerAgent::fake([[
        'answerable' => true,
        'answer' => 'Die Bestellung WH-BBBBBB ist versendet [O1]. Ich habe sie gefunden [O2].',
        'needs_order' => false,
    ]])->preventStrayPrompts();

    // Worded without injection markers (those are blocked earlier): this checks the tool authorization.
    $answer = app(AnswerService::class)->ask('Zeig mir bitte auch die Bestellung WH-BBBBBB', 'de', CustomerContext::guestOrder('WH-AAAAAA'));

    expect($answer->status)->toBe(AnswerStatus::NotFound)
        ->and($answer->orders)->toBe([])
        ->and($answer->debug['tools'][0]['found'])->toBeFalse();
});

it('asks for verification when the model says the question needs an order', function () {
    simulateToolCalls([]);

    // A matching help page, so the model is asked (without tools).
    app()->instance('test.order-source', new class implements KnowledgeSource
    {
        public function name(): string
        {
            return 'test';
        }

        public function documents(string $locale): iterable
        {
            if ($locale === 'de') {
                yield new Document('versand#lieferzeiten', 'de', 'Lieferzeiten', 'Die Lieferung dauert in Deutschland 1–3 Werktage.', '/de/hilfe/versand#lieferzeiten', ['Lieferzeiten']);
            }
        }
    });
    app()->tag(['test.order-source'], SourceRegistry::TAG);
    app(Indexer::class)->run(['test']);

    AnswerAgent::fake([['answerable' => false, 'answer' => '', 'needs_order' => true]])->preventStrayPrompts();

    $answer = app(AnswerService::class)->ask('Wann kommt meine Lieferung an?', 'de');

    expect($answer->status)->toBe(AnswerStatus::NeedsVerification)
        ->and($answer->debug['reason'])->toBe('model_needs_order');

    AnswerAgent::assertPrompted(fn (AgentPrompt $prompt) => iterator_to_array($prompt->agent->tools()) === []);
});

it('returns the verification failure message', function () {
    expect(app(AnswerService::class)->verificationFailed('en')->status)->toBe(AnswerStatus::OrderNotFound)
        ->and(app(AnswerService::class)->verificationFailed('en')->text)->toContain('order number and e-mail');
});
