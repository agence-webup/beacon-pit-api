<?php

namespace App\Filament\Resources\DisplayHistories;

use App\Filament\Resources\DisplayHistories\Pages\ListDisplayHistories;
use App\Filament\Resources\DisplayHistories\Tables\DisplayHistoriesTable;
use App\Models\DisplayHistory;
use App\Support\Filament\LedPanelNavigationGroup;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Everything the panels showed, with the exact image, to be replayed. Read-only: the entries are written when a display changes.
 */
class DisplayHistoryResource extends Resource
{
    protected static ?string $model = DisplayHistory::class;

    protected static ?string $modelLabel = 'affichage';

    protected static ?string $pluralModelLabel = 'historique des affichages';

    protected static ?string $navigationLabel = 'Historique';

    protected static string|UnitEnum|null $navigationGroup = LedPanelNavigationGroup::Donnees;

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('display', fn (Builder $query) => $query->whereBelongsTo(auth()->user()));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return DisplayHistoriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDisplayHistories::route('/'),
        ];
    }
}
