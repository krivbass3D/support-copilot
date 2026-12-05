@use('App\Shop\Support\LocalizedUrl')
<div>
    <x-shop.breadcrumbs :items="[[config('shop.name'), LocalizedUrl::route('home')], [$name, null]]" />

    <header class="mb-8 border-l-4 pl-4" style="border-color: {{ $color }}">
        <h1 class="text-3xl font-bold tracking-tight">{{ $name }}</h1>
        <p class="mt-2 max-w-3xl text-stone-600">{{ $description }}</p>
    </header>

    <div class="grid gap-8 lg:grid-cols-[14rem_1fr]">
        <aside>
            <x-shop.filters :brands="$brands" :genres="$genres" :price-ranges="$priceRanges" :sorts="$sorts" :has-filters="$hasFilters" />
        </aside>
        <x-shop.product-grid :products="$products" />
    </div>
</div>
