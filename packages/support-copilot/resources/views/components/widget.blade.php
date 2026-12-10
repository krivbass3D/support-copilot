@props([
    'locale' => null,
    'privacyUrl' => null,
    'loginUrl' => null,
])
@php
    use Krivbass3d\SupportCopilot\Http\WidgetScriptController;

    $locales = (array) config('support-copilot.locales');
    $locale = in_array($locale ?? app()->getLocale(), $locales, true) ? ($locale ?? app()->getLocale()) : ($locales[0] ?? 'de');
    $maxChars = (int) config('support-copilot.answering.max_question_chars', 500);

    $widgetConfig = [
        'endpoint' => route('support-copilot.ask.stream'),
        'handoffEndpoint' => config('support-copilot.handoff.enabled') ? route('support-copilot.handoff') : null,
        'conversationEndpoint' => route('support-copilot.conversation'),
        // Ratings hang on request log rows: no log, no thumbs.
        'feedbackEndpoint' => config('support-copilot.feedback.enabled') && config('support-copilot.usage.log') ? route('support-copilot.feedback') : null,
        'feedbackMaxChars' => (int) config('support-copilot.feedback.max_comment_chars', 500),
        'locale' => $locale,
        'signedIn' => auth()->check(),
        'maxChars' => $maxChars,
        'privacyUrl' => $privacyUrl,
        'loginUrl' => auth()->check() ? null : $loginUrl,
        'strings' => trans('support-copilot::widget', [], $locale),
    ];
@endphp
@if (config('support-copilot.widget.enabled') && config('support-copilot.routes.enabled'))
    <div {{ $attributes->merge(['id' => 'support-copilot-widget']) }} data-config='@json($widgetConfig)'></div>
    <script src="{{ route('support-copilot.widget.js', ['v' => WidgetScriptController::version()]) }}" defer></script>
@endif
