<?php

namespace App\Filament\Actions;

use App\Exceptions\LastAdminException;
use App\Models\User;
use Filament\Actions\Action;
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
            ->modalDescription(__('Le compte est supprimé définitivement ; les panneaux qu’il a créés restent. Pour seulement bloquer la connexion, désactivez-le plutôt.'))
            ->hidden(fn (User $record): bool => $record->is(auth()->user()))
            ->before(function (DeleteAction $action, User $record): void {
                if ($record->isActiveAdmin() && ! $record->otherActiveAdminExists()) {
                    Notification::make()->title(__('Suppression impossible'))->body((new LastAdminException)->getMessage())->danger()->send();

                    $action->cancel();
                }
            });
    }

    /**
     * Removes the authenticator app of an account whose owner lost the phone. The account asks for a new set-up at
     * its next sign-in. Not available on your own account (use the profile page to manage it).
     */
    public static function resetTwoFactor(): Action
    {
        return Action::make('resetTwoFactor')
            ->label(__('Réinitialiser la 2FA'))
            ->icon('heroicon-o-shield-exclamation')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading(__('Réinitialiser la double authentification ?'))
            ->modalDescription(__('L’application d’authentification et les codes de secours du compte sont supprimés. La personne devra en configurer une nouvelle à sa prochaine connexion.'))
            ->visible(fn (User $record): bool => config('auth.admin_mfa_enabled') === true && $record->hasTwoFactorEnabled() && ! $record->is(auth()->user()) && auth()->user()?->isAdmin() === true)
            ->action(function (User $record): void {
                $record->resetTwoFactor();

                Notification::make()->title(__('Double authentification réinitialisée'))->success()->send();
            });
    }
}
