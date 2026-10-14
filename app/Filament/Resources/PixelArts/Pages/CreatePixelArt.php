<?php

namespace App\Filament\Resources\PixelArts\Pages;

use App\Filament\Resources\PixelArts\PixelArtResource;
use App\Models\PixelArt;
use Filament\Resources\Pages\CreateRecord;

class CreatePixelArt extends CreateRecord
{
    protected static string $resource = PixelArtResource::class;

    /**
     * Starts from a copy of the drawing given in `?duplicate=`, without storing anything until the form is saved.
     */
    protected function fillForm(): void
    {
        $source = PixelArt::query()->find(request()->integer('duplicate'));

        if ($source === null) {
            parent::fillForm();

            return;
        }

        $this->callHook('beforeFill');
        $this->form->fill($source->duplicateFormState());
        $this->callHook('afterFill');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['pixels'] = PixelArt::normalizeCells($data['pixels'] ?? []);
        $data['source'] = PixelArt::SourceAdmin;
        $data['user_id'] = auth()->id();

        return $data;
    }
}
