<?php

namespace App\Filament\Pages;

use App\Support\Documentation\ApiRouteCatalog;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class RoutesDashboard extends Page
{
    protected static ?string $slug = 'routes';

    protected static ?string $title = 'روت‌ها';

    protected ?string $heading = '';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    public static function getNavigationItems(): array
    {
        $navigationItems = parent::getNavigationItems();
        $navigationItems[0]->childItems(
            collect(app(ApiRouteCatalog::class)->controllerGroups())
                ->values()
                ->map(fn (array $group, int $index): NavigationItem => NavigationItem::make($group['title'])
                    ->url(static::getNavigationUrl().'#'.$group['id'])
                    ->extraAttributes([
                        'data-route-section' => $group['id'],
                        'data-doc-search-navigation' => $group['id'],
                    ])
                    ->sort($index))
                ->all()
        );

        return $navigationItems;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.routes-dashboard')
                ->viewData(fn (ApiRouteCatalog $catalog): array => [
                    'controllerGroups' => $catalog->controllerGroups(),
                ]),
        ]);
    }
}
