<?php

namespace App\Filament\Resources\AuthorizedSenders\Pages;

use App\Filament\Actions\SenderActions;
use App\Filament\Resources\AuthorizedSenders\AuthorizedSenderResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAuthorizedSender extends EditRecord
{
    protected static string $resource = AuthorizedSenderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SenderActions::regenerateToken(),
            DeleteAction::make()
                ->modalDescription('Les commandes, alertes et relevés reçus de cet émetteur seront aussi supprimés. Pour seulement le bloquer, désactivez-le.'),
        ];
    }
}
