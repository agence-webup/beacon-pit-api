<?php

namespace App\Filament\Resources\Displays\Pages;

use App\Filament\Actions\TokenReveal;
use App\Filament\Resources\Displays\DisplayResource;
use App\Models\Display;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;

class CreateDisplay extends CreateRecord
{
    protected static string $resource = DisplayResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        $data['user_id'] = $user->id;

        return $data;
    }

    /**
     * The Raspberry token is issued with the display and shown once, in a modal.
     */
    protected function afterCreate(): void
    {
        /** @var Display $display */
        $display = $this->record;

        TokenReveal::showAfterRedirect(__('Clé de « :name »', ['name' => $display->name]), $display->generateToken());
    }
}
