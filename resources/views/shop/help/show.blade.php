@use('App\Shop\Support\LocalizedUrl')
@php
    // Table of contents: H2 sections, FAQ questions grouped under their H2 group.
    $toc = collect($page->sections)->groupBy(fn ($section) => $section->group ?? '');
@endphp
<x-layouts.shop :title="$page->title" :alternates="$alternates" :description="collect($page->sections)->first()?->markdown">
    <x-shop.breadcrumbs :items="[
        [config('shop.name'), LocalizedUrl::route('home')],
        [__('Help & service'), LocalizedUrl::route('help.index')],
        [$page->title, null],
    ]" />

    <div class="grid gap-10 lg:grid-cols-[16rem_1fr]">
        <aside class="text-sm lg:sticky lg:top-6 lg:self-start">
            <nav aria-label="{{ __('On this page') }}">
                <p class="mb-2 font-semibold">{{ __('On this page') }}</p>
                <ul class="space-y-1.5">
                    @foreach ($toc as $group => $sections)
                        @if ($group !== '')
                            <li class="pt-2 font-medium text-stone-800">{{ $group }}</li>
                        @endif
                        @foreach ($sections as $section)
                            <li @class(['pl-3' => $group !== ''])><a href="#{{ $section->anchor }}" class="text-stone-600 hover:text-teal-700">{{ $section->heading }}</a></li>
                        @endforeach
                    @endforeach
                </ul>
            </nav>
            <nav class="mt-8 border-t border-stone-200 pt-4" aria-label="{{ __('Help pages') }}">
                <ul class="space-y-1.5">
                    @foreach ($pages as $other)
                        <li><a href="{{ url($other->path) }}" @class(['hover:text-teal-700', 'font-semibold text-teal-800' => $other->key === $page->key, 'text-stone-600' => $other->key !== $page->key])>{{ $other->title }}</a></li>
                    @endforeach
                </ul>
            </nav>
        </aside>

        <article class="help-content min-w-0 rounded-xl border border-stone-200 bg-white p-6 sm:p-8">
            @if ($legal)
                {{-- Real provider details from .env replace the fictional ones. --}}
                <h1>{{ $page->title }}</h1>
                <h2 id="anbieter">{{ __('Provider') }}</h2>
                <p>{{ $legal['name'] }}<br>
                    @foreach (preg_split('/\s*[|,]\s*/', $legal['address']) as $line){{ $line }}<br>@endforeach
                </p>
                @if ($legal['email'])
                    <h2 id="kontakt">{{ __('Contact') }}</h2>
                    <p>{{ __('E-mail') }}: <a href="mailto:{{ $legal['email'] }}">{{ $legal['email'] }}</a></p>
                @endif
                <h2 id="demo-hinweis">{{ __('Note: demo project') }}</h2>
                <p>{{ __('This is a demo shop for a portfolio project. There are no real products and no real orders.') }}</p>
            @else
                {!! $page->html !!}
            @endif
        </article>
    </div>
</x-layouts.shop>
