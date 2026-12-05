<?php

namespace App\Livewire\Shop\Concerns;

use App\Shop\Catalog\CatalogQuery;
use App\Shop\Catalog\ProductView;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Catalog filters kept in the query string (?brand=...&sort=...).
 */
trait FiltersProducts
{
    use WithPagination;

    #[Url(as: 'brand', except: '')]
    public string $brand = '';

    #[Url(as: 'genre', except: '')]
    public string $genre = '';

    #[Url(as: 'price', except: '')]
    public string $price = '';

    #[Url(as: 'stock', except: false)]
    public bool $inStock = false;

    #[Url(as: 'sort', except: 'position')]
    public string $sort = 'position';

    public function updating(string $property): void
    {
        if (in_array($property, ['brand', 'genre', 'price', 'inStock', 'sort', 'q'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset('brand', 'genre', 'price', 'inStock', 'sort');
        $this->resetPage();
    }

    /**
     * @param  array{category?: int|null, q?: string|null}  $scope
     * @return array{products: LengthAwarePaginator<int, ProductView>, brands: mixed, genres: array<string, string>, priceRanges: list<string>, sorts: list<string>, hasFilters: bool}
     */
    protected function listing(CatalogQuery $catalog, array $scope): array
    {
        $paginator = $catalog->products([
            ...$scope,
            'brand' => ctype_digit($this->brand) ? (int) $this->brand : null,
            'genre' => $this->genre !== '' ? $this->genre : null,
            'price' => $this->price !== '' ? $this->price : null,
            'in_stock' => $this->inStock,
            'sort' => $this->sort,
        ])->paginate(CatalogQuery::PER_PAGE);

        /** @var LengthAwarePaginator<int, ProductView> $products */
        $products = $paginator->through(fn ($product) => new ProductView($product));

        return [
            'products' => $products,
            'brands' => $catalog->brands(),
            'genres' => $catalog->genres(app()->getLocale()),
            'priceRanges' => array_keys(CatalogQuery::PRICE_RANGES),
            'sorts' => CatalogQuery::SORTS,
            'hasFilters' => $this->brand !== '' || $this->genre !== '' || $this->price !== '' || $this->inStock || $this->sort !== 'position',
        ];
    }
}
