<?php

namespace App\Filament\Resources\Contents\Schemas;

use App\Support\ContentType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

class ContentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informations générales')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nom')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Météo du jour'),
                        Select::make('content_type')
                            ->label('Type')
                            ->options(ContentType::labels())
                            ->required()
                            ->native(false)
                            ->searchable()
                            ->rules([
                                Rule::in(ContentType::all()),
                            ]),
                        Textarea::make('description')
                            ->label('Description')
                            ->rows(3)
                            ->maxLength(65535)
                            ->columnSpanFull(),
                        Toggle::make('enabled')
                            ->label('Activé')
                            ->default(true),
                    ])
                    ->columns(2),
            ]);
    }
}
