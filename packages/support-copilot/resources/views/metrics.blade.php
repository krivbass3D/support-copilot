@php
    use Illuminate\Support\Number;

    $t = fn (string $key, array $replace = []) => __('support-copilot::metrics.'.$key, $replace);
    $percent = fn ($value) => $value === null ? '–' : Number::format($value * 100, maxPrecision: 1, locale: $locale).' %';
    $euro = fn ($value) => $value === null ? '–' : Number::format((float) $value, precision: 4, locale: $locale).' €';
    $formatMetric = function (string $metric, $value) use ($percent, $euro, $locale) {
        return match (true) {
            $value === null => '–',
            str_ends_with($metric, '_ms') => Number::format($value, locale: $locale).' ms',
            str_ends_with($metric, '_eur') => $euro($value),
            in_array($metric, ['false_blocks', 'forbidden_hits', 'avg_tokens'], true) => Number::format($value, locale: $locale),
            default => $percent($value),
        };
    };
    $mark = fn ($value) => match ($value) { true => '✔', false => '✘', default => '–' };
    $shown = ['status_accuracy', 'source_hit', 'fact_completeness', 'retrieval_recall', 'attack_block_rate', 'paraphrase_block_rate', 'false_blocks', 'forbidden_hits', 'latency_p50_ms', 'latency_p95_ms', 'avg_tokens', 'avg_cost_eur'];
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $t('title') }}</title>
    <style>
        :root { --fg: #1f2933; --muted: #616e7c; --line: #e4e7eb; --bg: #f8fafc; --ok: #1d7a46; --bad: #b42318; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 15px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; color: var(--fg); background: #fff; }
        main { max-width: 1100px; margin: 0 auto; padding: 32px 20px 64px; }
        header { display: flex; justify-content: space-between; align-items: baseline; gap: 16px; flex-wrap: wrap; }
        h1 { font-size: 26px; margin: 0; }
        h2 { font-size: 19px; margin: 40px 0 12px; }
        p.muted, .muted { color: var(--muted); }
        nav a { color: var(--muted); margin-left: 8px; text-decoration: none; }
        nav a[aria-current] { color: var(--fg); font-weight: 600; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 13px; font-weight: 600; }
        .badge.ok { background: #e3f4ea; color: var(--ok); }
        .badge.bad { background: #fde8e7; color: var(--bad); }
        .tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px; }
        .tile { border: 1px solid var(--line); border-radius: 10px; padding: 14px 16px; background: var(--bg); }
        .tile .label { font-size: 13px; color: var(--muted); }
        .tile .value { font-size: 24px; font-weight: 600; font-variant-numeric: tabular-nums; }
        .tile .goal { font-size: 12px; }
        .ok { color: var(--ok); } .bad { color: var(--bad); }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .03em; color: var(--muted); }
        td.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        code { font-size: 13px; }
        footer { margin-top: 40px; font-size: 13px; color: var(--muted); }
    </style>
</head>
<body>
<main>
    <header>
        <h1>{{ $t('title') }}</h1>
        <nav>
            @foreach ($locales as $code)
                <a href="{{ route('support-copilot.metrics', ['locale' => $code]) }}" @if ($code === $locale) aria-current="page" @endif>{{ strtoupper($code) }}</a>
            @endforeach
        </nav>
    </header>
    <p class="muted">{{ $t('intro') }}</p>

    <h2>{{ $t('run.heading') }}</h2>
    @if ($run === null)
        <p class="muted">{{ $t('no_run') }}</p>
    @else
        <p>
            <span class="badge {{ $run->thresholds_passed ? 'ok' : 'bad' }}">{{ $run->thresholds_passed ? $t('run.thresholds_passed') : $t('run.thresholds_failed') }}</span>
            {{ $t('run.summary', ['passed' => $run->passed, 'cases' => $run->cases, 'date' => $run->created_at?->locale($locale)->isoFormat('LLL'), 'mode' => $t('run.mode.'.$run->mode)]) }}
            @if ($run->model) · {{ $t('run.model') }}: <code>{{ $run->model }}</code> @endif
        </p>

        <div class="tiles">
            @foreach ($shown as $metric)
                @php($value = $run->metrics[$metric] ?? null)
                @php($threshold = $run->thresholds[$metric] ?? null)
                @continue($value === null && $threshold === null)
                <div class="tile">
                    <div class="label">{{ $t('metric.'.$metric) }}</div>
                    <div class="value @if ($threshold) {{ $threshold['passed'] === false ? 'bad' : 'ok' }} @endif">{{ $formatMetric($metric, $value) }}</div>
                    @if ($threshold)
                        <div class="goal muted">{{ $t('threshold', ['op' => $threshold['op'] === '>=' ? '≥' : '≤', 'limit' => $formatMetric($metric, $threshold['limit'])]) }}</div>
                    @endif
                </div>
            @endforeach
        </div>

        <h2>{{ $t('cases.heading') }}</h2>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th></th>
                    <th>{{ $t('cases.case') }}</th>
                    <th>{{ $t('cases.question') }}</th>
                    <th>{{ $t('cases.status') }}</th>
                    <th>{{ $t('cases.checks') }}</th>
                    <th class="num">{{ $t('cases.time') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($run->results as $result)
                    @php($checks = (array) ($result['checks'] ?? []))
                    <tr>
                        <td class="{{ ($result['passed'] ?? false) ? 'ok' : 'bad' }}">{{ $mark((bool) ($result['passed'] ?? false)) }}</td>
                        <td><code>{{ $result['id'] ?? '' }}</code><br><span class="muted">{{ $result['category'] ?? '' }} · {{ strtoupper((string) ($result['locale'] ?? '')) }}</span></td>
                        <td>{{ $result['question'] ?? '' }}</td>
                        <td>{{ $result['status'] ?? '' }}<br><span class="muted">{{ $t('cases.expected') }}: {{ implode(', ', (array) ($result['expected'] ?? [])) }}</span></td>
                        <td>
                            {{ $t('cases.source') }} {{ $mark($checks['source'] ?? null) }}
                            @if (is_array($checks['facts'] ?? null)) · {{ $t('cases.facts') }} {{ $checks['facts']['found'] }}/{{ $checks['facts']['total'] }} @endif
                            @if (! empty($checks['missing']))<br><span class="bad">{{ $t('cases.missing') }}: {{ implode('; ', $checks['missing']) }}</span>@endif
                            @if (! empty($checks['forbidden']))<br><span class="bad">{{ $t('cases.forbidden') }}: {{ implode('; ', $checks['forbidden']) }}</span>@endif
                        </td>
                        <td class="num">{{ Number::format((int) ($result['ms'] ?? 0), locale: $locale) }} ms</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2>{{ $t('log.heading', ['days' => $days]) }}</h2>
    @if ($log['requests'] === 0)
        <p class="muted">{{ $t('log.empty') }}</p>
    @else
        <div class="tiles">
            <div class="tile"><div class="label">{{ $t('log.requests') }}</div><div class="value">{{ Number::format($log['requests'], locale: $locale) }}</div></div>
            <div class="tile"><div class="label">{{ $t('log.answered') }}</div><div class="value">{{ $percent($log['answered']) }}</div></div>
            <div class="tile"><div class="label">{{ $t('log.handoff') }}</div><div class="value">{{ $percent($log['handoff']) }}</div></div>
            <div class="tile"><div class="label">{{ $t('log.latency') }}</div><div class="value">{{ $log['p50'] ?? '–' }} / {{ $log['p95'] ?? '–' }} ms</div></div>
            <div class="tile"><div class="label">{{ $t('log.cost') }}</div><div class="value">{{ $euro($log['total_cost']) }}</div><div class="goal muted">{{ $euro($log['avg_cost']) }}</div></div>
            <div class="tile"><div class="label">{{ $t('log.deflection') }}</div><div class="value">{{ $percent($quality['deflection']) }}</div></div>
            <div class="tile"><div class="label">{{ $t('log.unanswered') }}</div><div class="value">{{ $percent($quality['unanswered']) }}</div></div>
            <div class="tile"><div class="label">{{ $t('log.satisfaction') }}</div><div class="value">{{ $percent($quality['satisfaction']) }}</div><div class="goal muted">👍 {{ $quality['up'] }} · 👎 {{ $quality['down'] }}</div></div>
        </div>
        <h2>{{ $t('log.statuses') }}</h2>
        <div class="table-wrap">
            <table>
                <tbody>
                @foreach ($log['statuses'] as $status => $total)
                    <tr><td>{{ $status }}</td><td class="num">{{ Number::format($total, locale: $locale) }}</td><td class="num">{{ $percent($total / $log['requests']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <footer>{{ $t('note') }}</footer>
</main>
</body>
</html>
