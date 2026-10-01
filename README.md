# LED Panel API

API et backend Laravel destinés à piloter et administrer un panneau LED connecté à un Raspberry Pi. Laravel gère le métier, l’administration et le choix des contenus affichés ; le service Node.js sur le Raspberry reste responsable de la communication matérielle et du rendu sur la matrice.

Le projet est en phase de **mise en place de la base technique**. Les fonctionnalités métier LED (displays, playlists, contenus, WebSocket, etc.) seront ajoutées progressivement.

## Stack technique

Versions installées dans ce dépôt (voir `composer.lock` et `compose.yaml`) :

| Composant | Version |
|-----------|---------|
| Laravel | 13.33.0 |
| PHP (conteneur Sail) | 8.5 (`sail-8.5/app`) |
| Laravel Sail | 1.68.0 |
| Filament | 5.8.4 |
| Livewire | 4.4.6 |
| Laravel Boost | 2.10.0 |
| Laravel Sanctum | 4.3.3 |
| MySQL | 8.4 (image Docker) |
| Redis | Alpine (image Docker) |
| Mailpit | latest (`axllent/mailpit`) |
| Docker | Compose via Sail (`compose.yaml`) |

## Administration

L’administration de l’application est accessible à :

http://localhost/admin

La racine de l’application :

http://localhost/

redirige automatiquement vers l’administration.

L’**authentification web** est gérée exclusivement par **Filament**. La connexion se fait via :

http://localhost/admin/login

**Laravel Sanctum** reste installé pour l’authentification des futures API (`/api/*`) et ne constitue pas une seconde interface de connexion web.

### Entités métier

**Display** (`/admin/displays`) — panneau LED physique rattaché à un Raspberry Pi et à un utilisateur propriétaire. L’authentification WebSocket du Raspberry n’est **pas encore implémentée** (`token_hash` à venir).

**Content** (`/admin/contents`) — unité d’affichage réutilisable composée d’**éléments graphiques** (`ContentElement`).

**Playlist** (`/admin/playlists`) — séquence ordonnée de contenus (`PlaylistItem`). **DisplayPlaylist** lie un display à une playlist (dates, priorité, activation) ; la sélection automatique et l’envoi au Raspberry ne sont pas encore implémentés.

**Émetteurs autorisés** (`/admin/authorized-senders`) — systèmes externes (sites revendeurs, site de l’agence, domotique) qui poussent des commandes, alertes, relevés de consommation ou dessins pixel art par HTTP, chacun avec sa propre clé et ses propres autorisations. Endpoints, payloads et échantillonnage de la consommation : [`docs/api-senders.md`](docs/api-senders.md).

### Structure de navigation (prévue)

Le groupe **Administration** contient **Displays**, **Contenus** et **Playlists**.

```text
Administration
├── Displays (disponible)
├── Contenus (disponible)
├── Playlists (disponible)
└── Alertes (disponible)

Données
├── Événements
├── Commandes (disponible)
└── Historique

Système
├── Utilisateurs
├── Émetteurs (disponible)
└── Configuration
```

Conventions (groupes, libellés, ordre, icônes Heroicons) : [`docs/filament-navigation.md`](docs/filament-navigation.md) et `App\Support\Filament\ResourceNavigation`.

## Prérequis

- **Docker** (Docker Desktop ou moteur Docker compatible Compose v2) — exécution de l’application, MySQL, Redis et Mailpit via Sail
- **Git** — cloner et versionner le dépôt local
- **PHP 8.3+** et **Composer** — uniquement pour l’installation initiale des dépendances PHP sur l’hôte (`composer install`), avant d’utiliser `./vendor/bin/sail` pour tout le reste
- **Node.js** et **npm** — optionnels sur l’hôte ; nécessaires seulement si vous compilez les assets front (`npm run build`). Filament publie déjà des assets statiques pour l’admin.

PHP, MySQL et Redis **ne doivent pas** être installés sur la machine hôte pour le développement courant : ils tournent dans les conteneurs Sail.

Environnements testés en pratique : **macOS** et **Linux**. Sous **Windows**, utiliser WSL2 avec Docker est recommandé.

## Démarrage rapide

```bash
cp .env.example .env
composer install
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
```

- Racine (redirection) : http://localhost → `/admin`
- Filament : http://localhost/admin (port configurable via `APP_PORT` dans `.env`)
- Mailpit (UI) : http://localhost:8025

Créer un utilisateur administrateur Filament (local uniquement, ne pas committer de mot de passe) :

```bash
./vendor/bin/sail artisan make:filament-user
```

## Serveur WebSocket du panneau

Le Raspberry se connecte à Laravel en WebSocket (port `DISPLAY_WS_PORT`, défaut **8080**, chemin `/ws`). Deux services Docker dédiés démarrent avec `sail up -d` et redémarrent seuls (`restart: unless-stopped`) :

| Service | Rôle |
| --- | --- |
| `display-websocket` | `artisan display:websocket` : accepte les Raspberry et envoie les trames. Le processus garde le code en mémoire : `./vendor/bin/sail restart display-websocket` après une modification PHP. |
| `scheduler` | `artisan schedule:work` : tâches planifiées (purge quotidienne des événements de plus de 30 jours). |

```bash
./vendor/bin/sail up -d
./vendor/bin/sail logs -f display-websocket
```

Côté Pi, `LARAVEL_WS_URL` doit pointer vers `ws://<ip-du-mac>:8080/ws`. Si le Pi affiche `socket hang up` / `code 1006`, vérifier que le service `display-websocket` tourne (`sail ps`). Checklist complète (SSH, Cursor, dépannage) : README de `led-panel-node`.

Afficher un contenu sur un panneau :

```bash
./vendor/bin/sail artisan display:send <identifier> "<contenu>"                  # reste affiché jusqu'au prochain envoi
./vendor/bin/sail artisan display:send <identifier> "<contenu>" --duration=30    # temporaire : revient au contenu précédent
```

Depuis l'admin, l'action **Diffuser** (page ou liste d'un display, page ou liste d'un contenu) fait la même chose que `display:send`, avec une durée optionnelle ; **Effacer le panneau** (page d'un display) le remet au noir.

**Playlists :** l'action **Diffuser** existe aussi sur une playlist (et « Diffuser une playlist » sur un display). Les items défilent dans l'ordre, chacun pendant sa durée, en boucle ; les items désactivés ou dont le contenu est désactivé ou supprimé sont sautés, et le panneau est effacé si plus rien n'est jouable. Les contenus dynamiques (horloge, météo) se rafraîchissent pendant leur item. Une durée donnée à la playlist la rend temporaire, comme pour un contenu : à la fin, le panneau reprend ce qu'elle recouvrait, et une playlist interrompue par un contenu temporaire reprend sur l'item en cours. Les modes de transition (défilement, fondu, glissement) sont enregistrés mais pas encore joués : chaque item s'affiche d'un coup. **Playlists programmées :** les affectations d'un display (`DisplayPlaylist`, onglet Playlists du display) démarrent seules, sans commande. Parmi celles qui sont valables à l'instant (activées, dans leur plage de dates, playlist activée et jouable), la plus haute priorité gagne, et à égalité la plus récente. La plage de dates est suivie à la seconde : à son début la playlist démarre ou remplace une moins prioritaire, à sa fin le panneau passe à la suivante ou s'efface. Un affichage manuel (admin ou `display:send`) passe toujours par-dessus la playlist programmée et reste tant qu'on ne le retire pas ; avec « Effacer le panneau », ou à la fin d'un affichage temporaire, la playlist programmée reprend (depuis son premier item) sans écran noir intermédiaire.

Chaque display garde un **état voulu** (table `display_streams`) que le processus `display:websocket` maintient :

- sans `--duration`, le contenu reste affiché indéfiniment (le payload annonce 86400 s, la durée est informative côté Node) ;
- modifier un contenu (ou ses éléments) affiché met à jour tous les panneaux concernés en ~1 s, sans renvoyer de commande ; aucune trame n'est envoyée si le rendu n'a pas changé ;
- un contenu temporaire redonne la main au contenu qu'il recouvrait à la fin de sa durée, ou efface le panneau s'il n'y en avait pas ;
- désactiver ou supprimer le contenu affiché efface le panneau ;
- à la reconnexion du Raspberry, l'état voulu est renvoyé ;
- les contenus dynamiques (horloge, météo) se rafraîchissent selon `DynamicDisplayRefresh`.


## Note pour le dev

Le serveur WebSocket garde le code PHP en mémoire : après une modification du code (rendu, flux d'affichage, WebSocket…), le recharger avec :

```bash
./vendor/bin/sail restart display-websocket
```

Le Raspberry se reconnecte seul en quelques secondes et reçoit à nouveau le contenu affiché. Les changements de contenu faits dans l'admin n'ont pas besoin de ce redémarrage.

## Dépôt Git

Dépôt **local** pour l’instant : pas de remote GitHub configuré par défaut. Ne pas versionner `.env`, `vendor/`, `node_modules/` ni autres secrets (voir `.gitignore`).
