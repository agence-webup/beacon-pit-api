<?php

namespace App\Filament\Resources\PixelArts\Schemas;

use App\Models\PixelArt;
use App\Support\Locale;
use App\Support\Preview\Panel;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PixelArtInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Informations'))
                ->columns(2)
                ->schema([
                    TextEntry::make('name')->label(__('Nom'))->placeholder(__('Dessin du site')),
                    TextEntry::make('source')
                        ->label(__('Origine'))
                        ->badge()
                        ->state(fn (PixelArt $record): string => $record->sourceLabel())
                        ->color(fn (PixelArt $record): string => $record->isDrawnInAdmin() ? 'primary' : 'gray'),
                    TextEntry::make('user.name')->label(__('Auteur'))->placeholder('—'),
                    TextEntry::make('lit')
                        ->label(__('Pixels allumés'))
                        ->state(fn (PixelArt $record): int => count($record->pixels)),
                    TextEntry::make('updated_at')->label(__('Modifié le'))->dateTime(Locale::localizeDate('d/m/Y H:i')),
                ]),
            Section::make(__('Aperçu'))
                ->schema([
                    ViewEntry::make('preview')
                        ->hiddenLabel()
                        ->view('filament.contents.module-preview', fn (PixelArt $record): array => [
                            'svg' => $record->toBuffer()->toSvg(),
                            'caption' => __('Aperçu à la taille du panneau, :width × :height.', ['width' => Panel::Width, 'height' => Panel::Height]),
                            'width' => Panel::Width,
                            'height' => Panel::Height,
                        ]),
                ]),
        ]);
    }
}
