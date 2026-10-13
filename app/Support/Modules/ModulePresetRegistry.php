<?php

namespace App\Support\Modules;

use App\Support\ContentType;
use InvalidArgumentException;

final class ModulePresetRegistry
{
    /** @var array<string, ModulePreset> */
    private array $presets = [];

    public function __construct(bool $includeAwaitingData = false)
    {
        foreach ($this->defaultPresets() as $preset) {
            if (! $includeAwaitingData && ContentType::isAwaitingExternalData($preset->module)) {
                continue;
            }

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
            new ModulePreset('weather', 'Météo', 'Température, conditions et ville. L’humidité et le vent ajoutent le détail.', ContentType::Weather, []),
            new ModulePreset('events', 'Prochains événements du calendrier', 'Deux événements avec leur heure.', ContentType::Event, []),
            new ModulePreset('orders-today', 'Commandes', 'Nombre ou montant des commandes, sur la période choisie (jour, semaine, mois).', ContentType::Stats, []),
            new ModulePreset('domotics', 'Domotique', 'Température, humidité et consommation électrique : valeur instantanée ou moyenne, minimum, maximum du jour, de la semaine, du mois.', ContentType::Domotics, []),
            new ModulePreset('alert', 'Alerte', 'Message d’avertissement fixe.', ContentType::Alert, []),
            new ModulePreset('welcome', 'Texte', 'Un texte centré. Les retours à la ligne suivent la longueur du message.', 'text', []),
            new ModulePreset('picture', 'Image', 'Une image téléversée, convertie pour le panneau.', 'image', []),
            new ModulePreset('latest-pixel-art', 'Pixel art', 'Le dernier dessin envoyé par le site, ou un dessin réalisé dans l’admin.', 'pixel-art', []),
            new ModulePreset('composition', 'Composition', 'Une composition personnalisée créée dans l’éditeur.', 'composition', []),
            new ModulePreset('clock-weather', 'Horloge et météo', 'Heure, température et ville.', 'clock-weather', []),
        ];
    }
}
