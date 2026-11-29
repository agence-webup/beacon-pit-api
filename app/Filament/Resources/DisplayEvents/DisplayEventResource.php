<?php

namespace App\Filament\Resources\DisplayEvents;

use App\Filament\Resources\DisplayEvents\Pages\ListDisplayEvents;
use App\Filament\Resources\DisplayEvents\Tables\DisplayEventsTable;
use App\Models\DisplayEvent;
use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\Filament\HasSentenceCaseLabels;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * The journal of what happened on the panels: contents shown, ended or removed, alerts, errors.
 * Read-only: the entries are written by the display flow. Not to be confused with the calendar events module.
 */
class DisplayEventResource extends Resource
{
    use HasSentenceCaseLabels;

    protected static ?string $model = DisplayEvent::class;

    protected static string|UnitEnum|null $navigationGroup = BeaconPitNavigationGroup::Donnees;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function getModelLabel(): string
    {
        return __('événement de diffusion');
    }

    public static function getPluralModelLabel(): string
    {
        return __('journal des diffusions');
    }

    public static function getNavigationLabel(): string
    {
        return __('Journal des diffusions');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Number of errors in the last 24 hours.
     */
    public static function getNavigationBadge(): ?string
    {
        $errors = DisplayEvent::query()->where('type', DisplayEvent::Error)->where('created_at', '>=', now()->subDay())->count();

        return $errors > 0 ? (string) $errors : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Erreurs des dernières 24 h');
    }

    public static function table(Table $table): Table
    {
        return DisplayEventsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDisplayEvents::route('/'),
        ];
    }
}
