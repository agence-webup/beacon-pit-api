<?php

namespace App\Filament\Resources\AuditLogs;

use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Tables\AuditLogsTable;
use App\Models\AuditLog;
use App\Policies\AuditLogPolicy;
use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\Filament\HasSentenceCaseLabels;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Who did what in the admin (accounts, senders, displays and their keys, configuration, sign-ins).
 * Read-only and reserved to administrators ({@see AuditLogPolicy}).
 */
class AuditLogResource extends Resource
{
    use HasSentenceCaseLabels;

    protected static ?string $model = AuditLog::class;

    protected static string|UnitEnum|null $navigationGroup = BeaconPitNavigationGroup::Systeme;

    protected static ?int $navigationSort = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    public static function getModelLabel(): string
    {
        return __('entrée du journal des actions');
    }

    public static function getPluralModelLabel(): string
    {
        return __('journal des actions');
    }

    public static function getNavigationLabel(): string
    {
        return __('Journal des actions');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return AuditLogsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditLogs::route('/'),
        ];
    }
}
