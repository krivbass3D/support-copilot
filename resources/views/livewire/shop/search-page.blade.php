<div>
    <header class="mb-8">
        <h1 class="text-3xl font-bold tracking-tight">
            @if ($term !== '')
                {{ __('Search results for “:term”', ['term' => $term]) }}
            @else
                {{ __('Search') }}
            @endif
        </h1>
        <form wire:submit.prevent class="mt-4 max-w-xl" role="search">
            <label for="search-q" class="sr-only">{{ __('Search') }}</label>
            <input id="search-q" type="search" wire:model.live.debounce.400ms="q" maxlength="100"
                   placeholder="{{ __('Search games, brands, item numbers…') }}"
                   class="w-full rounded-lg border border-stone-300 bg-white px-3 py-2 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20">
        </form>
    </header>

    <div class="grid gap-8 lg:grid-cols-[14rem_1fr]">
        <aside>
            <x-shop.filters :brands="$brands" :genres="$genres" :price-ranges="$priceRanges" :sorts="$sorts" :has-filters="$hasFilters" />
        </aside>
        <x-shop.product-grid :products="$products" />
    </div>
</div>
