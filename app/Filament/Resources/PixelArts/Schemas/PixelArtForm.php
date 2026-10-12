<?php

namespace App\Filament\Resources\PixelArts\Schemas;

use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Schema;

class PixelArtForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nom')
                ->required()
                ->maxLength(100),
            ViewField::make('pixels')
                ->label('Dessin')
                ->view('filament.pixel-arts.editor')
                ->default([])
                ->rules(['array', 'max:2048'])
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    foreach ($value as $cell) {
                        if (! is_array($cell) || count($cell) !== 3) {
                            $fail('Le dessin est invalide.');

                            return;
                        }
                    }
                }),
        ])->columns(1);
    }
}
