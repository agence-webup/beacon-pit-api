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
     * Delete an account. Never your own, and never the last active administrator. The displays it created
     * stay (they are shared by everybody).
     */
    public static function delete(): DeleteAction
    {
        return DeleteAction::make()
            ->modalDescription('Le compte est supprimé définitivement ; les displays qu’il a créés restent. Pour seulement bloquer la connexion, désactivez-le plutôt.')
            ->hidden(fn (User $record): bool => $record->is(auth()->user()))
            ->before(function (DeleteAction $action, User $record): void {
                if ($record->isActiveAdmin() && ! $record->otherActiveAdminExists()) {
                    Notification::make()->title('Suppression impossible')->body((new LastAdminException)->getMessage())->danger()->send();

                    $action->cancel();
                }
            });
    }
}
