<?php

namespace App\Support\Modules;

use App\Support\ContentType;
use InvalidArgumentException;

final class ModulePresetRegistry
{
    /** @var array<string, ModulePreset> */
    private array $presets = [];

    public function __construct()
    {
        foreach ($this->defaultPresets() as $preset) {
            $this->register($preset);
        }
    }

    public function register(ModulePreset $preset): void
    {
        if ($preset->key === '') {
            throw new InvalidArgumentException('A module preset must declare a non-empty key.');
        }

        if (isset($this->presets[$preset->key])) {
            throw new InvalidArgumentException("Duplicate module preset [{$preset->key}].");
        }

        $this->presets[$preset->key] = $preset;
    }

    public function has(string $key): bool
    {
        return isset($this->presets[$key]);
    }

    public function get(string $key): ModulePreset
    {
        if (! $this->has($key)) {
            throw new InvalidArgumentException("Unknown module preset [{$key}].");
        }

        return $this->presets[$key];
    }

    /**
     * @return list<ModulePreset>
     */
    public function all(): array
    {
        return array_values($this->presets);
    }

    /**
     * @return list<ModulePreset>
     */
    private function defaultPresets(): array
    {
        return [
            new ModulePreset('clock', 'Horloge', 'Heure seule, centrée.', ContentType::Datetime, [
                'display' => 'time',
            ]),
            new ModulePreset('datetime', 'Date et heure', 'Heure et date centrées.', ContentType::Datetime, []),
            new ModulePreset('weather', 'Météo compacte', 'Température, conditions et ville.', ContentType::Weather, []),
            new ModulePreset('weather-detailed', 'Météo détaillée', 'Température, conditions, humidité et vent.', ContentType::Weather, [
                'layout' => 'detailed',
                'show_humidity' => true,
                'show_wind' => true,
            ]),
            new ModulePreset('events', 'Prochains événements', 'Deux événements avec leur heure.', ContentType::Event, []),
            new ModulePreset('orders-today', 'Commandes du jour', 'Nombre de commandes du jour.', ContentType::Stats, []),
            new ModulePreset('domotics', 'Température intérieure', 'Mesure de température domotique.', ContentType::Domotics, []),
            new ModulePreset('alert', 'Alerte', 'Message d’avertissement fixe.', ContentType::Alert, []),
            new ModulePreset('welcome', 'Texte d’accueil', 'Un mot centré sur le panneau.', 'text', []),
            new ModulePreset('picture', 'Image', 'Cadre prêt pour une image du stockage.', 'image', []),
            new ModulePreset('clock-weather', 'Horloge et météo', 'Heure, température et ville.', 'clock-weather', []),
        ];
    }
}
