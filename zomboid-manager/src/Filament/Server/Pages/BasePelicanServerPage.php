<?php

namespace Segners\ZomboidManager\Filament\Server\Pages;

use Filament\Pages\Page;

if (!class_exists(BasePelicanServerPage::class, false)) {
    $viewProperty = property_exists(Page::class, 'view')
        ? new \ReflectionProperty(Page::class, 'view')
        : null;

    if ($viewProperty !== null && $viewProperty->isStatic()) {
        abstract class BasePelicanServerPage extends Page
        {
            protected static string $view = 'zomboid-manager::filament.server.pages.zomboid-manager';
        }
    } else {
        abstract class BasePelicanServerPage extends Page
        {
            protected string $view = 'zomboid-manager::filament.server.pages.zomboid-manager';
        }
    }
}
