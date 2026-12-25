<?php

namespace CoinSystem\Support;

/**
 * Reads the panel-owned plugin meta status directly from plugin.json.
 *
 * The panel's Sushi-backed Plugin model can cache status in a long-running
 * queue worker. Jobs must therefore check the file, otherwise work queued
 * before a disable could keep collecting samples or sending Discord messages.
 */
final class PluginLifecycle
{
    public static function shouldRun(): bool
    {
        $manifest = plugin_path('coin-system', 'plugin.json');

        if (! is_file($manifest)) {
            return false;
        }

        try {
            $data = json_decode((string) file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return false;
        }

        if (($data['id'] ?? null) !== 'coin-system') {
            return false;
        }

        return in_array($data['meta']['status'] ?? null, ['enabled', 'errored'], true);
    }
}
