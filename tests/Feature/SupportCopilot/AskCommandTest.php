<?php

use Krivbass3d\SupportCopilot\Answering\Answer;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Answering\Citation;
use Krivbass3d\SupportCopilot\Answering\ProductFact;

beforeEach(function () {
    $service = Mockery::mock(AnswerService::class);
    $service->allows('ask')->andReturn(new Answer(
        AnswerStatus::Answered,
        'Mühlenbaumeister ist ein Familienspiel [1].',
        'de',
        [new Citation(1, 'Mühlenbaumeister', '/de/produkt/muehlenbaumeister', 'product', 'FAM-001', 7)],
        [new ProductFact(7, 'Mühlenbaumeister', '/de/produkt/muehlenbaumeister', '34,99 €', 'Auf Lager', 'in_stock')],
    ));
    app()->instance(AnswerService::class, $service);
});

it('prints the answer, its sources and product facts', function () {
    $this->artisan('copilot:ask', ['question' => 'Ist das ein Familienspiel?'])
        ->expectsOutputToContain('Mühlenbaumeister ist ein Familienspiel [1].')
        ->expectsOutputToContain('/de/produkt/muehlenbaumeister')
        ->expectsOutputToContain('34,99 €')
        ->assertSuccessful();
});

it('prints JSON', function () {
    $this->artisan('copilot:ask', ['question' => 'Familienspiel?', '--json' => true])
        ->expectsOutputToContain('"status": "answered"')
        ->assertSuccessful();
});

it('rejects an unsupported locale', function () {
    $this->artisan('copilot:ask', ['question' => 'Familienspiel?', '--locale' => 'fr'])
        ->assertExitCode(2);
});
