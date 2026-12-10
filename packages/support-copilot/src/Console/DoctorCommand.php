<?php

namespace Krivbass3d\SupportCopilot\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Krivbass3d\SupportCopilot\Answering\FakeLlm;
use Krivbass3d\SupportCopilot\Embeddings\Embedder;
use Krivbass3d\SupportCopilot\Models\Chunk;
use Krivbass3d\SupportCopilot\Security\InjectionDetector;
use Krivbass3d\SupportCopilot\Security\InjectionVerdict;
use Krivbass3d\SupportCopilot\Usage\DailyBudget;
use Throwable;

class DoctorCommand extends Command
{
    protected $signature = 'copilot:doctor';

    protected $description = 'Check that the environment is ready for Support-Copilot';

    private const OK = 'ok';

    private const WARN = 'warn';

    private const FAIL = 'fail';

    public function handle(): int
    {
        $results = [
            $this->checkDatabase(),
            $this->checkDriver(),
            $this->checkPgvector(),
            $this->checkTextSearchConfigs(),
            $this->checkTrigram(),
            $this->checkLocales(),
            $this->checkAppKey(),
            $this->checkLlmKey(),
            $this->checkEmbeddings(),
            $this->checkIndex(),
            $this->checkSecurity(),
            $this->checkIndexInjections(),
            $this->checkUsage(),
        ];

        $icons = [self::OK => '✅', self::WARN => '⚠️', self::FAIL => '❌'];

        $this->table(
            ['', 'Check', 'Details'],
            array_map(fn (array $r) => [$icons[$r[0]], $r[1], $r[2]], $results),
        );

        $failed = count(array_filter($results, fn (array $r) => $r[0] === self::FAIL));

        if ($failed > 0) {
            $this->components->error("{$failed} check(s) failed.");

            return self::FAILURE;
        }

        $this->components->info('Support-Copilot environment looks good.');

        return self::SUCCESS;
    }

    /** @return array{string, string, string} */
    private function checkDatabase(): array
    {
        try {
            $version = DB::scalar('select version()');

            return [self::OK, 'Database connection', (string) strtok((string) $version, ',')];
        } catch (Throwable $e) {
            return [self::FAIL, 'Database connection', $e->getMessage()];
        }
    }

    /** @return array{string, string, string} */
    private function checkDriver(): array
    {
        $driver = DB::connection()->getDriverName();

        return $driver === 'pgsql'
            ? [self::OK, 'Database driver', 'pgsql']
            : [self::FAIL, 'Database driver', "pgsql required, got {$driver}"];
    }

    /** @return array{string, string, string} */
    private function checkPgvector(): array
    {
        try {
            $version = DB::table('pg_extension')->where('extname', 'vector')->value('extversion');

            return $version
                ? [self::OK, 'pgvector extension', "vector {$version}"]
                : [self::FAIL, 'pgvector extension', DB::table('pg_available_extensions')->where('name', 'vector')->exists()
                    ? 'not enabled, run php artisan migrate'
                    : 'not installed on this Postgres server, install pgvector first'];
        } catch (Throwable $e) {
            return [self::FAIL, 'pgvector extension', $e->getMessage()];
        }
    }

    /** @return array{string, string, string} */
    private function checkTextSearchConfigs(): array
    {
        try {
            $found = DB::table('pg_ts_config')
                ->whereIn('cfgname', ['german', 'english'])
                ->pluck('cfgname')
                ->all();
            $missing = array_diff(['german', 'english'], $found);

            return $missing === []
                ? [self::OK, 'Full-text search configs', 'german, english']
                : [self::FAIL, 'Full-text search configs', 'missing: '.implode(', ', $missing)];
        } catch (Throwable $e) {
            return [self::FAIL, 'Full-text search configs', $e->getMessage()];
        }
    }

    /** @return array{string, string, string} */
    private function checkLocales(): array
    {
        $locales = (array) config('support-copilot.locales', []);

        return $locales !== []
            ? [self::OK, 'Assistant locales', implode(', ', $locales)]
            : [self::FAIL, 'Assistant locales', 'support-copilot.locales is empty'];
    }

    /** @return array{string, string, string} */
    private function checkAppKey(): array
    {
        return filled(config('app.key'))
            ? [self::OK, 'APP_KEY', 'set']
            : [self::FAIL, 'APP_KEY', 'missing, run php artisan key:generate'];
    }

    /** @return array{string, string, string} */
    private function checkLlmKey(): array
    {
        if (config('support-copilot.llm.provider') === FakeLlm::PROVIDER) {
            return [self::WARN, 'LLM', 'demo mode (provider "fake"): answers quote the sources, no model is called'];
        }

        return filled(config('support-copilot.llm.api_key'))
            ? [self::OK, 'GEMINI_API_KEY', 'set']
            : [self::WARN, 'GEMINI_API_KEY', 'not set yet (needed for embeddings and from step 4)'];
    }

    /** @return array{string, string, string} */
    private function checkTrigram(): array
    {
        try {
            $version = DB::table('pg_extension')->where('extname', 'pg_trgm')->value('extversion');

            return $version
                ? [self::OK, 'pg_trgm extension', "pg_trgm {$version}"]
                : [self::FAIL, 'pg_trgm extension', 'not enabled, run php artisan migrate'];
        } catch (Throwable $e) {
            return [self::FAIL, 'pg_trgm extension', $e->getMessage()];
        }
    }

    /** @return array{string, string, string} */
    private function checkEmbeddings(): array
    {
        if (! is_array(config('ai.providers'))) {
            return [self::FAIL, 'Embeddings', 'config/ai.php missing, run php artisan vendor:publish --tag=ai-config'];
        }

        $embedder = app(Embedder::class);

        return $embedder->enabled()
            ? [self::OK, 'Embeddings', (string) $embedder->model()]
            : [self::WARN, 'Embeddings', 'disabled (no API key): keyword search only'];
    }

    /** @return array{string, string, string} */
    private function checkIndex(): array
    {
        try {
            $total = Chunk::query()->count();
            $missing = Chunk::query()->whereNull('embedding')->count();
        } catch (Throwable) {
            return [self::FAIL, 'Retrieval index', 'table missing, run php artisan migrate'];
        }

        if ($total === 0) {
            return [self::WARN, 'Retrieval index', 'empty, run php artisan copilot:index'];
        }

        $details = "{$total} chunks, {$missing} without embedding";

        return $missing > 0 && app(Embedder::class)->enabled()
            ? [self::WARN, 'Retrieval index', "{$details}, run php artisan copilot:index"]
            : [self::OK, 'Retrieval index', $details];
    }

    /**
     * Request log and daily budget: the budget is computed from the log.
     *
     * @return array{string, string, string}
     */
    private function checkUsage(): array
    {
        $log = (bool) config('support-copilot.usage.log', true);
        $budget = app(DailyBudget::class);

        try {
            $spent = $log ? $budget->spentToday() : 0.0;
        } catch (Throwable) {
            return [self::FAIL, 'Request log', 'table missing, run php artisan migrate'];
        }

        $details = 'log '.($log ? 'on' : 'off').', today '.number_format($spent, 4).' €, budget '
            .($budget->enabled() ? rtrim(rtrim(number_format($budget->limit(), 4), '0'), '.').' €/day' : 'off');

        return match (true) {
            $budget->enabled() && ! $log => [self::WARN, 'Request log', "{$details} (the budget needs the log)"],
            $budget->exceeded() => [self::WARN, 'Request log', "{$details}, exceeded: assistant paused until midnight"],
            default => [self::OK, 'Request log', $details],
        };
    }

    /** @return array{string, string, string} */
    private function checkSecurity(): array
    {
        $mode = (string) config('support-copilot.security.injection.mode', 'block');
        $pii = (bool) config('support-copilot.security.pii.enabled', true);
        $output = (bool) config('support-copilot.security.output.enabled', true);

        if (! in_array($mode, ['block', 'flag', 'off'], true)) {
            return [self::FAIL, 'Security', "injection mode must be block, flag or off, got {$mode}"];
        }

        $details = 'PII masking '.($pii ? 'on' : 'off').", injection {$mode}, output guard ".($output ? 'on' : 'off');

        return $pii && $mode === 'block' && $output
            ? [self::OK, 'Security', $details]
            : [self::WARN, 'Security', $details];
    }

    /**
     * Indirect prompt injection: indexed help pages and product texts that
     * look like instructions to the model.
     *
     * @return array{string, string, string}
     */
    private function checkIndexInjections(): array
    {
        $detector = app(InjectionDetector::class);
        $flagged = [];

        try {
            foreach (Chunk::query()->select(['id', 'title', 'content'])->lazyById(200) as $chunk) {
                if ($detector->inspect($chunk->title."\n".$chunk->content)->level !== InjectionVerdict::NONE) {
                    $flagged[] = $chunk->title;
                }
            }
        } catch (Throwable) {
            return [self::WARN, 'Index injection scan', 'skipped: index not available'];
        }

        if ($flagged === []) {
            return [self::OK, 'Index injection scan', 'no instruction-like texts'];
        }

        $examples = implode(', ', array_slice(array_unique($flagged), 0, 5));

        return [self::WARN, 'Index injection scan', count($flagged)." chunk(s) look like instructions: {$examples}"];
    }
}
