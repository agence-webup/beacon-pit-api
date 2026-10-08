<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Notifications\Notification;
use Illuminate\Auth\Passwords\PasswordBroker;

/**
 * Answers the same thing whether or not the e-mail belongs to an account, so the form cannot be used to find out
 * who has one.
 */
class RequestPasswordReset extends BaseRequestPasswordReset
{
    protected function getFailureNotification(string $status): ?Notification
    {
        if ($status === PasswordBroker::INVALID_USER) {
            return $this->getSentNotification(PasswordBroker::RESET_LINK_SENT);
        }

        return parent::getFailureNotification($status);
    }
}
