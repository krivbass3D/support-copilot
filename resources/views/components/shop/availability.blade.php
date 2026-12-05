@props(['availability', 'compact' => false])
@php
    use App\Shop\Catalog\Availability;

    $color = match ($availability->status) {
        Availability::IN_STOCK => 'bg-emerald-500',
        Availability::LOW_STOCK => 'bg-amber-500',
        Availability::PREORDER, Availability::BACKORDER => 'bg-sky-500',
        default => 'bg-stone-400',
    };
    $short = match ($availability->status) {
        Availability::IN_STOCK => __('In stock'),
        Availability::LOW_STOCK => __('Only :count left', ['count' => $availability->stock]),
        Availability::PREORDER => __('Pre-order'),
        Availability::BACKORDER => __('Back-ordered'),
        default => __('Sold out'),
    };
@endphp
<p {{ $attributes->class(['flex items-center gap-1.5 text-xs' => $compact, 'flex items-center gap-2 text-sm' => ! $compact]) }}>
    <span class="size-2 shrink-0 rounded-full {{ $color }}" aria-hidden="true"></span>
    <span>{{ $compact ? $short : $availability->label() }}</span>
</p>
