<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class DocumentationDashboard extends Dashboard
{
    protected static ?string $title = 'راهنمای شروع';

    protected static ?string $navigationLabel = 'راهنمای شروع';

    protected static ?int $navigationSort = -3;

    protected ?string $heading = '';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.documentation-home')
                ->viewData(fn (): array => [
                    'apiBaseUrl' => rtrim((string) config('app.url'), '/').'/api/v1',
                    'apiVersion' => 'v1',
                ]),
        ]);
    }
}
