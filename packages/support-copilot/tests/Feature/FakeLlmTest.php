<?php

use Krivbass3d\SupportCopilot\Answering\AnswerAgent;
use Krivbass3d\SupportCopilot\Answering\AnswerService;
use Krivbass3d\SupportCopilot\Answering\AnswerStatus;
use Krivbass3d\SupportCopilot\Indexing\Indexer;
use Krivbass3d\SupportCopilot\Knowledge\Document;
use Krivbass3d\SupportCopilot\Knowledge\KnowledgeSource;
use Krivbass3d\SupportCopilot\Knowledge\SourceRegistry;

it('answers with cited sentences of the best source without a key or model', function () {
    config([
        'ai.providers.gemini.key' => null,
        'support-copilot.llm.provider' => 'fake',
    ]);
    AnswerAgent::fake();

    app()->instance('test.fake-source', new class implements KnowledgeSource
    {
        public function name(): string
        {
            return 'test';
        }

        public function documents(string $locale): iterable
        {
            if ($locale === 'de') {
                yield new Document('versand#lieferzeiten', 'de', 'Lieferzeiten', 'Die Lieferung nach Österreich dauert 3–5 Werktage. Wir versenden mit DHL. Mehr dazu unten.', '/de/hilfe/versand#lieferzeiten', ['Lieferzeiten']);
            }
        }
    });
    app()->tag(['test.fake-source'], SourceRegistry::TAG);
    app(Indexer::class)->run(['test']);

    $answer = app(AnswerService::class)->ask('Wie lange dauert die Lieferung nach Österreich?', 'de');

    expect($answer->status)->toBe(AnswerStatus::Answered)
        ->and($answer->text)->toBe('Die Lieferung nach Österreich dauert 3–5 Werktage [1]. Wir versenden mit DHL [1].')
        ->and($answer->citations[0]->url)->toBe('/de/hilfe/versand#lieferzeiten')
        ->and($answer->debug['model'])->toBe('fake');

    AnswerAgent::assertNeverPrompted();
});

it('is reported as demo mode by copilot:doctor', function () {
    config(['support-copilot.llm.provider' => 'fake']);

    $this->artisan('copilot:doctor')
        ->expectsOutputToContain('demo mode')
        ->assertSuccessful();
});
