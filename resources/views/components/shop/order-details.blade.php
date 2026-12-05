@props(['details', 'showAddress' => true])
@use('App\Shop\Support\LocalizedUrl')
@php($helpVersand = config('shop.help.pages.versand.'.app()->getLocale()))
<div class="space-y-6">
    <div class="flex flex-wrap items-center gap-3">
        <h2 class="text-xl font-semibold">{{ __('Order :reference', ['reference' => $details->reference()]) }}</h2>
        <x-shop.status-badge :details="$details" />
    </div>

    <dl class="grid gap-4 text-sm sm:grid-cols-3">
        <div>
            <dt class="text-stone-500">{{ __('Order date') }}</dt>
            <dd class="font-medium">{{ $details->placedAt()?->locale(app()->getLocale())->isoFormat('LL') }}</dd>
        </div>
        <div>
            <dt class="text-stone-500">{{ __('Payment method') }}</dt>
            <dd class="font-medium">{{ $details->paymentMethod() }}</dd>
        </div>
        <div>
            <dt class="text-stone-500">{{ __('Total') }}</dt>
            <dd class="font-medium">{{ $details->total() }}</dd>
        </div>
    </dl>

    <section>
        <h3 class="mb-2 font-semibold">{{ __('Items') }}</h3>
        <ul class="divide-y divide-stone-200 rounded-lg border border-stone-200 bg-white">
            @foreach ($details->items() as $item)
                <li class="flex justify-between gap-4 px-4 py-3 text-sm">
                    <div>
                        <p class="font-medium">{{ $item['quantity'] }} × {{ $item['name'] }}</p>
                        <p class="text-stone-500">{{ $item['option'] }} · {{ __('Item no.') }} {{ $item['sku'] }}</p>
                    </div>
                    <p class="shrink-0 font-medium">{{ $item['total'] }}</p>
                </li>
            @endforeach
            <li class="flex justify-between px-4 py-2 text-sm text-stone-600"><span>{{ __('Shipping (DHL)') }}</span><span>{{ $details->shipping() }}</span></li>
            <li class="flex justify-between px-4 py-2 text-sm text-stone-600"><span>{{ __('Included VAT') }}</span><span>{{ $details->tax() }}</span></li>
            <li class="flex justify-between px-4 py-3 font-semibold"><span>{{ __('Total') }}</span><span>{{ $details->total() }}</span></li>
        </ul>
    </section>

    <section>
        <h3 class="mb-2 font-semibold">{{ __('Shipments') }}</h3>
        @forelse ($details->shipments() as $shipment)
            <div class="mb-3 rounded-lg border border-stone-200 bg-white p-4 text-sm">
                <div class="flex flex-wrap justify-between gap-2">
                    <p><span class="text-stone-500">{{ $shipment['carrier'] }} {{ __('tracking number') }}:</span> <span class="font-mono font-medium">{{ $shipment['tracking_number'] }}</span></p>
                    <p class="font-medium">{{ $shipment['status'] }}</p>
                </div>
                <p class="mt-1 text-stone-500">
                    @if ($shipment['shipped_at']){{ __('Shipped on :date', ['date' => $shipment['shipped_at']->locale(app()->getLocale())->isoFormat('LL')]) }}@endif
                    @if ($shipment['delivered_at']) · {{ __('Delivered on :date', ['date' => $shipment['delivered_at']->locale(app()->getLocale())->isoFormat('LL')]) }}@endif
                </p>
                @if ($shipment['items'])
                    <p class="mt-1 text-stone-600">{{ implode(', ', $shipment['items']) }}</p>
                @endif
            </div>
        @empty
            <p class="text-sm text-stone-600">{{ __('No parcel has been shipped yet.') }}</p>
        @endforelse
        <p class="text-xs text-stone-500">
            <a href="{{ LocalizedUrl::route('help.show', ['slug' => $helpVersand]) }}#sendungsverfolgung" class="underline hover:text-teal-700">{{ __('About shipment tracking') }}</a>
            · <a href="{{ LocalizedUrl::route('help.show', ['slug' => config('shop.help.pages.faq.'.app()->getLocale())]) }}#status-bedeutung" class="underline hover:text-teal-700">{{ __('What do the order statuses mean?') }}</a>
        </p>
    </section>

    @if ($showAddress && $details->shippingAddress())
        <section>
            <h3 class="mb-2 font-semibold">{{ __('Shipping address') }}</h3>
            <address class="text-sm not-italic text-stone-700">
                @foreach ($details->shippingAddress() as $line){{ $line }}<br>@endforeach
            </address>
        </section>
    @endif
</div>
