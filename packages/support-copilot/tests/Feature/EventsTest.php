<?php

use Illuminate\Support\Facades\Event;
use Krivbass3d\SupportCopilot\Conversations\Chat;
use Krivbass3d\SupportCopilot\Conversations\ConversationStore;
use Krivbass3d\SupportCopilot\Events\AnswerGiven;
use Krivbass3d\SupportCopilot\Events\BudgetExceeded;
use Krivbass3d\SupportCopilot\Events\HandoffCreated;
use Krivbass3d\SupportCopilot\Models\Conversation;
use Krivbass3d\SupportCopilot\Orders\CustomerContext;

beforeEach(function () {
    config(['ai.providers.gemini.key' => null]);
});

it('announces answers with the masked question and a new handoff once', function () {
    Event::fake([AnswerGiven::class, HandoffCreated::class]);

    app(Chat::class)->ask('Mail an max@example.com bitte', 'de', CustomerContext::anonymous(), null);

    Event::assertDispatched(AnswerGiven::class, fn (AnswerGiven $event) => $event->channel === 'api'
        && ! str_contains($event->question, 'max@example.com'));

    $conversation = Conversation::query()->firstOrFail();
    $store = app(ConversationStore::class);
    $store->requestHandoff($conversation, 'max@example.com', 'help', 'customer');
    $store->requestHandoff($conversation, null, 'more', 'customer');

    Event::assertDispatchedTimes(HandoffCreated::class, 1);
});

it('keeps answering when a listener fails', function () {
    Event::listen(AnswerGiven::class, fn () => throw new RuntimeException('listener down'));

    [$answer] = app(Chat::class)->ask('Hallo', 'de', CustomerContext::anonymous(), null);

    expect($answer->text)->not->toBe('');
});

it('announces an exceeded budget once a day', function () {
    config([
        'support-copilot.limits.daily_budget_eur' => 0.001,
        'support-copilot.limits.budget_reserve_eur' => 0.005,
    ]);
    Event::fake([BudgetExceeded::class]);

    app(Chat::class)->ask('Versand?', 'de', CustomerContext::anonymous(), null);
    app(Chat::class)->ask('Versand?', 'de', CustomerContext::anonymous(), null);

    Event::assertDispatchedTimes(BudgetExceeded::class, 1);
});
