<?php

namespace App\Filament\Resources\Playlists\Schemas;

use App\Models\Playlist;
use App\Support\Preview\PlaylistPreview;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PlaylistInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informations générales')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('name')
                            ->label('Nom'),
                        IconEntry::make('enabled')
                            ->label('Activée')
                            ->boolean(),
                        TextEntry::make('description')
                            ->label('Description')
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
                Section::make('Aperçu de la séquence')
                    ->schema([
                        ViewEntry::make('sequence')
                            ->hiddenLabel()
                            ->view('filament.playlists.sequence', fn (Playlist $record, PlaylistPreview $preview): array => [
                                'frames' => $preview->frames($record),
                            ]),
                    ]),
                Section::make('Dates')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('Créée le')
                            ->dateTime('d/m/Y H:i'),
                        TextEntry::make('updated_at')
                            ->label('Modifiée le')
                            ->dateTime('d/m/Y H:i'),
                    ]),
            ]);
    }
}
