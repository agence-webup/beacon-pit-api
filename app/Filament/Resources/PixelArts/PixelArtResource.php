<?php

namespace App\Filament\Resources\PixelArts;

use App\Filament\Resources\PixelArts\Pages\CreatePixelArt;
use App\Filament\Resources\PixelArts\Pages\EditPixelArt;
use App\Filament\Resources\PixelArts\Pages\ListPixelArts;
use App\Filament\Resources\PixelArts\Pages\ViewPixelArt;
use App\Filament\Resources\PixelArts\Schemas\PixelArtForm;
use App\Filament\Resources\PixelArts\Schemas\PixelArtInfolist;
use App\Filament\Resources\PixelArts\Tables\PixelArtsTable;
use App\Models\PixelArt;
use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\Filament\HasSentenceCaseLabels;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * The drawings pushed by the pixel art website (read-only) and the ones drawn here, by hand.
 */
class PixelArtResource extends Resource
{
    use HasSentenceCaseLabels;

    protected static ?string $model = PixelArt::class;

    protected static ?string $slug = 'pixel-arts';

    protected static string|UnitEnum|null $navigationGroup = BeaconPitNavigationGroup::Diffusion;

    protected static ?int $navigationSort = 36;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    /**
     * @return Builder<PixelArt>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user');
    }

    public static function getRecordTitle(mixed $record): string
    {
        return $record->name ?? __('Dessin du site n° :id', ['id' => $record->id]);
    }

    public static function form(Schema $schema): Schema
    {
        return PixelArtForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PixelArtInfolist::configure($schema);
    }

    public static function getModelLabel(): string
    {
        return __('pixel art');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pixel arts');
    }

    public static function getNavigationLabel(): string
    {
        return __('Pixel arts');
    }

    public static function table(Table $table): Table
    {
        return PixelArtsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPixelArts::route('/'),
            'create' => CreatePixelArt::route('/create'),
            'view' => ViewPixelArt::route('/{record}'),
            'edit' => EditPixelArt::route('/{record}/edit'),
        ];
    }
}
