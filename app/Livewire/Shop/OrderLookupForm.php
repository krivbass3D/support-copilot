<?php

namespace App\Livewire\Shop;

use App\Livewire\Shop\Concerns\KeepsLocale;
use App\Shop\Orders\OrderDetails;
use App\Shop\Orders\OrderLookup;
use App\Shop\Support\LocalizedUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Lunar\Models\Order;

/**
 * Guest order status: order number + e-mail address.
 */
class OrderLookupForm extends Component
{
    use KeepsLocale;

    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 600;

    public string $reference = '';

    public string $email = '';

    /** Set only by a successful lookup; locked against client changes. */
    #[Locked]
    public ?int $orderId = null;

    public function lookup(OrderLookup $lookup): void
    {
        $this->orderId = null;

        $this->validate([
            'reference' => ['required', 'string', 'max:20'],
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $key = 'order-lookup:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'reference' => __('Too many attempts. Please try again in :minutes minutes.', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]),
            ]);
        }

        $order = $lookup->find($this->reference, $this->email);

        if ($order === null) {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            // Same message for a wrong number and a wrong e-mail address.
            throw ValidationException::withMessages([
                'reference' => __('We could not find an order with these details. Please check the order number and the e-mail address from your order confirmation.'),
            ]);
        }

        $this->orderId = (int) $order->getKey();
    }

    public function resetLookup(): void
    {
        $this->reset('reference', 'email', 'orderId');
    }

    public function render(): View
    {
        $order = $this->orderId ? Order::query()->find($this->orderId) : null;

        return view('livewire.shop.order-lookup-form', [
            'details' => $order instanceof Order ? new OrderDetails($order) : null,
        ])->layout('components.layouts.shop', [
            'title' => __('Order status'),
            'alternates' => LocalizedUrl::alternates('order-status'),
            'noindex' => true,
        ]);
    }
}
