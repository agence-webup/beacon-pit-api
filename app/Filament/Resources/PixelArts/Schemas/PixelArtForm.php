<?php

namespace App\Filament\Resources\PixelArts\Schemas;

use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Schema;

class PixelArtForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            // The name is typed in the editor's toolbar, to keep the height for the canvas.
            Hidden::make('name')
                ->required()
                ->rules(['string', 'max:100'])
                ->validationMessages([
                    'required' => __('Donnez un nom au dessin.'),
                    'max' => __('Le nom ne dépasse pas 100 caractères.'),
                ]),
            ViewField::make('pixels')
                ->hiddenLabel()
                ->view('filament.pixel-arts.editor')
                ->default([])
                ->rules(['array', 'max:2048'])
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    foreach ($value as $cell) {
                        if (! is_array($cell) || count($cell) !== 3) {
                            $fail(__('Le dessin est invalide.'));

                            return;
                        }
                    }
                }),
        ])->columns(1);
    }
}
