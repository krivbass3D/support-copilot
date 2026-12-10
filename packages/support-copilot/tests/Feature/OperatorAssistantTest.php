<?php

use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Assist\DraftAgent;
use Krivbass3d\SupportCopilot\Assist\OperatorAssistant;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;
use Krivbass3d\SupportCopilot\Indexing\Indexer;
use Krivbass3d\SupportCopilot\Knowledge\Document;
use Krivbass3d\SupportCopilot\Knowledge\KnowledgeSource;
use Krivbass3d\SupportCopilot\Knowledge\SourceRegistry;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Orders\OrderGateway;
use Krivbass3d\SupportCopilot\Orders\OrderSummary;
use Laravel\Ai\Prompts\AgentPrompt;

/** User 1 owns WH-AAAAAA, user 2 owns WH-BBBBBB. */
function assistOrders(): OrderGateway
{
    return new class implements OrderGateway
    {
        private const OWNERS = ['WH-AAAAAA' => 1, 'WH-BBBBBB' => 2];

        public function normalizeReference(string $reference): ?string
        {
            return preg_match('/^WH-[A-Z0-9]{6}$/', strtoupper($reference)) ? strtoupper($reference) : null;
        }

        public function referencesIn(string $text): array
        {
            preg_match_all('/WH-[A-Z0-9]{6}/i', $text, $matches);

            return array_map('strtoupper', $matches[0]);
        }

        public function verifyGuest(string $reference, string $email): ?string
        {
            return null;
        }

        public function find(string $reference, CustomerContext $customer, string $locale): ?OrderSummary
        {
            $owner = self::OWNERS[$reference] ?? null;

            return $owner !== null && ($customer->userId === $owner || $customer->verifiedReference === $reference)
                ? new OrderSummary($reference, 'dispatched', 'Versendet', '2026-11-20', 'PayPal', '54,99 €')
                : null;
        }

        public function recent(CustomerContext $customer, int $limit, string $locale): array
        {
            return $customer->userId === 1 ? [$this->find('WH-AAAAAA', $customer, $locale)] : [];
        }
    };
}

function assistConversation(CustomerContext $customer, string $question): Conversation
{
    $store = app(ConversationStore::class);
    [$conversation] = $store->open(null, 'de', $customer);
    $store->record($conversation, $question, new Answer(AnswerStatus::NotFound, 'Dazu habe ich nichts gefunden.', 'de', handoffSuggested: true));
    $store->requestHandoff($conversation, 'kunde@example.test', 'Bitte schnell, Tel. 0151 23456789', 'suggested');

    return $conversation->refresh();
}

beforeEach(function () {
    config([
        'ai.providers.gemini.key' => 'test-key',
        'support-copilot.embeddings.enabled' => false,
        'support-copilot.limits.daily_budget_eur' => 0,
    ]);
    app()->instance(OrderGateway::class, assistOrders());

    app()->instance('test.assist-source', new class implements KnowledgeSource
    {
        public function name(): string
        {
            return 'assist-test';
        }

        public function documents(string $locale): iterable
        {
            if ($locale === 'de') {
                yield new Document('retouren#schaden', 'de', 'Beschädigte Ware', 'Ist ein Paket beschädigt angekommen, schicken wir kostenlos Ersatz. Bitte sende uns ein Foto.', '/de/hilfe/retouren#schaden', ['Retouren']);
            }
        }
    });
    app()->tag(['test.assist-source'], SourceRegistry::TAG);
    app(Indexer::class)->run(['assist-test']);
});

it('drafts a cited reply with summary, own orders and sources', function () {
    DraftAgent::fake([[
        'summary' => 'Paket WH-AAAAAA kam beschädigt an, Ersatz ist offen.',
        'reply' => 'Wir schicken dir kostenlos Ersatz [1]. Deine Bestellung WH-AAAAAA ist versendet [O1]. Erfunden [7].',
    ]]);
    $conversation = assistConversation(CustomerContext::user(1), 'Mein Paket WH-AAAAAA ist beschädigt, was nun?');

    $draft = app(OperatorAssistant::class)->draft($conversation);

    expect($draft->notice)->toBeNull()
        ->and($draft->summary)->toBe('Paket WH-AAAAAA kam beschädigt an, Ersatz ist offen.')
        ->and($draft->reply)->toBe('Wir schicken dir kostenlos Ersatz [1]. Deine Bestellung WH-AAAAAA ist versendet [O1]. Erfunden.')
        ->and($draft->plainReply())->toBe('Wir schicken dir kostenlos Ersatz. Deine Bestellung WH-AAAAAA ist versendet. Erfunden.')
        ->and($draft->sources[0]->url)->toBe('/de/hilfe/retouren#schaden')
        ->and(array_map(fn (OrderSummary $order) => $order->reference, $draft->orders))->toBe(['WH-AAAAAA']);

    DraftAgent::assertPrompted(fn (AgentPrompt $prompt) => str_contains($prompt->prompt, '[O1] {"reference":"WH-AAAAAA"')
        && str_contains($prompt->prompt, 'Beschädigte Ware')
        && str_contains($prompt->prompt, 'Tel. [PHONE]')
        && ! str_contains($prompt->prompt, '0151 23456789'));

    $log = RequestLog::query()->sole();
    expect($log->channel)->toBe(RequestLog::CHANNEL_OPERATOR)
        ->and($log->conversation_id)->toBe($conversation->id)
        ->and(RequestLog::query()->customerFacing()->count())->toBe(0)
        ->and(RequestLog::query()->production()->count())->toBe(1);
});

it('never shows orders of another customer', function () {
    DraftAgent::fake([['summary' => 'S', 'reply' => 'R']]);
    $conversation = assistConversation(CustomerContext::user(1), 'Wo ist WH-BBBBBB?');

    expect(app(OperatorAssistant::class)->draft($conversation)->orders)->toHaveCount(1)
        ->and(app(OperatorAssistant::class)->draft($conversation)->orders[0]->reference)->toBe('WH-AAAAAA');

    $anonymous = assistConversation(CustomerContext::anonymous(), 'Wo ist WH-AAAAAA?');
    expect(app(OperatorAssistant::class)->draft($anonymous)->orders)->toBe([]);
});

it('uses the best source in demo mode without a model', function () {
    config(['ai.providers.gemini.key' => null, 'support-copilot.llm.provider' => 'fake']);
    DraftAgent::fake();
    $conversation = assistConversation(CustomerContext::anonymous(), 'Mein Paket ist beschädigt angekommen.');

    $draft = app(OperatorAssistant::class)->draft($conversation);

    expect($draft->notice)->toBe('fake')
        ->and($draft->plainReply())->toBe('Ist ein Paket beschädigt angekommen, schicken wir kostenlos Ersatz. Bitte sende uns ein Foto.')
        ->and($draft->summary)->toContain('Paket ist beschädigt');
    DraftAgent::assertNeverPrompted();
});

it('makes no model call over the daily budget', function () {
    config(['support-copilot.limits.daily_budget_eur' => 0.001]);
    RequestLog::query()->create(['channel' => 'stream', 'locale' => 'de', 'customer_type' => 'anonymous', 'status' => 'answered', 'question' => 'x', 'cost_eur' => 1, 'input_tokens' => 0, 'output_tokens' => 0, 'embedding_tokens' => 0, 'duration_ms' => 0]);
    DraftAgent::fake();
    $conversation = assistConversation(CustomerContext::anonymous(), 'Mein Paket ist beschädigt.');

    $draft = app(OperatorAssistant::class)->draft($conversation);

    expect($draft->notice)->toBe('budget')->and($draft->reply)->toBe('');
    DraftAgent::assertNeverPrompted();
});
