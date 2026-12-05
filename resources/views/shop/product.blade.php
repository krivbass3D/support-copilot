@use('App\Shop\Support\LocalizedUrl')
@use('App\Shop\Support\Money')
@php
    $locale = app()->getLocale();
    $versand = config('shop.help.pages.versand.'.$locale);
    $rueckgabe = config('shop.help.pages.rueckgabe.'.$locale);
    $helpUrl = fn (string $slug, string $anchor) => LocalizedUrl::route('help.show', ['slug' => $slug]).'#'.$anchor;
    $facts = array_filter([
        __('Players') => $product->attribute('players_min') ? $product->attribute('players_min').'–'.$product->attribute('players_max') : null,
        __('Age') => $product->attribute('age_min') ? __(':age+ years', ['age' => $product->attribute('age_min')]) : null,
        __('Play time') => $product->attribute('play_time_min') ? __(':minutes min', ['minutes' => $product->attribute('play_time_min')]) : null,
        __('Complexity') => $product->attribute('complexity') ? $product->attribute('complexity').' / 5' : null,
        __('Pages') => $product->attribute('pages'),
        __('Genres') => $product->attribute('genres'),
        __('Designer') => $product->attribute('designer'),
        __('Brand') => $product->brandName(),
    ]);
    $hintAnchors = collect($variants)->map(fn ($variant) => $variant['availability']->helpAnchor())->filter()->unique();
@endphp
<x-layouts.shop :title="$product->name()" :description="$product->shortDescription()" :alternates="$alternates" :json-ld="$jsonLd">
    <x-shop.breadcrumbs :items="array_values(array_filter([
        [config('shop.name'), LocalizedUrl::route('home')],
        $category ? [$category->translateAttribute('name'), $categoryUrl] : null,
        [$product->name(), null],
    ]))" />

    <div class="grid gap-10 lg:grid-cols-2">
        <div class="overflow-hidden rounded-2xl border border-stone-200 bg-white">
            <img src="{{ $product->imageUrl() }}" alt="{{ $product->name() }}" width="800" height="800" class="w-full">
        </div>

        <div>
            @if ($product->brandName())
                <p class="text-sm uppercase tracking-wide text-stone-500">{{ $product->brandName() }}</p>
            @endif
            <h1 class="mt-1 text-3xl font-bold tracking-tight">{{ $product->name() }}</h1>
            <p class="mt-3 text-lg text-stone-600">{{ $product->shortDescription() }}</p>

            <div class="mt-6">
                <x-shop.price :price="$product->price()" :compare="$product->comparePrice()" :from="$product->hasPriceRange()" large />
                <p class="mt-1 text-xs text-stone-500">
                    {{ __('incl. VAT, plus') }}
                    <a href="{{ $helpUrl($versand, 'versandkosten') }}" class="underline hover:text-teal-700">{{ __('shipping') }}</a>
                </p>
            </div>

            <section class="mt-6" aria-labelledby="variants-heading">
                <h2 id="variants-heading" class="mb-2 font-semibold">{{ count($variants) > 1 ? __('Editions') : __('Edition') }}</h2>
                <ul class="divide-y divide-stone-200 rounded-lg border border-stone-200 bg-white">
                    @foreach ($variants as $variant)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                            <div>
                                <p class="font-medium">{{ $variant['label'] ?: $product->name() }}</p>
                                <p class="text-xs text-stone-500">{{ __('Item no.') }} {{ $variant['sku'] }} · EAN {{ $variant['ean'] }}</p>
                                <x-shop.availability :availability="$variant['availability']" class="mt-1" />
                            </div>
                            <div class="text-right">
                                @if ($variant['compare_price'])
                                    <s class="text-sm text-stone-500">{{ Money::format($variant['compare_price']) }}</s>
                                @endif
                                <p @class(['font-semibold', 'text-rose-700' => $variant['compare_price']])>{{ Money::format($variant['price']) }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 text-xs text-stone-500">{{ __('This is a demo shop: products cannot be ordered.') }}</p>
            </section>

            {{-- Questions? Links to the matching help sections. --}}
            <aside class="mt-6 rounded-lg bg-teal-50 p-4 text-sm" aria-labelledby="questions-heading">
                <h2 id="questions-heading" class="font-semibold text-teal-900">{{ __('Questions?') }}</h2>
                <ul class="mt-2 space-y-1 text-teal-900">
                    <li><a href="{{ $helpUrl($versand, 'lieferzeiten') }}" class="underline hover:text-teal-700">{{ __('Delivery times') }}</a> · <a href="{{ $helpUrl($versand, 'versandkosten') }}" class="underline hover:text-teal-700">{{ __('Shipping costs') }}</a></li>
                    <li><a href="{{ $helpUrl($rueckgabe, 'rueckgabe-30-tage') }}" class="underline hover:text-teal-700">{{ __('30-day returns') }}</a></li>
                    @if ($hintAnchors->contains('vorbestellungen'))
                        <li><a href="{{ $helpUrl($versand, 'vorbestellungen') }}" class="underline hover:text-teal-700">{{ __('How do pre-orders work?') }}</a></li>
                    @endif
                    @if ($hintAnchors->contains('nachlieferbar'))
                        <li><a href="{{ $helpUrl($versand, 'nachlieferbar') }}" class="underline hover:text-teal-700">{{ __('What does back-ordered mean?') }}</a></li>
                    @endif
                </ul>
            </aside>
        </div>
    </div>

    <div class="mt-12 grid gap-10 lg:grid-cols-3">
        <section class="lg:col-span-2" aria-labelledby="description-heading">
            <h2 id="description-heading" class="mb-3 text-xl font-semibold">{{ __('Description') }}</h2>
            <div class="space-y-3 text-stone-700">{!! $product->descriptionHtml() !!}</div>
        </section>
        <section aria-labelledby="facts-heading">
            <h2 id="facts-heading" class="mb-3 text-xl font-semibold">{{ __('Details') }}</h2>
            <dl class="divide-y divide-stone-200 rounded-lg border border-stone-200 bg-white text-sm">
                @foreach ($facts as $label => $value)
                    <div class="flex justify-between gap-4 px-4 py-2">
                        <dt class="text-stone-500">{{ $label }}</dt>
                        <dd class="text-right font-medium">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </div>

    @if ($related)
        <section class="mt-12" aria-labelledby="related-heading">
            <h2 id="related-heading" class="mb-4 text-xl font-semibold">{{ __('More from this category') }}</h2>
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($related as $relatedProduct)
                    <x-shop.product-card :product="$relatedProduct" />
                @endforeach
            </div>
        </section>
    @endif
</x-layouts.shop>
