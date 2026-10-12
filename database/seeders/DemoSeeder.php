<?php

namespace Database\Seeders;

use App\Models\Content;
use App\Models\Display;
use App\Models\DisplayPlaylist;
use App\Models\DisplayStream;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use App\Support\Modules\ContentModuleSync;
use App\Support\Modules\ModuleRegistry;
use App\Support\PlaylistDirection;
use App\Support\PlaylistDisplayMode;
use Illuminate\Database\Seeder;

/**
 * One display and one playlist that walks through every variant of every available module.
 *
 * Each content is named "<Module> · <variant>" so the panel and the admin tell what is on screen.
 * Safe to run again: the previous demo is replaced. Contents the seeder did not create are left alone.
 * Events, orders and home automation are not seeded while they wait for their external source.
 */
class DemoSeeder extends Seeder
{
    private const Prefix = 'Démo · ';

    private const PlaylistName = 'Démo · Tous les modèles';

    /** Names used by the previous version of this seeder. */
    private const LegacyContents = [
        'Horloge', 'Date et heure', 'Météo Troyes', 'Commandes du jour', 'Chiffre du jour',
        'Prochains événements', 'Trois événements', 'Domotique', 'Alerte fermeture',
        'Texte d’accueil', 'Horloge et météo', 'Cadre image',
    ];

    private const LegacyPlaylists = ['Accueil', 'Boutique', 'Technique'];

    public function run(): void
    {
        $user = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'password' => bcrypt('password')],
        );

        $display = Display::query()->firstOrCreate(
            ['identifier' => 'panel-64x32'],
            [
                'user_id' => $user->id,
                'name' => 'Panneau accueil',
                'width' => 64,
                'height' => 32,
                'enabled' => true,
            ],
        );

        $this->purge($display);

        $playlist = Playlist::query()->create([
            'name' => self::PlaylistName,
            'description' => 'Chaque modèle dans chacune de ses variantes, avec les 4 modes de transition. Le nom du contenu est dans le journal de l’écran.',
            'enabled' => true,
        ]);

        foreach ($this->items() as $order => [$name, $module, $parameters, $description, $mode, $direction, $transitionMs]) {
            $content = $this->content(self::Prefix.$name, $module, $parameters, $description);

            PlaylistItem::query()->create([
                'playlist_id' => $playlist->id,
                'content_id' => $content->id,
                'order' => $order + 1,
                'duration_seconds' => 6,
                'display_mode' => $mode,
                'direction' => $direction,
                'transition_duration_ms' => $transitionMs,
                'enabled' => true,
            ]);
        }

        DisplayPlaylist::query()->create([
            'display_id' => $display->id,
            'playlist_id' => $playlist->id,
            'priority' => 1,
            'enabled' => true,
        ]);
    }

    /**
     * @return list<array{0: string, 1: string, 2: array<string, mixed>, 3: string, 4: string, 5: string|null, 6: int|null}>
     */
    private function items(): array
    {
        $static = PlaylistDisplayMode::Static;

        return [
            // Date / heure : les trois affichages, les quatre dispositions, les formats et une couleur.
            ['Date/heure · heure', 'datetime', ['display' => 'time'], 'Heure seule, centrée.', $static, null, null],
            ['Date/heure · heure avec secondes', 'datetime', ['display' => 'time', 'time_format' => 'H:i:s'], 'Heure avec secondes : le panneau se rafraîchit chaque seconde.', $static, null, null],
            ['Date/heure · date courte', 'datetime', ['display' => 'date', 'date_format' => 'd/m'], 'Date seule au format jj/mm.', $static, null, null],
            ['Date/heure · date et heure', 'datetime', [], 'Réglage par défaut : date et heure centrées.', $static, null, null],
            ['Date/heure · en haut', 'datetime', ['layout' => 'top'], 'Date et heure alignées en haut.', $static, null, null],
            ['Date/heure · en bas', 'datetime', ['layout' => 'bottom', 'color' => '#00FFFF'], 'Date et heure en bas, en cyan.', $static, null, null],
            ['Date/heure · côte à côte', 'datetime', ['layout' => 'split', 'date_format' => 'd/m', 'color' => '#FFFF00'], 'Date à gauche, heure à droite, en jaune.', $static, null, null],

            // Météo : sobre, par défaut, complète.
            ['Météo · température seule', 'weather', ['show_conditions' => false], 'Ville et température uniquement.', PlaylistDisplayMode::Fade, null, null],
            ['Météo · par défaut', 'weather', [], 'Température et conditions.', PlaylistDisplayMode::Fade, null, null],
            ['Météo · complète', 'weather', ['show_humidity' => true, 'show_wind' => true, 'show_uv' => true, 'temperature_format' => '{value}°', 'color' => '#00FF00'], 'Humidité, vent et UV, température au format 18°, en vert.', PlaylistDisplayMode::Fade, null, null],

            // Horloge et météo.
            ['Horloge météo · par défaut', 'clock-weather', [], 'Heure, température et ville.', $static, null, null],
            ['Horloge météo · complète', 'clock-weather', ['time_format' => 'H:i:s', 'show_conditions' => true, 'temperature_format' => '{value}°', 'color' => '#FFA500'], 'Heure avec secondes, conditions et ville, en orange.', $static, null, null],
            ['Horloge météo · sans ville', 'clock-weather', ['show_city' => false], 'Heure et température sans la ville.', $static, null, null],

            // Texte : trois dispositions, une couleur, un texte long qui se replie.
            ['Texte · centré', 'text', ['message' => 'BIENVENUE A TROYES'], 'Texte centré, retour à la ligne automatique.', PlaylistDisplayMode::Slide, PlaylistDirection::Left, 500],
            ['Texte · en haut', 'text', ['message' => 'EN HAUT', 'layout' => 'top'], 'Texte aligné en haut.', PlaylistDisplayMode::Slide, PlaylistDirection::Right, 500],
            ['Texte · en bas', 'text', ['message' => 'EN BAS', 'layout' => 'bottom', 'color' => '#FF00FF'], 'Texte aligné en bas, en magenta.', PlaylistDisplayMode::Slide, PlaylistDirection::Up, 500],
            ['Texte · long', 'text', ['message' => 'UN TEXTE LONG PASSE A LA LIGNE'], 'Texte plus long : il passe à la ligne et la taille diminue.', PlaylistDisplayMode::Slide, PlaylistDirection::Up, 1000],

            // Alertes : les trois niveaux et le clignotement.
            ['Alerte · information', 'alert', ['message' => 'INFORMATION', 'level' => 'info'], 'Niveau information.', $static, null, null],
            ['Alerte · avertissement', 'alert', ['message' => 'ATTENTION', 'level' => 'warning'], 'Niveau avertissement.', $static, null, null],
            ['Alerte · critique', 'alert', ['message' => "FERMETURE\nEXCEPTIONNELLE", 'level' => 'critical'], 'Niveau critique, message sur deux lignes. Envoyée en mode ALERT.', $static, null, null],
            ['Alerte · clignotante', 'alert', ['message' => 'URGENT', 'level' => 'critical', 'behavior' => 'blink'], 'Le clignotement sera appliqué par le renderer.', $static, null, null],

            // Image : cadre seul, sans fichier.
            ['Image · cadre', 'image', [], 'Cadre prêt pour une image du stockage (aucun fichier ici).', $static, null, null],
        ];
    }

    /**
     * Removes the previous demo: its playlist, its contents and what the display currently shows.
     */
    private function purge(Display $display): void
    {
        DisplayStream::query()->where('display_id', $display->id)->delete();

        $playlists = Playlist::query()
            ->where('name', self::PlaylistName)
            ->orWhereIn('name', self::LegacyPlaylists)
            ->get();

        foreach ($playlists as $playlist) {
            $playlist->items()->delete();
            DisplayPlaylist::query()->where('playlist_id', $playlist->id)->delete();
            $playlist->delete();
        }

        Content::query()
            ->where('name', 'like', self::Prefix.'%')
            ->orWhereIn('name', self::LegacyContents)
            ->get()
            ->each(function (Content $content): void {
                $content->elements()->delete();
                $content->delete();
            });
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function content(string $name, string $module, array $parameters, string $description): Content
    {
        $definition = app(ModuleRegistry::class)->get($module);

        $content = Content::query()->create([
            'name' => $name,
            'content_type' => $definition->contentType(),
            'description' => $description,
            'enabled' => true,
        ]);

        return app(ContentModuleSync::class)->sync($content, $module, $parameters);
    }
}
