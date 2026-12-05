<?php

namespace App\Livewire\Shop;

use App\Livewire\Shop\Concerns\KeepsLocale;
use App\Shop\Support\LocalizedUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Customer login (no registration or password reset in the demo).
 */
class LoginForm extends Component
{
    use KeepsLocale;

    public const MAX_ATTEMPTS = 5;

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $key = 'login:'.Str::lower($this->email).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('Too many login attempts. Please try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        if (! Auth::guard('web')->attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($key);
            $this->reset('password');

            throw ValidationException::withMessages(['email' => __('These credentials do not match our records.')]);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        $this->redirectIntended(LocalizedUrl::route('account'));
    }

    public function render(): View
    {
        return view('livewire.shop.login-form', [
            'demoAccounts' => $this->demoAccounts(),
            'demoPassword' => (string) config('demo.customer_password'),
        ])->layout('components.layouts.shop', [
            'title' => __('Log in'),
            'alternates' => LocalizedUrl::alternates('login'),
            'noindex' => true,
        ]);
    }

    /**
     * Public demo logins from the scenario fixture.
     *
     * @return list<array{name: string, email: string, country: string}>
     */
    private function demoAccounts(): array
    {
        $path = config('demo.scenarios');
        if (! is_string($path) || ! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        return array_map(fn (array $customer) => [
            'name' => $customer['first_name'].' '.$customer['last_name'],
            'email' => $customer['email'],
            'country' => $customer['address']['country'],
        ], is_array($data) ? ($data['demo_customers'] ?? []) : []);
    }
}
