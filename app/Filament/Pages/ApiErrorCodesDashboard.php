<?php

namespace App\Filament\Pages;

use App\Support\Documentation\ApiErrorCodeCatalog;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ApiErrorCodesDashboard extends Page
{
    protected static ?string $slug = 'error-codes';

    protected static ?string $title = 'کدهای خطا';

    protected static ?string $navigationLabel = 'کدهای خطا';

    protected static ?int $navigationSort = 1;

    protected ?string $heading = '';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    public static function getNavigationItems(): array
    {
        $navigationItems = parent::getNavigationItems();
        $navigationItems[0]->childItems(
            collect(app(ApiErrorCodeCatalog::class)->groups())
                ->map(fn (array $group, int $index): NavigationItem => NavigationItem::make($group['title'])
                    ->url(static::getNavigationUrl().'#'.$group['id'])
                    ->extraAttributes([
                        'data-error-section' => $group['id'],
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
            View::make('filament.pages.api-error-codes-dashboard')
                ->viewData(fn (ApiErrorCodeCatalog $catalog): array => [
                    'errorGroups' => $catalog->groups(),
                ]),
        ]);
    }
}
