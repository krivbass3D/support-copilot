@props(['price', 'compare' => null, 'from' => false, 'large' => false])
@use('App\Shop\Support\Money')
<p @class(['leading-tight', 'text-2xl' => $large])>
    @if ($compare)
        <span class="sr-only">{{ __('Previous price') }}</span>
        <s class="mr-1 text-sm text-stone-500">{{ Money::format($compare) }}</s>
        <span class="sr-only">{{ __('Now') }}</span>
    @endif
    <span @class(['font-bold', 'text-rose-700' => $compare])>
        @if ($from){{ __('from') }} @endif{{ Money::format($price) }}
    </span>
</p>
