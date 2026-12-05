@php($field = 'w-full rounded-lg border border-stone-300 bg-white px-3 py-2 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20')
<div class="mx-auto max-w-3xl">
    <h1 class="mb-2 text-3xl font-bold tracking-tight">{{ __('Order status') }}</h1>

    @if ($details)
        <div class="rounded-xl border border-stone-200 bg-stone-50 p-6">
            <x-shop.order-details :details="$details" :show-address="false" />
            <button type="button" wire:click="resetLookup" class="mt-6 text-sm text-teal-800 underline">{{ __('Check another order') }}</button>
        </div>
    @else
        <p class="mb-6 text-stone-600">{{ __('Enter the order number and the e-mail address from your order confirmation.') }}</p>
        <form wire:submit="lookup" class="space-y-4 rounded-xl border border-stone-200 bg-white p-6" novalidate>
            <div>
                <label for="lookup-reference" class="mb-1 block text-sm font-medium">{{ __('Order number') }}</label>
                <input id="lookup-reference" type="text" wire:model="reference" placeholder="WH-XXXXXX" autocomplete="off" required class="{{ $field }} font-mono uppercase"
                       @error('reference') aria-invalid="true" aria-describedby="lookup-reference-error" @enderror>
                @error('reference')<p id="lookup-reference-error" class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="lookup-email" class="mb-1 block text-sm font-medium">{{ __('E-mail') }}</label>
                <input id="lookup-email" type="email" wire:model="email" autocomplete="email" required class="{{ $field }}"
                       @error('email') aria-invalid="true" aria-describedby="lookup-email-error" @enderror>
                @error('email')<p id="lookup-email-error" class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="rounded-lg bg-teal-700 px-4 py-2 font-semibold text-white hover:bg-teal-800" wire:loading.attr="disabled">{{ __('Check status') }}</button>
        </form>
        <p class="mt-4 text-sm text-stone-600">
            {{ __('Have an account?') }} <a href="{{ \App\Shop\Support\LocalizedUrl::route('login') }}" class="text-teal-800 underline">{{ __('Log in to see all your orders.') }}</a>
        </p>
    @endif
</div>
