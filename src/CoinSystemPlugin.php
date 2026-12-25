<?php

namespace CoinSystem;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\View\PanelsRenderHook;

class CoinSystemPlugin implements Plugin
{
    public function getId(): string
    {
        return 'coin-system';
    }

    public function register(Panel $panel): void
    {
        try {
            $id = str($panel->getId())->title();
            $base = plugin_path($this->getId(), 'src/Filament/' . $id);

            foreach (['Pages', 'Resources', 'Widgets'] as $type) {
                $path = $base . '/' . $type;

                if (! is_dir($path)) {
                    continue;
                }

                $namespace = 'CoinSystem\\Filament\\' . $id . '\\' . $type;

                match ($type) {
                    'Pages' => $panel->discoverPages($path, $namespace),
                    'Resources' => $panel->discoverResources($path, $namespace),
                    'Widgets' => $panel->discoverWidgets($path, $namespace),
                };
            }

            if ($panel->getId() === 'app') {
                // Official billing-plugin pattern: the app panel is server-list-only by default.
                $panel->navigation(true);
                $panel->clearCachedComponents();
            }

            // Do not add PAGE_START/PAGE_END/CONTENT_START render hooks. Hooks rendered
            // inside the page Livewire component cause a DOM morph that detaches the
            // native xterm terminal on the Pelican console page. Server-level output
            // belongs in a widget or in body-level hooks only.

            if (defined(PanelsRenderHook::class . '::BODY_END')) {
                $panel->renderHook(PanelsRenderHook::BODY_END, fn () => view('coin-system::partials.countdown-script'));
            }

            if (defined(PanelsRenderHook::class . '::TOPBAR_END')) {
                $panel->renderHook(PanelsRenderHook::TOPBAR_END, fn () => view('coin-system::topbar-balance'));
            } elseif (defined(PanelsRenderHook::class . '::USER_MENU_BEFORE')) {
                $panel->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('coin-system::topbar-balance'));
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function boot(Panel $panel): void
    {
        // Intentionally empty. All boot wiring is guarded in the service provider.
    }
}
