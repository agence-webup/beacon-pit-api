<?php

namespace App\Filament\Resources\Compositions\Pages;

use App\Filament\Pages\CompositionEditor;
use App\Filament\Resources\Compositions\CompositionResource;
use App\Models\Composition;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

class ViewComposition extends ViewRecord
{
    protected static string $resource = CompositionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('open')
                ->label(__('Ouvrir dans l’éditeur'))
                ->visible(fn (Composition $record): bool => $record->user_id === auth()->id())
                ->url(fn (Composition $record): string => CompositionEditor::getUrl(['composition' => $record->id])),
            DeleteAction::make()
                ->visible(fn (Composition $record): bool => $record->user_id === auth()->id()),
        ];
    }
}
