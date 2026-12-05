<?php

use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Answering\Citation;

beforeEach(function () {
    $service = Mockery::mock(AnswerService::class);
    $service->allows('ask')->andReturnUsing(fn (string $question, string $locale) => new Answer(
        AnswerStatus::Answered,
        'Die Lieferung dauert 1–3 Werktage [1].',
        $locale,
        [new Citation(1, 'Lieferzeiten', '/de/hilfe/versand#lieferzeiten', 'help', 'versand#lieferzeiten')],
        debug: ['secret' => 'internal'],
    ));
    app()->instance(AnswerService::class, $service);
});

it('answers a question as JSON without a CSRF token', function () {
    config(['app.debug' => false]);

    $this->postJson('/support-copilot/ask', ['question' => 'Wie lange dauert die Lieferung?', 'locale' => 'de'])
        ->assertOk()
        ->assertExactJson([
            'status' => 'answered',
            'locale' => 'de',
            'text' => 'Die Lieferung dauert 1–3 Werktage [1].',
            'citations' => [['number' => 1, 'title' => 'Lieferzeiten', 'url' => '/de/hilfe/versand#lieferzeiten', 'source' => 'help']],
            'products' => [],
        ]);
});

it('uses the default locale', function () {
    $this->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])
        ->assertOk()
        ->assertJsonPath('locale', 'de');
});

it('validates the question and locale', function (array $payload, string $field) {
    $this->postJson('/support-copilot/ask', $payload)->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'missing question' => [[], 'question'],
    'too long' => [['question' => str_repeat('a', 501)], 'question'],
    'unknown locale' => [['question' => 'Lieferzeit?', 'locale' => 'fr'], 'locale'],
]);

it('is rate limited', function () {
    config(['support-copilot.limits.requests_per_minute' => 2]);

    $this->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])->assertOk();
    $this->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])->assertOk();
    $this->postJson('/support-copilot/ask', ['question' => 'Lieferzeit?'])->assertTooManyRequests();
});
