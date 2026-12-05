<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Shop\Help\HelpRepository;
use App\Shop\Support\LocalizedUrl;
use Illuminate\Contracts\View\View;

class HelpController extends Controller
{
    public function __construct(private readonly HelpRepository $help) {}

    public function index(): View
    {
        return view('shop.help.index', [
            'pages' => $this->help->pages(app()->getLocale()),
            'alternates' => LocalizedUrl::alternates('help.index'),
        ]);
    }

    public function show(string $slug): View
    {
        $page = $this->help->findBySlug($slug, app()->getLocale());

        abort_if($page === null, 404);

        $alternates = [];
        foreach (LocalizedUrl::locales() as $locale) {
            $alternates[$locale] = url($this->help->page($page->key, $locale)->path);
        }

        return view('shop.help.show', [
            'page' => $page,
            'pages' => $this->help->pages(app()->getLocale()),
            'alternates' => $alternates,
            'legal' => $page->key === 'impressum' ? $this->legalOverride() : null,
        ]);
    }

    /**
     * Real provider details from .env (SHOP_LEGAL_*), if set.
     *
     * @return array{name: string, address: string, email: string|null}|null
     */
    private function legalOverride(): ?array
    {
        $name = config('shop.legal.name');
        $address = config('shop.legal.address');

        if (! is_string($name) || $name === '' || ! is_string($address) || $address === '') {
            return null;
        }

        $email = config('shop.legal.email');

        return [
            'name' => $name,
            // One line in .env: parts separated by "|" or ",".
            'address' => $address,
            'email' => is_string($email) && $email !== '' ? $email : null,
        ];
    }
}
