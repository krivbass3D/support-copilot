@props(['products'])
<div wire:loading.class="opacity-60" class="transition">
    <p class="mb-4 text-sm text-stone-500" aria-live="polite">{{ trans_choice(':count product|:count products', $products->total(), ['count' => $products->total()]) }}</p>
    @if ($products->isEmpty())
        <p class="rounded-lg border border-dashed border-stone-300 p-8 text-center text-stone-600">{{ __('No products match your selection.') }}</p>
    @else
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($products as $product)
                <div wire:key="product-{{ $product->id() }}" class="flex"><x-shop.product-card :product="$product" /></div>
            @endforeach
        </div>
        <div class="mt-8">{{ $products->links() }}</div>
    @endif
</div>
