<?php

namespace Krivbass3d\SupportCopilot\Console;

use Illuminate\Console\Command;
use Krivbass3d\SupportCopilot\Indexing\Indexer;
use Laravel\Ai\Exceptions\FailoverableException;
use Throwable;

class IndexCommand extends Command
{
    protected $signature = 'copilot:index
        {--source=* : Only these sources (default: all)}
        {--locale=* : Only these locales (default: all assistant locales)}
        {--fresh : Delete existing chunks first and rebuild (re-embeds everything)}
        {--dry-run : Show what would change without writing or embedding}
        {--changed : Skip sources unchanged since the last run (used by the scheduled auto-reindex)}';

    protected $description = 'Build or update the retrieval index (chunks, full-text, embeddings)';

    public function handle(Indexer $indexer): int
    {
        /** @var list<string> $sources */
        $sources = (array) $this->option('source');
        /** @var list<string> $locales */
        $locales = (array) $this->option('locale');

        try {
            $report = $indexer->run(
                $sources === [] ? null : $sources,
                $locales === [] ? null : $locales,
                (bool) $this->option('fresh'),
                (bool) $this->option('dry-run'),
                (bool) $this->option('changed'),
            );
        } catch (FailoverableException $e) {
            // Rate limit, quota or overload even after retries. Embedded batches are saved.
            $this->components->error('Indexing stopped: '.$e->getMessage());
            $this->components->warn('Progress is saved. Wait a minute and run the command again to continue; the daily free-tier quota resets at midnight Pacific time.');

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->components->error('Indexing failed: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($report->rows() === []) {
            $this->components->warn('No knowledge sources registered.');

            return self::SUCCESS;
        }

        $this->table(
            ['Source', 'Locale', 'Documents', 'Created', 'Updated', 'Unchanged', 'Deleted', 'Embedded'],
            $report->rows(),
        );

        if ($report->skipped() !== []) {
            $this->components->twoColumnDetail('Unchanged since last run', implode(', ', $report->skipped()));
        }

        if ($report->dryRun) {
            $this->components->info('Dry run: nothing was written.');
        } elseif (! $report->embeddingsEnabled) {
            $this->components->warn('Embeddings are disabled (no API key): keyword search only. Run again after setting the key.');
        }

        $this->components->info('Index is up to date.');

        return self::SUCCESS;
    }
}
