<?php

use Composer\Autoload\ClassLoader;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Register the plugin autoload paths before the panel runs the plugin seeder.
     *
     * The panel runs plugin migrations before the seeder, but only adds the
     * plugin's PSR-4 paths when it loads an enabled plugin. On a fresh install
     * the plugin is still "not installed" at seeder time, so the seeder class
     * would otherwise be invisible. Registering the same paths here keeps the
     * normal install procedure working without touching the panel core.
     */
    public function up(): void
    {
        $pluginRoot = dirname(__DIR__, 2);

        /** @var ClassLoader $loader */
        $loader = require base_path('vendor/autoload.php');

        $loader->setPsr4('CoinSystem\\', $pluginRoot . '/src');
        $loader->addPsr4('Database\\Seeders\\', $pluginRoot . '/database/Seeders');
    }

    public function down(): void
    {
        // No schema or data change; nothing to roll back.
    }
};
