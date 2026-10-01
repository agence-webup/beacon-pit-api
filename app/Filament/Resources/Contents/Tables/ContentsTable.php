<?php

namespace App\Filament\Resources\Contents\Tables;

use App\Filament\Actions\BroadcastActions;
use App\Filament\Resources\Contents\ContentResource;
use App\Models\Content;
use App\Support\ContentType;
use App\Support\Modules\ModuleRegistry;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ContentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('content_type')
                    ->label('Type')
                    ->formatStateUsing(fn (string $state): string => ContentType::label($state))
                    ->badge()
                    ->sortable()
                    ->searchable(),
                TextColumn::make('module')
                    ->label('Module')
                    ->state(function (Content $record): string {
                        $settings = $record->moduleSettings();

                        if ($settings === null) {
                            return 'Éléments libres';
                        }

                        $modules = app(ModuleRegistry::class);

                        return $modules->has($settings->module)
                            ? $modules->get($settings->module)->label()
                            : $settings->module;
                    }),
                IconColumn::make('enabled')
                    ->label('Activé')
                    ->boolean(),
                TextColumn::make('elements_count')
                    ->label('Éléments')
                    ->counts('elements')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Créé le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label('Modifié le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('name')
            ->filters([])
            ->recordUrl(fn (Content $record): string => ContentResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                BroadcastActions::showContent()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip('Diffuser'),
                EditAction::make()
                    ->iconButton()
                    ->hiddenLabel()
                    ->tooltip('Modifier'),
            ]);
    }
}
