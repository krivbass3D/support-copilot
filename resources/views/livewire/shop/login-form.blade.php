@php($field = 'w-full rounded-lg border border-stone-300 bg-white px-3 py-2 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20')
<div class="mx-auto grid max-w-4xl gap-8 md:grid-cols-2">
    <section class="rounded-xl border border-stone-200 bg-white p-6">
        <h1 class="mb-4 text-2xl font-bold tracking-tight">{{ __('Log in') }}</h1>
        <form wire:submit="login" class="space-y-4" novalidate>
            <div>
                <label for="login-email" class="mb-1 block text-sm font-medium">{{ __('E-mail') }}</label>
                <input id="login-email" type="email" wire:model="email" autocomplete="username" required class="{{ $field }}"
                       @error('email') aria-invalid="true" aria-describedby="login-email-error" @enderror>
                @error('email')<p id="login-email-error" class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="login-password" class="mb-1 block text-sm font-medium">{{ __('Password') }}</label>
                <input id="login-password" type="password" wire:model="password" autocomplete="current-password" required class="{{ $field }}"
                       @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror>
                @error('password')<p id="login-password-error" class="mt-1 text-sm text-rose-700">{{ $message }}</p>@enderror
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="remember" class="accent-teal-700"> {{ __('Stay logged in') }}</label>
            <button type="submit" class="w-full rounded-lg bg-teal-700 px-4 py-2 font-semibold text-white hover:bg-teal-800" wire:loading.attr="disabled">{{ __('Log in') }}</button>
        </form>
        <p class="mt-4 text-sm text-stone-600">{{ __('Registration and password reset are not available in the demo shop.') }}</p>
    </section>

    <section class="rounded-xl bg-amber-50 p-6 text-sm">
        <h2 class="mb-2 text-lg font-semibold">{{ __('Demo accounts') }}</h2>
        <p class="mb-4 text-stone-700">{{ __('Log in as a demo customer to see orders in different statuses. Password for all demo accounts:') }} <code class="rounded bg-white px-1.5 py-0.5 font-mono">{{ $demoPassword }}</code></p>
        <ul class="space-y-3">
            @foreach ($demoAccounts as $account)
                <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white p-3">
                    <div>
                        <p class="font-medium">{{ $account['name'] }} ({{ $account['country'] }})</p>
                        <p class="font-mono text-stone-600">{{ $account['email'] }}</p>
                    </div>
                    <button type="button" class="rounded border border-stone-300 px-2 py-1 text-xs hover:bg-stone-100"
                            wire:click="$set('email', @js($account['email']))">{{ __('Use') }}</button>
                </li>
            @endforeach
        </ul>
    </section>
</div>
