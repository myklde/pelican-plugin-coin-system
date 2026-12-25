<?php

namespace CoinSystem\Filament\Concerns;

/**
 * Coin-System pages are English-only. Setting the locale for the request keeps
 * even Filament/Livewire scaffolding on those pages English without changing the
 * panel's global or user language settings.
 */
trait EnglishOnly
{
    public function booted(): void
    {
        app()->setLocale('en');
    }
}
