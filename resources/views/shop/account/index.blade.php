@use('App\Shop\Support\LocalizedUrl')
@use('App\Shop\Orders\OrderDetails')
<x-layouts.shop :title="__('My account')" :alternates="$alternates" noindex>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">{{ __('My account') }}</h1>
            <p class="mt-1 text-stone-600">{{ __('Logged in as :email', ['email' => auth()->user()?->email]) }}</p>
        </div>
        <form method="post" action="{{ LocalizedUrl::route('logout') }}">
            @csrf
            <button type="submit" class="rounded-lg border border-stone-300 px-4 py-2 text-sm hover:bg-stone-100">{{ __('Log out') }}</button>
        </form>
    </div>

    <h2 class="mb-3 text-xl font-semibold">{{ __('My orders') }}</h2>
    @if ($orders->isEmpty())
        <p class="text-stone-600">{{ __('You have not placed any orders yet.') }}</p>
    @else
        <div class="overflow-x-auto rounded-lg border border-stone-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-stone-200 bg-stone-50 text-stone-500">
                    <tr>
                        <th scope="col" class="px-4 py-2 font-medium">{{ __('Order number') }}</th>
                        <th scope="col" class="px-4 py-2 font-medium">{{ __('Order date') }}</th>
                        <th scope="col" class="px-4 py-2 font-medium">{{ __('Status') }}</th>
                        <th scope="col" class="px-4 py-2 text-right font-medium">{{ __('Total') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-200">
                    @foreach ($orders as $order)
                        @php($details = new OrderDetails($order))
                        <tr>
                            <td class="px-4 py-3"><a href="{{ LocalizedUrl::route('account.order', ['reference' => $order->reference]) }}" class="font-mono font-medium text-teal-800 hover:underline">{{ $order->reference }}</a></td>
                            <td class="px-4 py-3">{{ $details->placedAt()?->locale(app()->getLocale())->isoFormat('L') }}</td>
                            <td class="px-4 py-3"><x-shop.status-badge :details="$details" /></td>
                            <td class="px-4 py-3 text-right">{{ $details->total() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</x-layouts.shop>
