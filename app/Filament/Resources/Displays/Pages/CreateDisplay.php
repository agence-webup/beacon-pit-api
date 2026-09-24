<?php

namespace App\Filament\Resources\Displays\Pages;

use App\Filament\Resources\Displays\DisplayResource;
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
}
