<?php

namespace App\Filament\Resources\Displays;

use App\Filament\Resources\Displays\Pages\CreateDisplay;
use App\Filament\Resources\Displays\Pages\EditDisplay;
use App\Filament\Resources\Displays\Pages\ListDisplays;
use App\Filament\Resources\Displays\Pages\ViewDisplay;
use App\Filament\Resources\Displays\RelationManagers\DisplayPlaylistsRelationManager;
use App\Filament\Resources\Displays\Schemas\DisplayForm;
use App\Filament\Resources\Displays\Schemas\DisplayInfolist;
use App\Filament\Resources\Displays\Tables\DisplaysTable;
use App\Models\Display;
use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\Filament\HasSentenceCaseLabels;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class DisplayResource extends Resource
{
    use HasSentenceCaseLabels;

    protected static ?string $model = Display::class;

    protected static string|UnitEnum|null $navigationGroup = BeaconPitNavigationGroup::Diffusion;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('panneau');
    }

    public static function getPluralModelLabel(): string
    {
        return __('panneaux');
    }

    public static function getNavigationLabel(): string
    {
        return __('Panneaux');
    }

    /**
     * @return Builder<Display>
     */
    public static function form(Schema $schema): Schema
    {
        return DisplayForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return DisplayInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DisplaysTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            DisplayPlaylistsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDisplays::route('/'),
            'create' => CreateDisplay::route('/create'),
            'view' => ViewDisplay::route('/{record}'),
            'edit' => EditDisplay::route('/{record}/edit'),
        ];
    }
}
