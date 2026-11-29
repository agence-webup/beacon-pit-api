<?php

namespace App\Filament\Resources\Playlists\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PlaylistForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Informations générales'))
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Nom'))
                            ->required()
                            ->maxLength(255),
                        Textarea::make('description')
                            ->label(__('Description'))
                            ->rows(3)
                            ->maxLength(65535)
                            ->columnSpanFull(),
                        Toggle::make('enabled')
                            ->label(__('Activée'))
                            ->default(true),
                    ])
                    ->columns(2),
            ]);
    }
}
