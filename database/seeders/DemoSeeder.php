<?php

namespace Database\Seeders;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayPlaylist;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use App\Support\ContentType;
use App\Support\Modules\ContentModuleSync;
use App\Support\Modules\ModuleRegistry;
use App\Support\PlaylistDirection;
use App\Support\PlaylistDisplayMode;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $display = Display::factory()->for($user)->create([
            'name' => 'Panneau accueil',
            'identifier' => 'panel-64x32',
            'width' => 64,
            'height' => 32,
            'enabled' => true,
            'last_seen_at' => now(),
        ]);

        $contents = $this->contents();

        $accueil = $this->playlist('Accueil', 'Horloge, météo, texte et alerte.', [
            [$contents['clock'], 12, PlaylistDisplayMode::Static, null, null],
            [$contents['weather'], 15, PlaylistDisplayMode::Fade, null, null],
            [$contents['welcome'], 10, PlaylistDisplayMode::Static, null, null],
            [$contents['alert'], 8, PlaylistDisplayMode::Slide, PlaylistDirection::Left, 2],
        ]);

        $boutique = $this->playlist('Boutique', 'Commandes, chiffre d’affaires et événements.', [
            [$contents['orders'], 10, PlaylistDisplayMode::Static, null, null],
            [$contents['revenue'], 10, PlaylistDisplayMode::Static, null, null],
            [$contents['events'], 15, PlaylistDisplayMode::Scroll, PlaylistDirection::Up, 1],
        ]);

        $technique = $this->playlist('Technique', 'Horloge météo et image. Domotique et événements reviendront avec leurs sources.', [
            [$contents['domotics'], 12, PlaylistDisplayMode::Static, null, null],
            [$contents['clockWeather'], 12, PlaylistDisplayMode::Fade, null, null],
            [$contents['eventsThree'], 15, PlaylistDisplayMode::Slide, PlaylistDirection::Right, 2],
            [$contents['image'], 8, PlaylistDisplayMode::Static, null, null],
        ]);

        DisplayPlaylist::query()->create([
            'display_id' => $display->id,
            'playlist_id' => $accueil->id,
            'priority' => 10,
            'enabled' => true,
        ]);

        // Empty while orders and events wait for their external source.
        if ($boutique !== null) {
            DisplayPlaylist::query()->create([
                'display_id' => $display->id,
                'playlist_id' => $boutique->id,
                'starts_at' => now()->startOfDay(),
                'ends_at' => now()->addMonth()->endOfDay(),
                'priority' => 5,
                'enabled' => true,
            ]);
        }

        DisplayPlaylist::query()->create([
            'display_id' => $display->id,
            'playlist_id' => $technique->id,
            'priority' => 1,
            'enabled' => false,
        ]);
    }

    /**
     * Contents of the modules waiting for their external source ({@see ContentType::awaitingExternalData()}) are null.
     *
     * @return array<string, Content|null>
     */
    private function contents(): array
    {
        return [
            'clock' => $this->content('Horloge', 'datetime', [
                'display' => 'time',
            ], 'Heure seule, centrée.'),
            'datetime' => $this->content('Date et heure', 'datetime', [], 'Heure et date centrées.'),
            'weather' => $this->content('Météo Troyes', 'weather', [
                'city' => 'TROYES',
                'show_humidity' => true,
                'show_wind' => true,
                'temperature_format' => '{value}°',
            ], 'Météo détaillée de Troyes.'),
            'orders' => $this->content('Commandes du jour', 'stats', [], 'Nombre de commandes du jour.'),
            'revenue' => $this->content('Chiffre du jour', 'stats', [
                'metric' => 'amount',
                'format' => 'label_value',
            ], 'Montant du jour en euros.'),
            'events' => $this->content('Prochains événements', 'event', [
                'count' => 2,
                'format' => 'time_title',
            ], 'Deux événements avec leur heure.'),
            'eventsThree' => $this->content('Trois événements', 'event', [
                'count' => 3,
                'format' => 'time_title',
            ], 'Trois événements sur une ligne chacun.'),
            'domotics' => $this->content('Domotique', 'domotics', [], 'Température intérieure et consommation.'),
            'alert' => $this->content('Alerte fermeture', 'alert', [
                'message' => "FERMETURE\nEXCEPTIONNELLE",
                'level' => 'critical',
            ], 'Message long, en rouge.'),
            'welcome' => $this->content('Texte d’accueil', 'text', [
                'message' => 'BIENVENUE A TROYES',
                'layout' => 'center',
            ], 'Texte avec retour à la ligne.'),
            'clockWeather' => $this->content('Horloge et météo', 'clock-weather', [
                'city' => 'TROYES',
                'show_conditions' => true,
                'temperature_format' => '{value}°',
            ], 'Heure, température, conditions et ville.'),
            'image' => $this->content('Cadre image', 'image', [], 'Cadre prêt pour une image.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function content(string $name, string $module, array $parameters, string $description): ?Content
    {
        if (! app(ModuleRegistry::class)->has($module)) {
            return null;
        }

        $definition = app(ModuleRegistry::class)->get($module);

        $content = Content::query()->create([
            'name' => $name,
            'content_type' => $definition->contentType(),
            'description' => $description,
            'enabled' => true,
        ]);

        return app(ContentModuleSync::class)->sync($content, $module, $parameters);
    }

    /**
     * @param  list<array{0: Content|null, 1: int, 2: string, 3: string|null, 4: int|null}>  $items
     * @return Playlist|null Null when none of its contents is available.
     */
    private function playlist(string $name, string $description, array $items): ?Playlist
    {
        $items = array_values(array_filter($items, fn (array $item): bool => $item[0] !== null));

        if ($items === []) {
            return null;
        }

        $playlist = Playlist::query()->create([
            'name' => $name,
            'description' => $description,
            'enabled' => true,
        ]);

        foreach ($items as $order => [$content, $duration, $mode, $direction, $speed]) {
            PlaylistItem::query()->create([
                'playlist_id' => $playlist->id,
                'content_id' => $content->id,
                'order' => $order + 1,
                'duration_seconds' => $duration,
                'display_mode' => $mode,
                'direction' => $direction,
                'speed' => $speed,
                'enabled' => true,
            ]);
        }

        return $playlist;
    }
}
