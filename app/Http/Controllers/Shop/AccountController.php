<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Shop\Orders\OrderDetails;
use App\Shop\Support\LocalizedUrl;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Lunar\Models\Order;

class AccountController extends Controller
{
    public function index(Request $request): View
    {
        $orders = Order::query()
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->orderByDesc('placed_at')
            ->paginate(10);

        return view('shop.account.index', [
            'orders' => $orders,
            'alternates' => LocalizedUrl::alternates('account'),
        ]);
    }

    public function order(Request $request, string $reference): View
    {
        // Only own orders; anything else looks like a missing page.
        $order = Order::query()
            ->where('reference', $reference)
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->first();

        abort_if($order === null, 404);

        return view('shop.account.order', [
            'details' => new OrderDetails($order),
            'alternates' => LocalizedUrl::alternates('account.order', ['reference' => $reference]),
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to(LocalizedUrl::route('home'));
    }
}
