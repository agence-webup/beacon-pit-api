<?php

namespace App\Filament\Resources\Displays\Pages;

use App\Filament\Resources\Displays\DisplayResource;
use App\Models\Display;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditDisplay extends EditRecord
{
    protected static string $resource = DisplayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateDisplayToken')
                ->label('Générer un token')
                ->icon('heroicon-o-key')
                ->requiresConfirmation()
                ->modalHeading('Générer un token Raspberry')
                ->modalDescription('Le token n’est affiché qu’une seule fois. Un nouveau token remplace le précédent.')
                ->modalSubmitActionLabel('Générer')
                ->action(function (): void {
                    /** @var Display $display */
                    $display = $this->getRecord();
                    $token = $display->generateToken();

                    Notification::make()
                        ->title('Token du Raspberry')
                        ->body($token)
                        ->success()
                        ->persistent()
                        ->send();
                }),
            DeleteAction::make(),
        ];
    }
}
