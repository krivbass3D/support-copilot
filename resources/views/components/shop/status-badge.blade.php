@props(['details'])
@php
    // Full class names so Tailwind picks them up.
    $classes = match ($details->statusColor()) {
        'amber' => 'bg-amber-100 text-amber-900',
        'sky' => 'bg-sky-100 text-sky-900',
        'indigo' => 'bg-indigo-100 text-indigo-900',
        'emerald' => 'bg-emerald-100 text-emerald-900',
        default => 'bg-stone-200 text-stone-800',
    };
@endphp
<span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $classes }}">{{ $details->statusLabel() }}</span>
