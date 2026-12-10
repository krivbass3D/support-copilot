<?php

namespace Krivbass3d\SupportCopilot\Http;

/**
 * What the chat widget needs to start: endpoints, locale, limits, texts.
 * Rendered into the Blade component, or served as JSON for the one-line
 * embed (GET {prefix}/widget/config).
 */
final class WidgetConfig
{
    /**
     * @return array<string, mixed>
     */
    public static function make(?string $locale = null, ?string $privacyUrl = null, ?string $loginUrl = null): array
    {
        $locale = self::locale($locale);
        $signedIn = auth()->check();

        return [
            'endpoint' => route('support-copilot.ask.stream'),
            'handoffEndpoint' => config('support-copilot.handoff.enabled') ? route('support-copilot.handoff') : null,
            'conversationEndpoint' => route('support-copilot.conversation'),
            // Ratings hang on request log rows: no log, no thumbs.
            'feedbackEndpoint' => config('support-copilot.feedback.enabled') && config('support-copilot.usage.log') ? route('support-copilot.feedback') : null,
            'feedbackMaxChars' => (int) config('support-copilot.feedback.max_comment_chars', 500),
            'locale' => $locale,
            'signedIn' => $signedIn,
            'maxChars' => (int) config('support-copilot.answering.max_question_chars', 500),
            'privacyUrl' => $privacyUrl,
            'loginUrl' => $signedIn ? null : $loginUrl,
            'strings' => trans('support-copilot::widget', [], $locale),
        ];
    }

    /** The given locale if the assistant supports it, else the app locale, else the first configured one. */
    public static function locale(?string $locale): string
    {
        $locales = array_map('strval', (array) config('support-copilot.locales'));

        foreach ([$locale, app()->getLocale()] as $candidate) {
            if ($candidate !== null && in_array($candidate, $locales, true)) {
                return $candidate;
            }
        }

        return $locales[0] ?? 'de';
    }
}
