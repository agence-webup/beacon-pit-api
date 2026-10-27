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
            new ModulePreset('clock', __('Horloge'), __('Heure seule, centrée.'), ContentType::Datetime, [
                'display' => 'time',
            ]),
            new ModulePreset('datetime', __('Date et heure'), __('Heure et date centrées.'), ContentType::Datetime, []),
            new ModulePreset('weather', __('Météo'), __('Température, conditions et ville. L’humidité et le vent ajoutent le détail.'), ContentType::Weather, []),
            new ModulePreset('events', __('Prochains événements du calendrier'), __('Deux événements avec leur heure.'), ContentType::Event, []),
            new ModulePreset('orders-today', __('Commandes'), __('Nombre ou montant des commandes, sur la période choisie (jour, semaine, mois).'), ContentType::Stats, []),
            new ModulePreset('domotics', __('Domotique'), __('Température, humidité et consommation électrique : valeur instantanée ou moyenne, minimum, maximum du jour, de la semaine, du mois.'), ContentType::Domotics, []),
            new ModulePreset('alert', __('Alerte'), __('Message d’avertissement fixe.'), ContentType::Alert, []),
            new ModulePreset('welcome', __('Texte'), __('Un texte centré. Les retours à la ligne suivent la longueur du message.'), 'text', []),
            new ModulePreset('picture', __('Image'), __('Une image téléversée, convertie pour le panneau.'), 'image', []),
            new ModulePreset('latest-pixel-art', __('Pixel art'), __('Le dernier dessin envoyé par le site, ou un dessin réalisé dans l’admin.'), 'pixel-art', []),
            new ModulePreset('composition', __('Composition'), __('Une composition personnalisée créée dans l’éditeur.'), 'composition', []),
            new ModulePreset('clock-weather', __('Horloge et météo'), __('Heure, température et ville.'), 'clock-weather', []),
        ];
    }
}
