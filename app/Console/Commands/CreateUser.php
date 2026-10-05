<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

#[Signature('user:create {name : Full name} {email : Sign-in address} {--admin : Make the account an administrator} {--password= : Password (asked, hidden, when omitted)}')]
#[Description('Create an admin panel account (the first administrator of a fresh install, for example)')]
class CreateUser extends Command
{
    public function handle(): int
    {
        $password = (string) ($this->option('password') ?: $this->secret('Password (12 characters minimum, letters and digits)'));

        $validator = Validator::make(
            ['name' => $this->argument('name'), 'email' => $this->argument('email'), 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', Password::default()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = new User($validator->validated());
        $user->is_admin = (bool) $this->option('admin');
        $user->is_active = true;
        $user->save();

        $this->components->info("Account [{$user->email}] created".($user->is_admin ? ' as an administrator.' : '.'));

        return self::SUCCESS;
    }
}
