@props(['product'])
@php($url = $product->url())
<article class="group flex w-full flex-col overflow-hidden rounded-xl border border-stone-200 bg-white transition hover:shadow-md">
    <a href="{{ $url }}" class="block aspect-square overflow-hidden bg-stone-100">
        <img src="{{ $product->imageUrl() }}" alt="" loading="lazy" width="400" height="400" class="size-full object-cover transition group-hover:scale-[1.02]">
    </a>
    <div class="flex flex-1 flex-col gap-1 p-4">
        @if ($product->brandName())
            <p class="text-xs uppercase tracking-wide text-stone-500">{{ $product->brandName() }}</p>
        @endif
        <h3 class="font-semibold leading-snug"><a href="{{ $url }}" class="hover:text-teal-700">{{ $product->name() }}</a></h3>
        <p class="line-clamp-2 text-sm text-stone-600">{{ $product->shortDescription() }}</p>
        <div class="mt-auto flex items-end justify-between gap-2 pt-3">
            <x-shop.price :price="$product->price()" :compare="$product->comparePrice()" :from="$product->hasPriceRange()" />
            <x-shop.availability :availability="$product->availability()" compact />
        </div>
    </div>
</article>
