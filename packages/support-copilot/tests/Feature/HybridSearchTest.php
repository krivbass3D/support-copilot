<?php

use Krivbass3d\SupportCopilot\Indexing\Indexer;
use Krivbass3d\SupportCopilot\Knowledge\Document;
use Krivbass3d\SupportCopilot\Knowledge\KnowledgeSource;
use Krivbass3d\SupportCopilot\Knowledge\SourceRegistry;
use Krivbass3d\SupportCopilot\Search\HybridSearch;
use Krivbass3d\SupportCopilot\Search\SearchResult;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;

/**
 * Indexes a small help corpus (DE + EN) through an in-memory source.
 */
function searchCorpus(): void
{
    $source = new class implements KnowledgeSource
    {
        public function name(): string
        {
            return 'help';
        }

        public function documents(string $locale): iterable
        {
            $docs = [
                'de' => [
                    ['lieferzeiten', 'Lieferzeiten', 'Eine Lieferung innerhalb Deutschlands dauert 1–3 Werktage, nach Österreich 3–5 Werktage.'],
                    ['ersatzteile', 'Ersatzteilservice', 'Fehlt eine Figur oder Karte, schicken wir kostenlos Nachschub.'],
                    ['rechnung', 'Kauf auf Rechnung', 'Du bezahlst innerhalb von 14 Tagen nach Erhalt der Ware.'],
                ],
                'en' => [
                    ['lieferzeiten', 'Delivery times', 'Parcels within Germany arrive in 1–3 working days.'],
                ],
            ];

            foreach ($docs[$locale] ?? [] as [$key, $title, $content]) {
                yield new Document($key, $locale, $title, $content, "/{$locale}/help#{$key}", [$title]);
            }
        }
    };

    app()->instance('test.search-source', $source);
    app()->tag(['test.search-source'], SourceRegistry::TAG);
    app(Indexer::class)->run();
}

/**
 * @param  list<SearchResult>  $results
 * @return list<string>
 */
function searchKeys(array $results): array
{
    return array_map(fn (SearchResult $result) => $result->chunk->source_key, $results);
}

beforeEach(function () {
    config(['ai.providers.gemini.key' => null]);
});

it('finds sections through German stemming', function () {
    searchCorpus();

    // "Lieferungen" and "Lieferung" share the stem "liefer".
    $results = app(HybridSearch::class)->search('Wie schnell sind Lieferungen?', 'de');

    expect(searchKeys($results)[0])->toBe('lieferzeiten')
        ->and($results[0]->rank(HybridSearch::FULLTEXT))->toBe(1)
        ->and($results[0]->rank(HybridSearch::VECTOR))->toBeNull()
        ->and($results[0]->chunk->url)->toBe('/de/help#lieferzeiten');
});

it('matches German compounds through trigram similarity', function () {
    searchCorpus();

    $results = app(HybridSearch::class)->search('Ersatzteil', 'de');

    // German stemming does not split "Ersatzteilservice": only the trigram signal finds it.
    expect(searchKeys($results))->toBe(['ersatzteile'])
        ->and($results[0]->rank(HybridSearch::TRIGRAM))->toBe(1)
        ->and($results[0]->rank(HybridSearch::FULLTEXT))->toBeNull();
});

it('only searches the requested locale and sources', function () {
    searchCorpus();
    $search = app(HybridSearch::class);

    expect(searchKeys($search->search('Germany delivery', 'en')))->toBe(['lieferzeiten'])
        ->and($search->search('Lieferung', 'en'))->toBe([])
        ->and($search->search('Lieferung', 'de', sources: ['product']))->toBe([])
        ->and($search->search('   ', 'de'))->toBe([]);
});

it('limits the number of results', function () {
    searchCorpus();

    expect(app(HybridSearch::class)->search('Lieferung Rechnung Ersatzteil', 'de', limit: 2))->toHaveCount(2);
});

it('adds the vector signal when embeddings are enabled', function () {
    config(['ai.providers.gemini.key' => 'test-key']);

    // Toy embeddings: one axis per topic, so "Geld" lands near the invoice section.
    Embeddings::fake(function (EmbeddingsPrompt $prompt) {
        return array_map(function (string $text) {
            $vector = array_fill(0, 768, 0.0);
            $axis = match (true) {
                str_contains($text, 'Rechnung'), str_contains($text, 'Geld') => 0,
                str_contains($text, 'Liefer') => 1,
                default => 2,
            };
            $vector[$axis] = 1.0;

            return $vector;
        }, $prompt->inputs);
    });

    searchCorpus();
    $results = app(HybridSearch::class)->search('Wie zahle ich später mein Geld?', 'de');

    expect(searchKeys($results)[0])->toBe('rechnung')
        ->and($results[0]->rank(HybridSearch::VECTOR))->toBe(1);

    Embeddings::assertGenerated(fn (EmbeddingsPrompt $prompt) => $prompt->providerOptions === ['taskType' => 'RETRIEVAL_QUERY']);
});

it('extracts meaningful words for trigram matching', function () {
    expect(HybridSearch::terms('Wie lange dauert der Versand nach Österreich? Wie, wie!'))
        ->toBe(['lange', 'dauert', 'versand', 'österreich']);
});
