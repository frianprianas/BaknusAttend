<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class AppVersionPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-information-circle';
    protected static ?string $navigationGroup = null;
    protected static ?int $navigationSort = 999;
    protected static ?string $slug = 'app-version';
    protected static string $view = 'filament.pages.app-version-page';

    public static function getNavigationLabel(): string
    {
        return 'Versi Aplikasi (v' . config('app_version.version', '1.0') . ')';
    }

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Versi Aplikasi';
    }

    public function getViewData(): array
    {
        return [
            'version' => config('app_version.version', '1.0'),
            'releaseDate' => config('app_version.release_date', '-'),
            'history' => config('app_version.history', []),
        ];
    }
}
