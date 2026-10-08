<?php

namespace App\Console\Commands;

use App\Filament\Resources\AuthorizedSenders\Schemas\AuthorizedSenderForm;
use App\Models\AuthorizedSender;
use App\Support\SenderAbility;
use App\Support\SenderType;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('sender:create {name : Display name of the sender} {--type=other : reseller, agency, home or other} {--ability=* : orders, alerts, consumption, pixel-art (repeatable; default: all)} {--identifier= : Unique slug, defaults to the name} {--ip=* : Only accept calls from this IP address or CIDR range (repeatable; default: any)}')]
#[Description('Create an authorized sender and print its secret token (shown once)')]
class CreateAuthorizedSender extends Command
{
    public function handle(): int
    {
        $name = (string) $this->argument('name');
        $type = (string) $this->option('type');
        $identifier = (string) ($this->option('identifier') ?: Str::slug($name));
        $abilities = $this->option('ability') ?: SenderAbility::all();

        if (! in_array($type, SenderType::all(), true)) {
            $this->components->error('Type must be one of: '.implode(', ', SenderType::all()).'.');

            return self::FAILURE;
        }

        if ($unknown = array_diff($abilities, SenderAbility::all())) {
            $this->components->error('Unknown ability: '.implode(', ', $unknown).'. Known: '.implode(', ', SenderAbility::all()).'.');

            return self::FAILURE;
        }

        $ips = array_values(array_filter((array) $this->option('ip')));

        if ($invalid = array_filter($ips, fn (string $ip): bool => ! AuthorizedSenderForm::isAddressOrRange($ip))) {
            $this->components->error('Invalid IP address or CIDR range: '.implode(', ', $invalid).'.');

            return self::FAILURE;
        }

        if ($identifier === '' || AuthorizedSender::query()->where('identifier', $identifier)->exists()) {
            $this->components->error("Identifier [{$identifier}] is empty or already used. Pass --identifier.");

            return self::FAILURE;
        }

        $sender = new AuthorizedSender([
            'name' => $name,
            'identifier' => $identifier,
            'type' => $type,
            'abilities' => array_values($abilities),
            'allowed_ips' => $ips === [] ? null : $ips,
            'enabled' => true,
        ]);
        $token = $sender->generateToken();

        $this->components->info("Sender [{$identifier}] created. Keep this token, it cannot be shown again:");
        $this->line($token);

        if ($sender->token_expires_at !== null) {
            $this->components->info('It expires on '.$sender->token_expires_at->timezone(config('app.display_timezone'))->format('d/m/Y').'.');
        }

        return self::SUCCESS;
    }
}
