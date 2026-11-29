<?php

namespace App\Filament\Resources\Playlists\Schemas;

use App\Models\Playlist;
use App\Support\Locale;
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
                Section::make(__('Informations générales'))
                    ->columns(2)
                    ->extraAttributes(['class' => 'h-full [&>section]:h-full'])
                    ->schema([
                        TextEntry::make('name')
                            ->label(__('Nom')),
                        IconEntry::make('enabled')
                            ->label(__('Activée'))
                            ->boolean(),
                        TextEntry::make('created_at')
                            ->label(__('Créée le'))
                            ->dateTime(Locale::localizeDate('d/m/Y H:i')),
                        TextEntry::make('updated_at')
                            ->label(__('Modifiée le'))
                            ->dateTime(Locale::localizeDate('d/m/Y H:i')),
                        TextEntry::make('description')
                            ->label(__('Description'))
                            ->placeholder('—')
                            ->columnSpanFull(),
                    ]),
                Section::make(__('Aperçu de la séquence'))
                    ->extraAttributes(['class' => 'h-full [&>section]:h-full'])
                    ->schema([
                        ViewEntry::make('sequence')
                            ->hiddenLabel()
                            ->view('filament.playlists.sequence', fn (Playlist $record, PlaylistPreview $preview): array => [
                                'frames' => $preview->frames($record),
                            ]),
                    ]),
            ]);
    }
}
