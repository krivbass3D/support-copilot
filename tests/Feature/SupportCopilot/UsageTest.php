<?php

use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;
use Krivbass3d\SupportCopilot\Conversations\HandoffStatus;
use Krivbass3d\SupportCopilot\Embeddings\LaravelAiEmbedder;
use Krivbass3d\SupportCopilot\Filament\Resources\RequestLogResource\Pages\ListRequestLogs;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Models\RequestLog;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;
use Krivbass3d\SupportCopilot\Usage\CostCalculator;
use Krivbass3d\SupportCopilot\Usage\DailyBudget;
use Krivbass3d\SupportCopilot\Usage\RequestLogger;
use Krivbass3d\SupportCopilot\Usage\UsageMeter;
use Laravel\Ai\Embeddings;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;

/**
 * Step 9: request log with tokens and cost, daily budget, retention cleanup.
 */
beforeEach(function () {
    config([
        'ai.providers.gemini.key' => 'test-key',
        'support-copilot.embeddings.enabled' => false,
        'support-copilot.limits.daily_budget_eur' => 0,
    ]);
});

function usageLogRow(array $attributes = []): RequestLog
{
    return RequestLog::query()->create($attributes + [
        'channel' => 'api',
        'locale' => 'de',
        'customer_type' => 'anonymous',
        'status' => 'answered',
        'question' => 'Was kostet der Versand?',
        'cost_eur' => 0.001,
    ]);
}

function usageIdleConversation(int $daysAgo, ?HandoffStatus $handoff = null): Conversation
{
    $store = app(ConversationStore::class);
    [$conversation] = $store->open(null, 'de', CustomerContext::anonymous());
    $store->record($conversation, 'Frage', new Answer(AnswerStatus::NotFound, 'Nichts.', 'de'));
    $conversation->forceFill(['last_message_at' => now()->subDays($daysAgo), 'handoff_status' => $handoff])->save();

    return $conversation;
}

describe('cost', function () {
    it('computes EUR from tokens and prices per million', function () {
        $costs = new CostCalculator(['llm_input' => 0.23, 'llm_output' => 1.38, 'embedding_input' => 0.14]);

        expect($costs->cost(1_000_000, 0, 0))->toBe(0.23)
            ->and($costs->cost(2000, 500, 10))->toBe(round((2000 * 0.23 + 500 * 1.38 + 10 * 0.14) / 1_000_000, 6))
            ->and((new CostCalculator([]))->cost(1000, 1000, 1000))->toBe(0.0);
    });
});

describe('request log', function () {
    it('stores the masked question, tokens, cost and tool names but no answer text', function () {
        // Masked even when masking is switched off for the pipeline.
        config(['support-copilot.security.pii.enabled' => false]);
        app(UsageMeter::class)->reset();
        $logger = app(RequestLogger::class);
        $logger->begin();
        app(UsageMeter::class)->addEmbedding(12);

        $answer = new Answer(AnswerStatus::Answered, 'Geheime Antwort mit WH-000001 [1].', 'de', debug: [
            'customer' => 'user',
            'model' => 'gemini-3.1-flash-lite',
            'usage' => ['input' => 1000, 'output' => 200],
            'tools' => [['tool' => 'get_order', 'order' => 'WH-000001', 'found' => true]],
        ]);

        $row = $logger->record('Wo ist meine Bestellung? anna@example.test, Tel. +49 170 1234567', $answer, 'api');

        expect($row->question)->toBe('Wo ist meine Bestellung? [EMAIL], Tel. [PHONE]')
            ->and($row->input_tokens)->toBe(1000)
            ->and($row->output_tokens)->toBe(200)
            ->and($row->embedding_tokens)->toBe(12)
            ->and((float) $row->cost_eur)->toBe(round((1000 * 0.23 + 200 * 1.38 + 12 * 0.14) / 1_000_000, 6))
            ->and($row->tools)->toBe(['get_order'])
            ->and($row->customer_type)->toBe('user')
            ->and($row->model)->toBe('gemini-3.1-flash-lite')
            ->and(json_encode($row->getAttributes()))->not->toContain('Geheime Antwort')
            ->and(app(UsageMeter::class)->embeddingTokens())->toBe(0);
    });

    it('cuts long questions and can be switched off', function () {
        $logger = app(RequestLogger::class);
        $logger->begin();
        $row = $logger->record(str_repeat('Versand ', 200), new Answer(AnswerStatus::NotFound, 'Nichts.', 'de'), 'cli');

        expect(mb_strlen($row->question))->toBeLessThanOrEqual(RequestLogger::MAX_QUESTION_CHARS + 3)
            ->and($row->customer_type)->toBe('guest');

        config(['support-copilot.usage.log' => false]);

        expect(app(RequestLogger::class)->record('Frage', new Answer(AnswerStatus::NotFound, 'Nichts.', 'de'), 'api'))->toBeNull()
            ->and(RequestLog::query()->count())->toBe(1);
    });

    it('logs widget requests with the conversation', function () {
        $response = $this->postJson('/support-copilot/ask', ['question' => 'Quantenphysik Raumschiff Teleportation'])->assertOk();

        $conversation = Conversation::query()->firstOrFail();
        $row = RequestLog::query()->sole();

        expect($response->json('status'))->toBe('not_found')
            ->and($row->channel)->toBe('api')
            ->and($row->conversation_id)->toBe($conversation->id)
            ->and($row->status)->toBe('not_found')
            ->and($row->reason)->toBe('no_relevant_sources')
            ->and($row->duration_ms)->toBeGreaterThanOrEqual(0);
    });

    it('logs console questions', function () {
        $this->artisan('copilot:ask', ['question' => 'Quantenphysik Raumschiff Teleportation'])->assertSuccessful();

        expect(RequestLog::query()->sole()->channel)->toBe('cli');
    });

    it('counts question embeddings, not indexing', function () {
        Embeddings::fake();
        $meter = new UsageMeter;
        $embedder = new LaravelAiEmbedder('gemini', 'gemini-embedding-001', 8, batchDelayMs: 0, meter: $meter);

        $embedder->embedDocuments(['Ein langer Hilfetext über Versand und Rückgabe.']);
        expect($meter->embeddingTokens())->toBe(0);

        $embedder->embedQuery('Was kostet der Versand?'); // 23 chars, no usage from the fake
        expect($meter->embeddingTokens())->toBe(6);
    });

    it('caches question embeddings: a repeated question makes no call and costs nothing', function () {
        Embeddings::fake();
        $meter = new UsageMeter;
        $embedder = new LaravelAiEmbedder('gemini', 'gemini-embedding-001', 8, queryCacheSeconds: 3600, meter: $meter);

        $first = $embedder->embedQuery('Was kostet der Versand?');
        $again = $embedder->embedQuery("  Was kostet  der\nVersand? ");
        $other = $embedder->embedQuery('Wie lange dauert der Versand?');

        $calls = 0;
        // Counts every recorded provider call (the callback sees each one).
        Embeddings::assertNotGenerated(function () use (&$calls) {
            $calls++;

            return false;
        });

        expect($again)->toBe($first)
            ->and($other)->toHaveCount(8)
            ->and($calls)->toBe(2)
            ->and($meter->embeddingTokens())->toBe(6 + 8); // 23 and 29 chars
    });
});

describe('daily budget', function () {
    it('stops search and model once today\'s cost reaches the limit', function () {
        config(['support-copilot.limits.daily_budget_eur' => 1.0]);
        usageLogRow(['cost_eur' => 0.6]);
        usageLogRow(['cost_eur' => 5, 'created_at' => now()->subDay()]);

        expect(app(DailyBudget::class)->exceeded())->toBeFalse();

        usageLogRow(['cost_eur' => 0.4]);
        $answer = app(AnswerService::class)->ask('Was kostet der Versand?', 'de');

        expect($answer->status)->toBe(AnswerStatus::Unavailable)
            ->and($answer->debug['reason'])->toBe('daily_budget')
            ->and($answer->debug)->not->toHaveKey('retrieval')
            ->and($answer->text)->toBe(config('support-copilot.answering.fallback.daily_budget.de'))
            ->and($answer->handoffSuggested)->toBeTrue();
    });

    it('is off with a limit of 0', function () {
        usageLogRow(['cost_eur' => 100]);

        expect(app(DailyBudget::class)->exceeded())->toBeFalse()
            ->and(app(AnswerService::class)->ask('Quantenphysik Raumschiff Teleportation', 'de')->debug['reason'])->toBe('no_relevant_sources');
    });

    it('reserves atomically, so parallel requests at the limit cannot all pass', function () {
        usageLogRow(['cost_eur' => 0.5]);
        // Two requests in flight at once: each has its own instance, the counter is shared.
        $first = new DailyBudget(1.0, 0.3);
        $second = new DailyBudget(1.0, 0.3);

        expect($first->reserve())->toBeTrue()
            ->and($second->reserve())->toBeFalse()
            ->and($first->heldToday())->toBe(0.3);

        $first->release();

        expect($second->reserve())->toBeTrue()
            ->and($second->heldToday())->toBe(0.3);

        $second->release();
        expect($second->heldToday())->toBe(0.0);
    });

    it('releases the reservation once the request is logged', function () {
        config([
            'support-copilot.limits.daily_budget_eur' => 1.0,
            'support-copilot.limits.budget_reserve_eur' => 0.2,
        ]);
        $budget = app(DailyBudget::class);
        $logger = app(RequestLogger::class);

        $logger->begin();
        $answer = app(AnswerService::class)->ask('Quantenphysik Raumschiff Teleportation', 'de');
        expect($budget->heldToday())->toBe(0.2);

        $logger->record('Quantenphysik Raumschiff Teleportation', $answer, 'api');
        expect($budget->heldToday())->toBe(0.0);
    });

    it('starts the budget day at midnight in budget_timezone', function () {
        config(['app.timezone' => 'UTC', 'support-copilot.limits.budget_timezone' => 'Europe/Berlin']);
        date_default_timezone_set('UTC');
        Carbon::setTestNow(Carbon::parse('2026-12-07 23:30:00', 'UTC')); // 00:30 on 08.12 in Berlin

        usageLogRow(['cost_eur' => 0.7, 'created_at' => Carbon::parse('2026-12-07 22:30:00', 'UTC')]); // 23:30 Berlin, yesterday
        usageLogRow(['cost_eur' => 0.1, 'created_at' => Carbon::parse('2026-12-07 23:10:00', 'UTC')]); // 00:10 Berlin, today

        expect(app(DailyBudget::class)->spentToday())->toBe(0.1);

        config(['support-copilot.limits.budget_timezone' => null]);
        expect(app(DailyBudget::class)->spentToday())->toBe(0.8);

        Carbon::setTestNow();
    });
});

describe('prune', function () {
    it('counts in a dry run and deletes old logs and idle conversations, keeping open handoffs', function () {
        $old = usageIdleConversation(40);
        $open = usageIdleConversation(40, HandoffStatus::Open);
        $resolved = usageIdleConversation(40, HandoffStatus::Resolved);
        $recent = usageIdleConversation(5);
        usageLogRow(['created_at' => now()->subDays(31), 'conversation_id' => $old->id]);
        $kept = usageLogRow(['conversation_id' => $old->id]);

        $this->artisan('copilot:prune', ['--dry-run' => true])->assertSuccessful();
        expect(Conversation::query()->count())->toBe(4)->and(RequestLog::query()->count())->toBe(2);

        $this->artisan('copilot:prune')->assertSuccessful();

        expect(Conversation::query()->pluck('id')->sort()->values()->all())->toBe(collect([$open->id, $recent->id])->sort()->values()->all())
            ->and($old->messages()->count())->toBe(0)
            ->and($resolved->messages()->count())->toBe(0)
            ->and(RequestLog::query()->sole()->id)->toBe($kept->id)
            ->and($kept->fresh()->conversation_id)->toBeNull();
    });

    it('is scheduled daily', function () {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command ?? '', 'copilot:prune'));

        expect($event)->not->toBeNull()
            ->and($event->expression)->toBe('0 3 * * *');
    });
});

describe('admin', function () {
    it('shows the log and today\'s usage', function () {
        Carbon::setTestNow(now());
        config(['support-copilot.limits.daily_budget_eur' => 1.0]);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));
        $row = usageLogRow(['question' => 'Wie lange dauert der Versand?', 'cost_eur' => 0.25]);

        $this->get('/lunar/assistant-log')->assertOk()->assertSee('Wie lange dauert der Versand?')->assertSee('25 %');
        $this->get('/lunar/support-requests')->assertOk()->assertSee('25 %');
        Livewire::test(ListRequestLogs::class)->assertCanSeeTableRecords([$row]);
    });
});
