<?php

namespace App\Filament\Pages\Auth;

use App\Support\Locale;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;

/**
 * The profile of the signed-in user, with the language of the admin.
 */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getNameFormComponent(),
                $this->getEmailFormComponent(),
                $this->getLocaleFormComponent(),
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]);
    }

    protected function getLocaleFormComponent(): Component
    {
        return Select::make('locale')
            ->label(__('Langue'))
            ->options(Locale::labels())
            ->required()
            ->native(false);
    }

    /**
     * A user who never chose a language sees the default one selected.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['locale'] = Locale::resolve($data['locale'] ?? null);

        return $data;
    }

    /**
     * Reloads the page so the whole admin, menu included, switches to the language just chosen.
     */
    protected function getRedirectUrl(): ?string
    {
        return static::getUrl();
    }
}
