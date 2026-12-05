<?php

namespace Krivbass3d\SupportCopilot\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Krivbass3d\SupportCopilot\Search\HybridSearch;
use Krivbass3d\SupportCopilot\Search\SearchResult;

class SearchCommand extends Command
{
    protected $signature = 'copilot:search
        {query : The question to search for}
        {--locale= : Locale of the question (default: first assistant locale)}
        {--limit= : Number of results}
        {--source=* : Only these sources}';

    protected $description = 'Debug hybrid retrieval: top results with the rank of each signal';

    public function handle(HybridSearch $search): int
    {
        $locale = (string) ($this->option('locale') ?: (config('support-copilot.locales')[0] ?? 'de'));
        $limit = (int) ($this->option('limit') ?: config('support-copilot.search.limit', 5));
        /** @var list<string> $sources */
        $sources = (array) $this->option('source');

        $results = $search->search((string) $this->argument('query'), $locale, $limit, $sources === [] ? null : $sources);

        if ($results === []) {
            $this->components->warn('No results. Is the index built? Run php artisan copilot:index');

            return self::SUCCESS;
        }

        $rank = fn (SearchResult $result, string $signal) => $result->rank($signal) ?? '–';

        $this->table(
            ['#', 'Score', 'Vec', 'Sim', 'FTS', 'Trgm', 'Source', 'Title', 'URL'],
            array_map(fn (SearchResult $result, int $index) => [
                $index + 1,
                number_format($result->score, 4),
                $rank($result, HybridSearch::VECTOR),
                $result->similarity !== null ? number_format($result->similarity, 3) : '–',
                $rank($result, HybridSearch::FULLTEXT),
                $rank($result, HybridSearch::TRIGRAM),
                $result->chunk->source,
                Str::limit($result->chunk->title, 60),
                $result->chunk->url ?? '',
            ], $results, array_keys($results)),
        );

        return self::SUCCESS;
    }
}
