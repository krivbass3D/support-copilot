@php
    use Krivbass3d\SupportCopilot\Conversations\MessageRole;

    /** @var \Illuminate\Support\Collection<int, \Krivbass3d\SupportCopilot\Models\Message> $messages */
    $messages = $getState() ?? collect();
@endphp
<div style="display: flex; flex-direction: column; gap: .75rem;">
    @forelse ($messages as $message)
        @php
            $isCustomer = $message->role === MessageRole::User;
            $isOperator = $message->role === MessageRole::Operator;
            $background = $isCustomer ? 'rgba(15,118,110,.10)' : ($isOperator ? 'rgba(245,158,11,.15)' : 'rgba(120,113,108,.10)');
        @endphp
        <div style="max-width: 85%; {{ $isCustomer ? 'align-self: flex-start;' : 'align-self: flex-end;' }} background: {{ $background }}; border-radius: .75rem; padding: .6rem .8rem;">
            <div style="font-size: .75rem; opacity: .7; margin-bottom: .2rem;">
                {{ __('support-copilot::admin.roles.'.$message->role->value) }}
                @if ($isOperator && $message->author_name) · {{ $message->author_name }} @endif
                · {{ $message->created_at?->format('d.m.Y H:i') }}
                @if (! $isOperator && $message->status && $message->status !== 'answered')
                    · <span style="font-weight: 600;">{{ $message->status }}</span>
                @endif
            </div>
            <div style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $message->content }}</div>
            @if (! empty($message->meta['citations']))
                <div style="font-size: .75rem; opacity: .7; margin-top: .3rem;">
                    {{ __('support-copilot::admin.sources') }}:
                    {{ collect($message->meta['citations'])->pluck('title')->implode(' · ') }}
                </div>
            @endif
        </div>
    @empty
        <p style="opacity: .7;">{{ __('support-copilot::admin.no_messages') }}</p>
    @endforelse
</div>
