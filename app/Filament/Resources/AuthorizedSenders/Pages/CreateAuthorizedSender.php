<?php

namespace App\Filament\Resources\AuthorizedSenders\Pages;

use App\Filament\Actions\SenderActions;
use App\Filament\Actions\TokenReveal;
use App\Filament\Resources\AuthorizedSenders\AuthorizedSenderResource;
use App\Models\AuthorizedSender;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAuthorizedSender extends CreateRecord
{
    protected static string $resource = AuthorizedSenderResource::class;

    private ?string $token = null;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $sender = new AuthorizedSender($data);
        $this->token = $sender->generateToken();

        return $sender;
    }

    protected function afterCreate(): void
    {
        /** @var AuthorizedSender $sender */
        $sender = $this->record;

        TokenReveal::showAfterRedirect(SenderActions::revealTitle($sender), (string) $this->token);
    }

    protected function getCreatedNotification(): null
    {
        return null;
    }
}
