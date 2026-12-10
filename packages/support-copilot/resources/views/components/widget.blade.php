@props([
    'locale' => null,
    'privacyUrl' => null,
    'loginUrl' => null,
])
@php
    use Krivbass3d\SupportCopilot\Http\WidgetConfig;
    use Krivbass3d\SupportCopilot\Http\WidgetScriptController;

    $widgetConfig = WidgetConfig::make($locale, $privacyUrl, $loginUrl);
@endphp
@if (config('support-copilot.widget.enabled') && config('support-copilot.routes.enabled'))
    <div {{ $attributes->merge(['id' => 'support-copilot-widget']) }} data-config='@json($widgetConfig)'></div>
    <script src="{{ route('support-copilot.widget.js', ['v' => WidgetScriptController::version()]) }}" defer></script>
@endif
