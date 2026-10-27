<?php

namespace App\Filament\Pages;

use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\PlaylistDirection;
use App\Support\Settings\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * The settings an administrator can change without touching the `.env`: default transition, blinking
 * rhythm, freshness of the home measures, refresh and retention. Administrators only.
 */
class Configuration extends Page
{
    protected static ?string $slug = 'configuration';

    protected static string|UnitEnum|null $navigationGroup = BeaconPitNavigationGroup::Systeme;

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected string $view = 'filament.pages.configuration';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Configuration');
    }

    public function getTitle(): string
    {
        return __('Configuration');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public function mount(): void
    {
        $this->form->fill($this->current());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make(__('Transition par défaut'))
                    ->description(__('Jouée quand l’affichage fixe d’un panneau change. Modifiable par panneau.'))
                    ->schema([
                        Select::make('transition_type')
                            ->label(__('Transition'))
                            ->options(['fade' => __('Fondu'), 'slide' => __('Glissement'), 'none' => __('Aucune (changement d’un coup)')])
                            ->required()
                            ->native(false)
                            ->live(),
                        Select::make('transition_direction')
                            ->label(__('Direction'))
                            ->options(PlaylistDirection::labels())
                            ->required()
                            ->native(false)
                            ->visible(fn (Get $get): bool => $get('transition_type') === 'slide'),
                        TextInput::make('transition_duration_ms')
                            ->label(__('Durée'))
                            ->numeric()->integer()->minValue(100)->maxValue(3000)->suffix('ms')
                            ->required()
                            ->visible(fn (Get $get): bool => $get('transition_type') !== 'none'),
                    ])
                    ->columns(3),
                Section::make(__('Clignotement des alertes'))
                    ->description(__('Message visible, puis écran noir, en alternance.'))
                    ->schema([
                        TextInput::make('blink_on_ms')->label(__('Allumé'))->numeric()->integer()->minValue(100)->maxValue(5000)->suffix('ms')->required(),
                        TextInput::make('blink_off_ms')->label(__('Éteint'))->numeric()->integer()->minValue(100)->maxValue(5000)->suffix('ms')->required(),
                    ])
                    ->columns(2),
                Section::make(__('Modules en direct'))
                    ->schema([
                        TextInput::make('domotics_fresh_minutes')
                            ->label(__('Validité d’une mesure domotique'))
                            ->helperText(__('Au-delà, le panneau affiche « -- ».'))
                            ->numeric()->integer()->minValue(1)->maxValue(1440)->suffix('min')->required(),
                        TextInput::make('live_modules_refresh_seconds')
                            ->label(__('Rafraîchissement des modules Commandes et Domotique'))
                            ->numeric()->integer()->minValue(5)->maxValue(3600)->suffix('s')->required(),
                    ])
                    ->columns(2),
                Section::make(__('Conservation des données'))
                    ->description(__('Les données plus anciennes sont supprimées chaque nuit.'))
                    ->schema([
                        TextInput::make('history_retention_days')
                            ->label(__('Historique des affichages'))
                            ->numeric()->integer()->minValue(1)->maxValue(3650)->suffix(__('jours'))->required(),
                        TextInput::make('events_retention_days')
                            ->label(__('Journal des diffusions'))
                            ->numeric()->integer()->minValue(1)->maxValue(3650)->suffix(__('jours'))->required(),
                        TextInput::make('orders_retention_days')
                            ->label(__('Commandes reçues'))
                            ->helperText(__('Le panneau ne compte que les commandes récentes.'))
                            ->numeric()->integer()->minValue(1)->maxValue(3650)->suffix(__('jours'))->required(),
                        TextInput::make('alerts_retention_days')
                            ->label(__('Alertes résolues'))
                            ->helperText(__('Une alerte active n’est jamais supprimée.'))
                            ->numeric()->integer()->minValue(1)->maxValue(3650)->suffix(__('jours'))->required(),
                    ])
                    ->columns(2),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('configuration-form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Action::make('save')->label(__('Enregistrer'))->submit('save'),
                ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reset')
                ->label(__('Rétablir les valeurs par défaut'))
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('Tous les réglages reviennent aux valeurs du fichier .env.'))
                ->action(fn () => $this->resetToDefaults()),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        Settings::set([
            'transition.type' => $data['transition_type'],
            'transition.direction' => $data['transition_direction'] ?? Settings::get('transition.direction'),
            'transition.duration_ms' => (int) ($data['transition_duration_ms'] ?? Settings::get('transition.duration_ms')),
            'blink.on_ms' => (int) $data['blink_on_ms'],
            'blink.off_ms' => (int) $data['blink_off_ms'],
            'domotics.fresh_minutes' => (int) $data['domotics_fresh_minutes'],
            'live_modules.refresh_seconds' => (int) $data['live_modules_refresh_seconds'],
            'history.retention_days' => (int) $data['history_retention_days'],
            'events.retention_days' => (int) $data['events_retention_days'],
            'orders.retention_days' => (int) $data['orders_retention_days'],
            'alerts.retention_days' => (int) $data['alerts_retention_days'],
        ]);

        Notification::make()->title(__('Configuration enregistrée'))->body(__('Elle s’applique sans redémarrage, en quelques secondes.'))->success()->send();
    }

    public function resetToDefaults(): void
    {
        Settings::reset();
        $this->form->fill($this->current());

        Notification::make()->title(__('Valeurs par défaut rétablies'))->success()->send();
    }

    /**
     * @return array<string, mixed>
     */
    private function current(): array
    {
        return [
            'transition_type' => Settings::get('transition.type'),
            'transition_direction' => Settings::get('transition.direction'),
            'transition_duration_ms' => Settings::get('transition.duration_ms'),
            'blink_on_ms' => Settings::get('blink.on_ms'),
            'blink_off_ms' => Settings::get('blink.off_ms'),
            'domotics_fresh_minutes' => Settings::get('domotics.fresh_minutes'),
            'live_modules_refresh_seconds' => Settings::get('live_modules.refresh_seconds'),
            'history_retention_days' => Settings::get('history.retention_days'),
            'events_retention_days' => Settings::get('events.retention_days'),
            'orders_retention_days' => Settings::get('orders.retention_days'),
            'alerts_retention_days' => Settings::get('alerts.retention_days'),
        ];
    }
}
