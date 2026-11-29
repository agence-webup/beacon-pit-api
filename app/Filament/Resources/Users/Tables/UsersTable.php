<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Actions\UserActions;
use App\Models\User;
use App\Support\Locale;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('displays'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Nom'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label(__('E-mail'))
                    ->searchable()
                    ->copyable(),
                TextColumn::make('is_admin')->visibleFrom('sm')
                    ->label(__('Rôle'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Administrateur') : __('Utilisateur'))
                    ->color(fn (bool $state): string => $state ? 'warning' : 'gray')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label(__('Actif'))
                    ->boolean()
                    ->sortable(),
                IconColumn::make('app_authentication_secret')->visibleFrom('sm')
                    ->label(__('2FA'))
                    ->boolean()
                    ->visible(fn (): bool => config('auth.admin_mfa_enabled') === true)
                    ->state(fn (User $record): bool => $record->hasTwoFactorEnabled()),
                TextColumn::make('displays_count')->visibleFrom('sm')
                    ->label(__('Panneaux créés'))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('created_at')->visibleFrom('sm')
                    ->label(__('Créé le'))
                    ->dateTime(Locale::localizeDate('d/m/Y'), config('app.display_timezone'))
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('is_admin')->label(__('Administrateur')),
                TernaryFilter::make('is_active')->label(__('Actif')),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->hiddenLabel()->tooltip(__('Modifier')),
                UserActions::resetTwoFactor()->iconButton()->hiddenLabel()->tooltip(__('Réinitialiser la 2FA')),
                UserActions::delete()->iconButton()->hiddenLabel()->tooltip(__('Supprimer')),
            ])
            ->recordUrl(fn (User $record): string => route('filament.admin.resources.users.edit', $record));
    }
}
