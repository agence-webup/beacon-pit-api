<?php

namespace App\Filament\Resources\Alerts;

use App\Filament\Resources\Alerts\Pages\ListAlerts;
use App\Filament\Resources\Alerts\Tables\AlertsTable;
use App\Models\Alert;
use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\Filament\HasSentenceCaseLabels;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Alerts raised by the senders. They only come from the API; the admin follows and resolves them.
 */
class AlertResource extends Resource
{
    use HasSentenceCaseLabels;

    protected static ?string $model = Alert::class;

    protected static string|UnitEnum|null $navigationGroup = BeaconPitNavigationGroup::Diffusion;

    protected static ?int $navigationSort = 40;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBell;

    public static function getModelLabel(): string
    {
        return __('alerte');
    }

    public static function getPluralModelLabel(): string
    {
        return __('alertes');
    }

    public static function getNavigationLabel(): string
    {
        return __('Alertes');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $active = Alert::query()->active()->count();

        return $active > 0 ? (string) $active : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return Alert::query()->active()->where('level', 'critical')->exists() ? 'danger' : 'warning';
    }

    public static function table(Table $table): Table
    {
        return AlertsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAlerts::route('/'),
        ];
    }
}
