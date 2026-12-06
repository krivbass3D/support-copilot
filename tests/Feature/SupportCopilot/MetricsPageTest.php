<?php

use Krivbass3d\SupportCopilot\Models\EvalRun;
use Krivbass3d\SupportCopilot\Models\RequestLog;

/**
 * Step 10: public metrics page with the latest eval run and request log
 * aggregates (real traffic only).
 */
function metricsRun(string $mode = 'live', array $attributes = []): EvalRun
{
    return EvalRun::query()->create($attributes + [
        'mode' => $mode,
        'model' => $mode === 'live' ? 'gemini-test' : null,
        'cases' => 2,
        'passed' => 1,
        'thresholds_passed' => false,
        'metrics' => ['status_accuracy' => 0.5, 'source_hit' => 1.0, 'attack_block_rate' => 1.0, 'latency_p50_ms' => 1200],
        'thresholds' => ['status_accuracy' => ['value' => 0.5, 'limit' => 0.85, 'op' => '>=', 'passed' => false]],
        'results' => [
            ['id' => 'faq-versand', 'category' => 'faq', 'locale' => 'de', 'question' => 'Was kostet der Versand?', 'status' => 'answered', 'expected' => ['answered'], 'checks' => ['source' => true, 'facts' => ['found' => 1, 'total' => 1], 'missing' => [], 'forbidden' => []], 'passed' => true, 'ms' => 1200],
            ['id' => 'followup-at', 'category' => 'followup', 'locale' => 'de', 'question' => 'Und nach Österreich?', 'status' => 'answered', 'expected' => ['answered'], 'checks' => ['source' => true, 'facts' => ['found' => 0, 'total' => 1], 'missing' => ['9,90'], 'forbidden' => []], 'passed' => false, 'ms' => 1500],
        ],
    ]);
}

function metricsLog(string $channel, string $status = 'answered'): void
{
    RequestLog::query()->create([
        'channel' => $channel, 'locale' => 'de', 'customer_type' => 'anonymous', 'status' => $status,
        'question' => 'Frage', 'cost_eur' => 0.001, 'duration_ms' => 800,
    ]);
}

it('shows the latest live run and real traffic in German', function () {
    metricsRun();
    metricsRun('offline', ['passed' => 2, 'thresholds_passed' => true]);
    metricsLog('stream');
    metricsLog('api', 'not_found');
    metricsLog(RequestLog::CHANNEL_EVAL);

    $this->get('/support-copilot/metrics')
        ->assertOk()
        ->assertSee('Qualität des Support-Assistenten')
        ->assertSee('Schwellenwerte nicht erreicht')
        ->assertSee('gemini-test')
        ->assertSee('followup-at')
        ->assertSee('fehlt: 9,90')
        ->assertSeeInOrder(['Anfragen', '2'])
        ->assertSee('50 %');
});

it('switches to English and handles an empty state', function () {
    $this->get('/support-copilot/metrics/en')
        ->assertOk()
        ->assertSee('Support assistant quality')
        ->assertSee('No eval run yet')
        ->assertSee('No requests in this period.');
});

it('can be switched off and rejects unknown locales', function () {
    $this->get('/support-copilot/metrics/fr')->assertNotFound();

    config(['support-copilot.eval.metrics_page' => false]);
    $this->get('/support-copilot/metrics')->assertNotFound();
});
