@props(['items'])
{{-- $items: list of [label, url|null]; the last item is the current page. --}}
<nav aria-label="{{ __('Breadcrumb') }}" class="mb-6 text-sm text-stone-500">
    <ol class="flex flex-wrap items-center gap-1.5">
        @foreach ($items as [$label, $url])
            <li class="flex items-center gap-1.5">
                @if (! $loop->first)<span aria-hidden="true">›</span>@endif
                @if ($url && ! $loop->last)
                    <a href="{{ $url }}" class="hover:text-teal-700">{{ $label }}</a>
                @else
                    <span @if ($loop->last) aria-current="page" class="text-stone-700" @endif>{{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
