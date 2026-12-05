<?php

namespace Krivbass3d\SupportCopilot\Indexing;

/**
 * Result of one indexing run, per source and locale.
 */
final class IndexReport
{
    /** @var array<string, array{source: string, locale: string, documents: int, created: int, updated: int, unchanged: int, deleted: int, embedded: int}> */
    private array $rows = [];

    public function __construct(public readonly bool $dryRun = false, public readonly bool $embeddingsEnabled = false) {}

    /**
     * @param  array{documents?: int, created?: int, updated?: int, unchanged?: int, deleted?: int, embedded?: int}  $counts
     */
    public function add(string $source, string $locale, array $counts): void
    {
        $key = "{$source}.{$locale}";
        $row = $this->rows[$key] ?? ['source' => $source, 'locale' => $locale, 'documents' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'deleted' => 0, 'embedded' => 0];

        foreach ($counts as $name => $value) {
            $row[$name] += $value;
        }

        $this->rows[$key] = $row;
    }

    /**
     * @return list<array{source: string, locale: string, documents: int, created: int, updated: int, unchanged: int, deleted: int, embedded: int}>
     */
    public function rows(): array
    {
        return array_values($this->rows);
    }

    public function total(string $counter): int
    {
        return array_sum(array_column($this->rows, $counter));
    }
}
