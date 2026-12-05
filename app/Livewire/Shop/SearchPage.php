<?php

namespace App\Livewire\Shop;

use App\Livewire\Shop\Concerns\FiltersProducts;
use App\Livewire\Shop\Concerns\KeepsLocale;
use App\Shop\Catalog\CatalogQuery;
use App\Shop\Support\LocalizedUrl;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class SearchPage extends Component
{
    use FiltersProducts;
    use KeepsLocale;

    public const MAX_LENGTH = 100;

    #[Url(as: 'q', except: '')]
    public string $q = '';

    public function render(CatalogQuery $catalog): View
    {
        $term = mb_substr(trim($this->q), 0, self::MAX_LENGTH);

        return view('livewire.shop.search-page', [
            ...$this->listing($catalog, ['q' => $term]),
            'term' => $term,
        ])->layout('components.layouts.shop', [
            'title' => $term !== '' ? __('Search: :term', ['term' => $term]) : __('Search'),
            'alternates' => LocalizedUrl::alternates('search'),
            'noindex' => true,
        ]);
    }
}
