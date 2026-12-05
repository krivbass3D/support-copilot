<?php

namespace App\Livewire\Shop;

use App\Livewire\Shop\Concerns\FiltersProducts;
use App\Livewire\Shop\Concerns\KeepsLocale;
use App\Shop\Catalog\CatalogQuery;
use App\Shop\Support\LocalizedUrl;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Lunar\Models\Collection;

class CategoryPage extends Component
{
    use FiltersProducts;
    use KeepsLocale;

    #[Locked]
    public int $categoryId = 0;

    public function mount(CatalogQuery $catalog, string $slug): void
    {
        $category = $catalog->categoryBySlug($slug, app()->getLocale());

        abort_if($category === null, 404);

        $this->categoryId = (int) $category->getKey();
    }

    public function render(CatalogQuery $catalog): View
    {
        /** @var Collection $category */
        $category = Collection::query()->with('urls')->findOrFail($this->categoryId);
        $handle = (string) LocalizedUrl::slug($category, 'de');
        $name = (string) $category->translateAttribute('name');
        $description = (string) $category->translateAttribute('description');

        $alternates = [];
        foreach (LocalizedUrl::locales() as $locale) {
            $alternates[$locale] = LocalizedUrl::route('category', ['slug' => (string) LocalizedUrl::slug($category, $locale)], $locale);
        }

        return view('livewire.shop.category-page', [
            ...$this->listing($catalog, ['category' => $this->categoryId]),
            'name' => $name,
            'description' => $description,
            'color' => $catalog->categoryColor($handle),
        ])->layout('components.layouts.shop', [
            'title' => $name,
            'description' => $description,
            'alternates' => $alternates,
            'noindex' => $this->hasQueryFilters(),
        ]);
    }

    private function hasQueryFilters(): bool
    {
        return $this->brand !== '' || $this->genre !== '' || $this->price !== '' || $this->inStock || $this->sort !== 'position' || $this->getPage() > 1;
    }
}
