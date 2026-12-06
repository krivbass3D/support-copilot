<x-mail::message>
{{ __('support-copilot::mail.greeting') }}

{{ __('support-copilot::mail.intro', ['shop' => $shop]) }}

<x-mail::panel>
{!! nl2br(e($text)) !!}
</x-mail::panel>

{{ __('support-copilot::mail.outro') }}

{{ __('support-copilot::mail.signature', ['name' => $author ?: $shop]) }}
</x-mail::message>
