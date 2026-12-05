<x-layouts.shop :title="__('Help & service')" :alternates="$alternates" :description="__('Shipping, returns, payment, warranty, game advice and frequently asked questions.')">
    <h1 class="mb-6 text-3xl font-bold tracking-tight">{{ __('Help & service') }}</h1>
    <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($pages as $page)
            <li>
                <a href="{{ url($page->path) }}" class="block h-full rounded-xl border border-stone-200 bg-white p-5 hover:border-teal-600">
                    <span class="font-semibold">{{ $page->title }}</span>
                    <span class="mt-2 block text-sm text-stone-600">
                        {{ collect($page->sections)->pluck('group')->filter()->unique()->whenEmpty(fn ($c) => collect($page->sections)->pluck('heading'))->take(4)->implode(' · ') }}
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
</x-layouts.shop>
