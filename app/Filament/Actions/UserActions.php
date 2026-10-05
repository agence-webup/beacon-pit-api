<?php

namespace App\Filament\Actions;

use App\Exceptions\LastAdminException;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;

/**
 * Admin actions on user accounts.
 */
final class UserActions
{
    /**
     * Delete an account. Never your own, never the last active administrator, and never an account that
     * still owns displays (their contents would go with it): deactivate it instead.
     */
    public static function delete(): DeleteAction
    {
        return DeleteAction::make()
            ->modalDescription('Le compte est supprimé définitivement. Pour seulement bloquer la connexion, désactivez-le plutôt.')
            ->hidden(fn (User $record): bool => $record->is(auth()->user()))
            ->before(function (DeleteAction $action, User $record): void {
                if ($record->displays()->exists()) {
                    Notification::make()
                        ->title('Suppression impossible')
                        ->body('Ce compte possède des displays. Supprimez-les d’abord, ou désactivez le compte.')
                        ->danger()
                        ->send();

                    $action->cancel();

                    return;
                }

                if ($record->isActiveAdmin() && ! $record->otherActiveAdminExists()) {
                    Notification::make()->title('Suppression impossible')->body((new LastAdminException)->getMessage())->danger()->send();

                    $action->cancel();
                }
            });
    }
}
