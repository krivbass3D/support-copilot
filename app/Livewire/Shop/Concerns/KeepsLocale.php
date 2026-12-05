<?php

namespace App\Livewire\Shop\Concerns;

use App\Shop\Support\LocalizedUrl;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;

/**
 * Livewire update requests (/livewire/update) do not pass the locale
 * route group, so the component remembers the locale of the page.
 */
trait KeepsLocale
{
    #[Locked]
    public string $locale = '';

    public function mountKeepsLocale(): void
    {
        $this->locale = app()->getLocale();
    }

    public function hydrateKeepsLocale(): void
    {
        if (LocalizedUrl::isSupported($this->locale)) {
            app()->setLocale($this->locale);
            Carbon::setLocale($this->locale);
        }
    }
}
