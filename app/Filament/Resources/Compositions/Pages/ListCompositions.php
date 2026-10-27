<?php

namespace App\Filament\Resources\Compositions\Pages;

use App\Filament\Pages\CompositionEditor;
use App\Filament\Resources\Compositions\CompositionResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListCompositions extends ListRecords
{
    protected static string $resource = CompositionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('new')
                ->label(__('Nouvelle composition'))
                ->url(CompositionEditor::getUrl()),
        ];
    }
}
