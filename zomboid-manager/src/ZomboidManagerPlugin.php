<?php

namespace Segners\ZomboidManager;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Segners\ZomboidManager\Filament\Server\Pages\ZomboidManager;

class ZomboidManagerPlugin implements Plugin
{
    public function getId(): string
    {
        return 'zomboid-manager';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'server') {
            $panel->pages([
                ZomboidManager::class,
            ]);
        }
    }

    public function boot(Panel $panel): void
    {
        $viewsPath = dirname(__DIR__) . '/resources/views';
        if (is_dir($viewsPath) && app()->bound('view')) {
            app('view')->addNamespace('zomboid-manager', $viewsPath);
        }
    }
}
