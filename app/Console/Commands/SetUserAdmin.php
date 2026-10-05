<?php

namespace App\Console\Commands;

use App\Exceptions\LastAdminException;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('user:admin {email : Account to change} {--revoke : Remove the administrator role instead of granting it}')]
#[Description('Grant or revoke the administrator role of an account')]
class SetUserAdmin extends Command
{
    public function handle(): int
    {
        $user = User::query()->where('email', (string) $this->argument('email'))->first();

        if ($user === null) {
            $this->components->error('No account with this address.');

            return self::FAILURE;
        }

        try {
            $user->forceFill(['is_admin' => ! $this->option('revoke')])->save();
        } catch (LastAdminException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("[{$user->email}] is ".($user->is_admin ? 'now an administrator.' : 'no longer an administrator.'));

        return self::SUCCESS;
    }
}
