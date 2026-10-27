<?php

namespace App\Filament\Resources\AuthorizedSenders;

use App\Filament\Resources\AuthorizedSenders\Pages\CreateAuthorizedSender;
use App\Filament\Resources\AuthorizedSenders\Pages\EditAuthorizedSender;
use App\Filament\Resources\AuthorizedSenders\Pages\ListAuthorizedSenders;
use App\Filament\Resources\AuthorizedSenders\Schemas\AuthorizedSenderForm;
use App\Filament\Resources\AuthorizedSenders\Tables\AuthorizedSendersTable;
use App\Models\AuthorizedSender;
use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\Filament\HasSentenceCaseLabels;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class AuthorizedSenderResource extends Resource
{
    use HasSentenceCaseLabels;

    protected static ?string $model = AuthorizedSender::class;

    protected static string|UnitEnum|null $navigationGroup = BeaconPitNavigationGroup::Systeme;

    protected static ?int $navigationSort = 15;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $recordTitleAttribute = 'name';

    /**
     * Sender keys are secrets that decide what can be pushed to the panels: administrators only.
     */
    public static function getModelLabel(): string
    {
        return __('émetteur');
    }

    public static function getPluralModelLabel(): string
    {
        return __('émetteurs');
    }

    public static function getNavigationLabel(): string
    {
        return __('Émetteurs');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public static function form(Schema $schema): Schema
    {
        return AuthorizedSenderForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return AuthorizedSendersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuthorizedSenders::route('/'),
            'create' => CreateAuthorizedSender::route('/create'),
            'edit' => EditAuthorizedSender::route('/{record}/edit'),
        ];
    }
}
