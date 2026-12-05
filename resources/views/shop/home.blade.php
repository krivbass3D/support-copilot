@use('App\Shop\Support\LocalizedUrl')
<x-layouts.shop :alternates="$alternates" :description="__('Board games, card games and puzzle books for families, strategists and kids – a fictional demo shop.')">
    <section class="mb-12 rounded-2xl bg-teal-800 px-6 py-12 text-white sm:px-10">
        <h1 class="max-w-2xl text-3xl font-bold tracking-tight sm:text-4xl">{{ __('Games for every table') }}</h1>
        <p class="mt-3 max-w-2xl text-teal-50">{{ __('Family games, strategy games, card games and puzzle books. Free shipping in Germany from €50.') }}</p>
        <div class="mt-6 flex flex-wrap gap-3 text-sm font-semibold">
            <a href="{{ LocalizedUrl::route('help.show', ['slug' => config('shop.help.pages.spieleberatung.'.app()->getLocale())]) }}" class="rounded-lg bg-white px-4 py-2 text-teal-900 hover:bg-teal-50">{{ __('Find the right game') }}</a>
            <a href="{{ LocalizedUrl::route('order-status') }}" class="rounded-lg border border-white/50 px-4 py-2 hover:bg-white/10">{{ __('Check order status') }}</a>
        </div>
    </section>

    <section class="mb-12" aria-labelledby="categories-heading">
        <h2 id="categories-heading" class="mb-4 text-xl font-semibold">{{ __('Categories') }}</h2>
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            @foreach ($categories as $category)
                @php($slug = LocalizedUrl::slug($category, app()->getLocale()))
                @continue(! $slug)
                <li>
                    <a href="{{ LocalizedUrl::route('category', ['slug' => $slug]) }}"
                       class="flex h-full flex-col rounded-xl p-5 text-white transition hover:brightness-110"
                       style="background-color: {{ app(\App\Shop\Catalog\CatalogQuery::class)->categoryColor((string) LocalizedUrl::slug($category, 'de')) }}">
                        <span class="text-lg font-semibold">{{ $category->translateAttribute('name') }}</span>
                        <span class="mt-2 line-clamp-3 text-sm text-white/85">{{ $category->translateAttribute('description') }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>

    @if ($onSale)
        <section class="mb-12" aria-labelledby="sale-heading">
            <h2 id="sale-heading" class="mb-4 text-xl font-semibold">{{ __('Special offers') }}</h2>
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($onSale as $product)
                    <x-shop.product-card :product="$product" />
                @endforeach
            </div>
        </section>
    @endif

    @if ($preorders)
        <section aria-labelledby="preorder-heading">
            <h2 id="preorder-heading" class="mb-4 text-xl font-semibold">{{ __('Coming soon – pre-order now') }}</h2>
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($preorders as $product)
                    <x-shop.product-card :product="$product" />
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.shop>
