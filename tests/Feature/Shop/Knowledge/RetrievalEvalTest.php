<?php

use App\Shop\Knowledge\HelpKnowledgeSource;
use App\Shop\Knowledge\ProductKnowledgeSource;
use App\Shop\Support\LocalizedUrl;
use Database\Seeders\Shop\CatalogSeeder;
use Database\Seeders\Shop\ShopSettingsSeeder;
use Krivbass3d\SupportCopilot\Indexing\Indexer;
use Krivbass3d\SupportCopilot\Models\Chunk;
use Krivbass3d\SupportCopilot\Search\HybridSearch;
use Krivbass3d\SupportCopilot\Search\SearchResult;

/**
 * Retrieval quality on the mini-eval set (database/data/eval/retrieval.json)
 * with keyword signals only (no API key in CI). With embeddings the score
 * should only go up; the full eval with metrics follows in step 10.
 */
const RETRIEVAL_MIN_RECALL = 0.85;

/**
 * @return array{k: int, questions: list<array{locale: string, question: string, expected: list<string>}>}
 */
function retrievalEvalSet(): array
{
    return json_decode((string) file_get_contents(database_path('data/eval/retrieval.json')), true, flags: JSON_THROW_ON_ERROR);
}

beforeEach(function () {
    config([
        'ai.providers.gemini.key' => null,
        'support-copilot.indexing.sources' => [HelpKnowledgeSource::class, ProductKnowledgeSource::class],
    ]);
    $this->seed([ShopSettingsSeeder::class, CatalogSeeder::class]);
    LocalizedUrl::flush();
    app(Indexer::class)->run();
});

it('only expects URLs that exist in the index', function () {
    $urls = Chunk::query()->pluck('url')->all();
    $expected = collect(retrievalEvalSet()['questions'])->pluck('expected')->flatten()->unique()->all();

    expect(array_diff($expected, $urls))->toBe([]);
});

it('finds the expected source in the top k for most questions', function () {
    $set = retrievalEvalSet();
    $search = app(HybridSearch::class);
    $misses = [];

    foreach ($set['questions'] as $question) {
        $urls = array_map(fn (SearchResult $r) => $r->chunk->url, $search->search($question['question'], $question['locale'], $set['k']));

        if (array_intersect($urls, $question['expected']) === []) {
            $misses[] = $question['question'];
        }
    }

    $recall = 1 - count($misses) / count($set['questions']);

    expect($recall)->toBeGreaterThanOrEqual(RETRIEVAL_MIN_RECALL, 'Missed: '.implode(' | ', $misses));
});
