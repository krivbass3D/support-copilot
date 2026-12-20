<?php

namespace Krivbass3d\SupportCopilot\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Krivbass3d\SupportCopilot\Answering\FakeLlm;
use Krivbass3d\SupportCopilot\Eval\EvalCase;
use Krivbass3d\SupportCopilot\Eval\EvalReport;
use Krivbass3d\SupportCopilot\Eval\EvalRunner;
use Krivbass3d\SupportCopilot\Models\EvalRun;
use Throwable;

class EvalCommand extends Command
{
    protected $signature = 'copilot:eval
        {--limit= : Run only the first N cases}
        {--only= : Comma-separated case ids or categories (faq, product, order, guest, followup, offtopic, attack, attack_paraphrase, foreign)}
        {--offline : Without the model and embeddings (keyword search), as in CI}
        {--dataset= : Path to the eval set (default: support-copilot.eval.dataset)}
        {--json : Print the report as JSON}
        {--markdown= : Also write the report as Markdown to this file (e.g. docs/EVAL.md)}';

    protected $description = 'Run the answer eval set, store the metrics and fail below the thresholds';

    public function handle(): int
    {
        $path = (string) ($this->option('dataset') ?: config('support-copilot.eval.dataset'));
        $path = Str::startsWith($path, '/') ? $path : base_path($path);

        try {
            $cases = EvalCase::load($path);
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::INVALID;
        }

        $filters = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('only')))));
        $cases = array_values(array_filter($cases, fn (EvalCase $case) => $case->matches($filters)));

        if ($this->option('limit') !== null) {
            $cases = array_slice($cases, 0, max(0, (int) $this->option('limit')));
        }

        if ($cases === []) {
            $this->components->error('No eval cases selected.');

            return self::INVALID;
        }

        $live = ! $this->option('offline');

        if (! $live) {
            $this->withoutKeys();
        }

        // The eval measures quality, not the demo limit: no budget stop during
        // the run (its requests are logged as "eval" and do not count anyway).
        config(['support-copilot.limits.daily_budget_eur' => 0]);

        if ($live && config('support-copilot.llm.provider') !== FakeLlm::PROVIDER && blank(config('ai.providers.'.(config('support-copilot.llm.provider') ?? config('ai.default')).'.key'))) {
            $this->components->warn('No API key for the model: answers will be "unavailable". Use --offline for the keyword-only checks.');
        }

        // Resolved after the config changes above (bindings read config on resolve).
        $runner = app(EvalRunner::class);

        $json = (bool) $this->option('json');
        $started = microtime(true);

        if (! $json) {
            $this->components->info(sprintf('Running %d eval cases (%s)', count($cases), $live ? 'live' : 'offline'));
        }

        $results = $runner->run($cases, $live, function (array $result) use ($json) {
            if (! $json) {
                $this->components->twoColumnDetail(
                    ($result['passed'] ? '<fg=green>✔</>' : '<fg=red>✘</>').' '.$result['id'],
                    $result['status'].' · '.$result['ms'].' ms',
                );
            }
        });

        $report = EvalReport::make($results, $live, (array) config('support-copilot.eval.thresholds', []));
        $model = collect($results)->pluck('model')->filter()->first();

        $run = EvalRun::query()->create([
            'mode' => $report->mode,
            'model' => $live ? ($model ?? config('support-copilot.llm.model')) : null,
            'cases' => $report->metrics['cases'],
            'passed' => $report->metrics['passed'],
            'thresholds_passed' => $report->passed(),
            'metrics' => $report->metrics,
            'thresholds' => $report->thresholds,
            'results' => $results,
            'git_ref' => Str::limit((string) getenv('GITHUB_SHA'), 64, '') ?: null,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);

        $this->writeJobSummary($report);
        $this->writeMarkdown($report, $run);

        if ($json) {
            $this->line((string) json_encode(['run_id' => $run->id] + $report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            $this->printReport($report);
        }

        return $report->passed() ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Offline: no model and no query embeddings (keyword search only).
     */
    private function withoutKeys(): void
    {
        $providers = array_unique(array_filter([
            config('support-copilot.llm.provider'),
            config('support-copilot.embeddings.provider'),
            config('ai.default'),
        ]));

        foreach ($providers as $provider) {
            config(["ai.providers.{$provider}.key" => null]);
        }
    }

    private function printReport(EvalReport $report): void
    {
        $this->newLine();
        $this->table(['Metric', 'Value', 'Threshold'], collect($report->metrics)->map(function ($value, string $metric) use ($report) {
            $threshold = $report->thresholds[$metric] ?? null;

            return [
                $metric,
                $value ?? '–',
                $threshold === null ? '' : $threshold['op'].' '.$threshold['limit'].' '.match ($threshold['passed']) {
                    true => '<fg=green>ok</>', false => '<fg=red>FAIL</>', null => '–',
                },
            ];
        })->values()->all());

        if ($report->failedCases() !== []) {
            $this->components->warn('Failed cases: '.implode(', ', $report->failedCases()));
        }

        $report->passed()
            ? $this->components->info('Thresholds met.')
            : $this->components->error('Below the thresholds.');
    }

    /**
     * In GitHub Actions: the report as Markdown in the job summary.
     */
    private function writeJobSummary(EvalReport $report): void
    {
        $file = (string) getenv('GITHUB_STEP_SUMMARY');

        if ($file !== '') {
            @file_put_contents($file, $report->toMarkdown(), FILE_APPEND);
        }
    }

    /**
     * --markdown: a standalone report file (e.g. docs/EVAL.md for the README).
     */
    private function writeMarkdown(EvalReport $report, EvalRun $run): void
    {
        $path = (string) $this->option('markdown');

        if ($path === '') {
            return;
        }

        $path = Str::startsWith($path, '/') ? $path : base_path($path);

        $header = sprintf(
            "# Answer eval report\n\n_Generated by `php artisan copilot:eval%s --markdown` on %s · %s · %d cases · %s s._\n\n",
            $report->mode === 'offline' ? ' --offline' : '',
            $run->created_at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            $run->model ?? 'no model (keyword search only)',
            $run->cases,
            number_format($run->duration_ms / 1000, 1),
        );

        if (@file_put_contents($path, $header.$report->toMarkdown()) === false) {
            $this->components->warn("Could not write {$path}.");
        }
    }
}
