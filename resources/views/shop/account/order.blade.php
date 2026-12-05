@use('App\Shop\Support\LocalizedUrl')
<x-layouts.shop :title="__('Order :reference', ['reference' => $details->reference()])" :alternates="$alternates" noindex>
    <x-shop.breadcrumbs :items="[
        [__('My account'), LocalizedUrl::route('account')],
        [$details->reference(), null],
    ]" />

    <x-shop.order-details :details="$details" />
</x-layouts.shop>
