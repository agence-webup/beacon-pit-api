<?php

namespace App\Filament\Resources\PixelArts\Schemas;

use App\Models\PixelArt;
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
            Section::make('Informations')
                ->columns(2)
                ->schema([
                    TextEntry::make('name')->label('Nom')->placeholder('Dessin du site'),
                    TextEntry::make('source')
                        ->label('Origine')
                        ->badge()
                        ->state(fn (PixelArt $record): string => $record->sourceLabel())
                        ->color(fn (PixelArt $record): string => $record->isDrawnInAdmin() ? 'primary' : 'gray'),
                    TextEntry::make('user.name')->label('Auteur')->placeholder('—'),
                    TextEntry::make('lit')
                        ->label('Pixels allumés')
                        ->state(fn (PixelArt $record): int => count($record->pixels)),
                    TextEntry::make('updated_at')->label('Modifié le')->dateTime('d/m/Y H:i'),
                ]),
            Section::make('Aperçu')
                ->schema([
                    ViewEntry::make('preview')
                        ->hiddenLabel()
                        ->view('filament.contents.module-preview', fn (PixelArt $record): array => [
                            'svg' => $record->toBuffer()->toSvg(),
                            'caption' => 'Aperçu à la taille du panneau, '.Panel::Width.' × '.Panel::Height.'.',
                            'width' => Panel::Width,
                            'height' => Panel::Height,
                        ]),
                ]),
        ]);
    }
}
