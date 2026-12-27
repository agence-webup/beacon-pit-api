# Beacon Pit API

API et backend Laravel destinés à piloter et administrer un panneau LED connecté à un Raspberry Pi. Laravel gère le métier, l’administration et le choix des contenus affichés ; le service Node.js sur le Raspberry reste responsable de la communication matérielle et du rendu sur la matrice.

Le projet est fonctionnel de bout en bout : administration Filament, serveur WebSocket, playlists, contenus dynamiques, alertes et API d'ingestion pour les systèmes externes. Chaque affichage est gardé dans un historique et peut être rejoué.

## CI/CD : choix techniques et exécution

Cette section résume la chaîne d'intégration et de déploiement continus du dépôt. Le détail (diagnostic, plans de sécurité, de sauvegarde et de mises à jour, KPI) est dans la documentation CI/CD remise avec le projet.

### Chaîne

| Fichier | Rôle |
|---|---|
| `.github/workflows/ci.yml` | À chaque push sur `main`, chaque pull request, chaque jour à 6 h, à la demande (`workflow_dispatch`) et appelé par `docker-release.yml` : job `test` (MySQL 8.4, PHP 8.5, build des assets, `pint --test`, `php artisan test` avec couverture, **rapport de tests** dans le résumé du run), job `sonar` (analyse SonarQube Cloud avec la couverture), job `dockerfile` (hadolint), job `secrets` (gitleaks sur tout l'historique), job `e2e` (test de bout en bout avec le vrai client Node, exécution planifiée et manuelle), job `audit` (`composer audit --locked`, `npm audit --audit-level=high`, non bloquant sauf lors de l'exécution planifiée, qui ouvre alors une issue) et job `dependabot-automerge` (fusionne les PR groupées de Dependabot et les mises à jour mineures ou correctives des dépendances Composer indirectes quand les tests sont verts, puis relance la CI sur `main`) |
| `.github/workflows/docker-release.yml` | Sur tag `release-*` : rejoue toute la CI (`ci.yml`), construit l'image, la scanne avec Trivy (échec sur une vulnérabilité HIGH ou CRITICAL corrigeable) puis la publie sur AWS ECR (étiquettes `release-N` et SHA du commit) |
| `.github/workflows/metrics.yml` | Chaque jour à 8 h et à la demande : monitoring du pipeline et des quatre métriques DORA (`scripts/ci-metrics.py`), tableau de bord HTML et tendance sur 12 semaines en artefact, résumé du run, **alerte** par issue `ci-metrics` si un seuil est franchi |
| `.github/workflows/backup-restore-test.yml` | Le 1er de chaque mois et à la demande : sauvegarde, destruction, restauration et vérification table par table sur MySQL 8.4 (`scripts/backup.sh`, `scripts/restore.sh`) ; issue `backup-restore` en cas d'échec |
| `sonar-project.properties` / `.hadolint.yaml` / `.gitleaks.toml` | Réglages de l'analyse SonarQube Cloud, du lint du Dockerfile et du scan de secrets |
| `scripts/backup.sh` / `scripts/restore.sh` / [`docs/RUNBOOK.md`](docs/RUNBOOK.md) | Sauvegarde et restauration (MySQL + volume `storage`), procédure de reprise et risques de mise en production |
| `.github/dependabot.yml` | Mises à jour quotidiennes de Composer et npm, hebdomadaires des actions GitHub, regroupées par écosystème (mineures et correctifs ensemble, groupe dédié aux correctifs de sécurité, majeures séparées et manuelles) |
| `Dockerfile` | Image de production multi-étapes (Composer, assets Node, FrankenPHP/PHP 8.5), exécutée par `www-data` |
| `compose.yaml` / `compose.prod.yaml` | Développement (Sail) et production durcie : deux fichiers volontairement séparés |

### Choix techniques

- **Job d'audit séparé du job de test** : une faille publiée ne masque pas le résultat des tests.
- **Exécution planifiée quotidienne** : détecte une faille de dépendance apparue sans changement de code.
- **Permissions `contents: read` par défaut** : principe du moindre privilège ; un job qui a besoin de plus le demande lui-même (`issues: write` pour l'audit, `contents` et `pull-requests: write` pour la fusion Dependabot).
- **`composer audit --locked`** : audite `composer.lock` sans rien installer ; `package-lock.json` est versionné pour que l'audit npm soit reproductible.
- **Dependabot regroupé et fusionné par la CI** : une seule PR par écosystème évite les conflits sur les fichiers de verrouillage ; les PR groupées Composer et npm sont fusionnées quand `test` est vert, comme les mises à jour mineures ou correctives des dépendances Composer indirectes (celles de Filament ou Laravel, que Dependabot propose une par une) ; les majeures et les actions GitHub restent manuelles.
- **Audit non bloquant sur push et PR, bloquant sur l'exécution planifiée** (compromis assumé) : un avis de sécurité publié sur un paquet tiers ne dépend pas du changement testé. Le rendre bloquant sur chaque push ou PR mettrait au rouge des PR sans rapport (correctif de texte, Dependabot lui-même) et bloquerait aussi le correctif de la faille, alors que la correction vient d'une mise à jour de dépendance. Le job reste visible en rouge sur la PR (il n'est pas masqué), et l'exécution planifiée quotidienne, elle, échoue et ouvre une issue `ci-audit` suivie jusqu'à la correction (Dependabot propose le correctif, fusionné après tests). Le risque résiduel : fusionner du code pendant qu'une faille connue est ouverte ; il est borné par l'issue et par le scan Trivy, bloquant, avant toute publication d'image.
- **Relance de la CI après la fusion automatique** : une fusion faite avec le `GITHUB_TOKEN` ne déclenche aucun workflow `push` sur `main` (protection de GitHub contre les boucles), donc le commit de fusion ne serait jamais testé sur `main`. `workflow_dispatch` est l'exception documentée : après la fusion, le job lance `gh workflow run ci.yml --ref main`, avec la permission `actions: write` sur ce seul job. Alternative écartée : un jeton personnel (PAT) ou une GitHub App pour fusionner, qui déclencherait le `push` mais ajouterait un secret à gérer et à renouveler.
- **Rapport de tests sans permission supplémentaire** : `scripts/junit-summary.py` lit `junit.xml` et écrit dans le résumé du job (totaux, tests en échec avec leur message, tests les plus lents). Les actions de rapport qui créent un *check run* demandent `checks: write`, inutile ici.
- **Scan de secrets avec la CLI gitleaks** (image officielle épinglée par empreinte) : `gitleaks-action` demande une licence payante pour un dépôt d'organisation. Le scan couvre tout l'historique (`fetch-depth: 0`) et bloque ; `.gitleaks.toml` n'autorise que le nonce d'exemple de la RFC 6455 utilisé par les tests.
- **Image multi-étapes, sans root** : les outils de build n'arrivent pas dans l'image finale.
- **FrankenPHP** : un seul conteneur sert l'application et le TLS (Caddy), sans Nginx, PHP-FPM ni certbot.
- **Production durcie** : système de fichiers en lecture seule, `cap_drop: ALL`, `no-new-privileges`, healthchecks, réseau `data` interne, mots de passe obligatoires, ports 80 et 443 seulement.

### Exécuter la chaîne en local

```bash
./vendor/bin/sail bin pint --test                       # style (job test)
./vendor/bin/sail artisan test                          # tests PHPUnit
./vendor/bin/sail composer audit --locked               # audit Composer (job audit)
npm audit --audit-level=high                            # audit npm (job audit)
./scripts/e2e-node-client.sh                            # test de bout en bout avec le client Node
docker build -t beaconpit-api:local .                   # image de production (lancée par compose.prod.yaml par défaut)
hadolint Dockerfile                                     # lint du Dockerfile (job dockerfile)
docker run --rm -v "$PWD:/repo" ghcr.io/gitleaks/gitleaks:v8.30.1 git /repo --config /repo/.gitleaks.toml --redact   # secrets
GH_TOKEN=$(gh auth token) python3 scripts/ci-metrics.py --repo agence-webup/beacon-pit-api --out-dir metrics       # monitoring
```

Pour déclencher la publication d'image : `git tag release-N && git push origin release-N` (secrets AWS requis côté dépôt).

### Limites connues

Pas de déploiement automatisé de l'API sur le serveur (porté par le DevOps : la chaîne s'arrête à l'image publiée sur ECR ; le déploiement et le retour arrière se font par tag, voir [`docs/RUNBOOK.md`](docs/RUNBOOK.md)). La sauvegarde est scriptée et testée chaque mois en CI, mais sa planification sur le serveur (cron et copie S3) reste à poser par le DevOps. Les clés AWS de `docker-release.yml` sont des clés longue durée : passer à OIDC (rôle IAM assumé par GitHub) est recommandé. Le test de bout en bout en CI attend la clé de déploiement du dépôt du client Node (voir « Tests »).

## Qualité, monitoring et métriques DORA

### Qualité du code : SonarQube Cloud

Le job `sonar` de `ci.yml` envoie le code et la couverture des tests (`coverage.xml`, produit par le job `test` avec PCOV, et `junit.xml`) à SonarQube Cloud, gratuit pour un dépôt public. SonarQube calcule la *quality gate* : bugs, vulnérabilités, *security hotspots*, code dupliqué, *code smells* et couverture, en distinguant le **nouveau code** (celui de la pull request) de l'existant. Avec `sonar.qualitygate.wait=true`, le job `sonar` échoue quand la quality gate échoue, ce qui bloque la pull request. Choix : SonarQube plutôt que PHPStan seul, parce qu'il suit la dette dans le temps et donne un tableau de bord lisible par l'équipe ; l'analyse passe par la CI (et non par l'analyse automatique de SonarQube Cloud) pour disposer de la couverture.

Tableau de bord : [sonarcloud.io/project/overview?id=mathisgaut_beacon-pit-api](https://sonarcloud.io/project/overview?id=mathisgaut_beacon-pit-api) (organisation `mathisgaut-beaconpit`, projet public).

L'organisation SonarQube Cloud a été créée à la main, sans lien avec l'organisation GitHub `agence-webup` (ce lien demande un propriétaire de l'organisation GitHub). Conséquence : pas de commentaire SonarQube sur les pull requests ; le résultat se lit dans le job `sonar` et sur le tableau de bord. Pour lier plus tard : un propriétaire de `agence-webup` installe l'application SonarQube Cloud sur ce dépôt et importe le projet.

Renouveler le jeton : **My Account > Security** sur SonarQube Cloud, puis mettre à jour le secret `SONAR_TOKEN` du dépôt (Settings > Secrets and variables > Actions).

Tant que le secret n'existe pas, le job `sonar` passe au vert avec une notice « analyse ignorée » ; il ne tourne pas non plus sur l'exécution planifiée, sur un tag, ni sur les pull requests de Dependabot (qui ne reçoivent pas les secrets).

### Sécurité de l'image

- **hadolint** (job `dockerfile` de `ci.yml`) vérifie le `Dockerfile` à chaque push : les avertissements et erreurs bloquent, `.hadolint.yaml` justifie la seule règle ignorée.
- **Trivy** (`docker-release.yml`) scanne l'image construite avant tout envoi vers ECR : une vulnérabilité `HIGH` ou `CRITICAL` qui a un correctif bloque la publication (`ignore-unfixed` : une faille sans correctif ne bloquerait que sans solution). Corriger en reconstruisant sur une image de base à jour ou en mettant à jour le paquet, puis reposer le tag.
- Le tag `release-*` **rejoue toute la CI** avant la construction : on ne publie jamais une image dont les tests n'ont pas tourné sur ce commit précis.

### Monitoring du pipeline et métriques DORA

**Source** : l'API REST de GitHub Actions (runs de `ci.yml` et de `docker-release.yml`, jobs de chaque run, tags `release-*`, comparaison des commits entre deux tags), lue par `scripts/ci-metrics.py` (Python, bibliothèque standard uniquement) avec le `GITHUB_TOKEN` en lecture seule (`actions: read`, `contents: read`). **Installation** : aucune, le script tourne sur le runner. **Configuration** : `.github/workflows/metrics.yml`, chaque jour à 8 h UTC (après la CI de 6 h) et à la demande (Actions > Metrics > *Run workflow*). Chaque exécution produit :

- le **résumé du run** : DORA et KPI sur 30 et 90 jours, échecs par déclencheur et par job, releases, tableau des 12 dernières semaines ;
- l'artefact `metrics-<n>` (gardé 90 jours) : **`dashboard.html`**, un tableau de bord autonome (un seul fichier, graphiques SVG, sans script ni CDN, à ouvrir dans un navigateur) qui montre les **erreurs** (runs rouges par semaine, échecs par job et par semaine), les **durées** (médiane d'un run vert par semaine), les **fréquences** (runs et déploiements par semaine), les **tendances** sur 12 semaines (taux de réussite avec le seuil d'alerte), les quatre DORA, les incidents de `main` avec leur durée et les releases ; `metrics.json` (mêmes chiffres et séries hebdomadaires, réutilisables par Grafana ou un tableur) ; `metrics.md` ; `alert.json`.

**Alerte** (job `alert` de `metrics.yml`, seul job avec `issues: write`) : une issue étiquetée `ci-metrics` est ouverte (ou commentée si elle existe) quand

- le taux de réussite de la CI sur 7 jours passe sous `ALERT_MIN_SUCCESS_RATE` (80 %),
- ou un job reste rouge sur `main` plus de `ALERT_MAX_RED_HOURS` (24 h) ;

elle est fermée automatiquement par la première exécution où tout est revenu sous les seuils. Les deux seuils sont des variables d'environnement en tête de `metrics.yml`. Le passage d'hebdomadaire à quotidien vient de là : une alerte « rouge depuis plus de 24 h » vérifiée une fois par semaine arriverait jusqu'à six jours trop tard.

En local, avec le même résultat :

```bash
GH_TOKEN=$(gh auth token) python3 scripts/ci-metrics.py --repo agence-webup/beacon-pit-api --out-dir metrics
open metrics/dashboard.html
```

Les métriques DORA (DevOps Research and Assessment, Google) mesurent la performance de livraison avec deux indicateurs de **vitesse** et deux de **stabilité**. Définitions retenues ici, sur des fenêtres de 30 et 90 jours :

| Métrique | Ce qu'elle mesure | Calcul dans ce dépôt |
|---|---|---|
| Fréquence de déploiement | Vitesse : à quel rythme on livre | Runs réussis de `docker-release.yml` (image `release-*` publiée sur ECR), par semaine |
| Lead time for changes | Vitesse : délai entre un commit et sa mise en production | Pour chaque commit livré par une release (comparaison avec le tag précédent) : date du commit → fin du run de publication. Médiane par commit, et médiane du plus vieux commit de chaque release |
| Change failure rate | Stabilité : part des livraisons qui causent un problème | Release dont le pipeline a échoué, ou suivie en moins de 48 h d'une autre release contenant un commit `fix`, `hotfix` ou `revert` |
| Time to restore (MTTR) | Stabilité : temps pour revenir à un état sain | Sur `main` (push, exécution planifiée et relance après fusion) : pour chaque job, durée entre son premier run rouge et le run suivant où il est vert de nouveau |

Indicateurs du pipeline (KPI) : nombre de runs, taux de réussite (hors annulés), durée médiane et p90 d'un run vert, échecs par déclencheur (push, pull request, planifié) et **par job**, ce qui fait ressortir les échecs récurrents (un job peut échouer alors que le run reste vert : c'est le cas de l'audit hors exécution planifiée). Une section « Still red on main » liste les jobs encore en échec.

Lecture au 21/12/2026 (90 jours, 102 runs) : 2 déploiements (`release-1` le 12/11, `release-2` le 23/11), soit 0,16 par semaine, niveau « bas » de l'échelle DORA, logique pour une application pas encore en production ; *lead time* médian de 7,4 jours (les commits attendent la release suivante) ; *change failure rate* de 0 % sur 2 releases, donc non significatif ; *time to restore* médian de 3,9 jours sur 7 incidents de `main`, presque tous sur le job `audit` (dont ceux des 27/11, 30/11 et 03/12, rétablis en 2 h, 18,5 h et 3,2 jours) ; taux de réussite hebdomadaire de la CI passé de 0–37 % (semaines du 12/10 au 09/11, audit en échec permanent) à 76–100 % depuis la mi-novembre, avec une rechute à 60 % la semaine du 14/12 (audit). L'alerte se déclenche donc au 21/12. Le job `test` n'a plus échoué depuis la semaine du 09/11 : l'instabilité vient des avis de sécurité, d'où l'intérêt de Dependabot et de l'issue `ci-audit`.

Limites : le « déploiement » mesuré est la publication de l'image, pas sa mise en route sur le serveur (faite à la main par le DevOps) ; avec peu de releases, une seule release fait bouger tous les chiffres, d'où l'intérêt de la tendance plutôt que de la valeur ; la première release n'a pas de référence pour le lead time ; le change failure rate repose sur une convention de messages de commit ; le MTTR mesure le rétablissement de la CI, pas celui de la production, faute de supervision de production branchée sur GitHub.

### Supervision de l'application

Ce qui existe déjà, sans outil supplémentaire :

- **Healthchecks Docker** (`compose.prod.yaml`) : `web` (serveur Caddy), `websocket` et `reverb` (le port accepte une connexion), `mysql` et `redis` (ping authentifié). `docker compose -f compose.prod.yaml ps` affiche l'état `healthy` / `unhealthy` de chaque service ; `restart: unless-stopped` relance un conteneur arrêté.
- **Route `/up`** (Laravel) : répond `200` si l'application démarre, `500` sinon. C'est l'URL à donner à une sonde externe (UptimeRobot, Better Stack, ou le monitoring de l'hébergeur) sur `https://<APP_DOMAIN>/up`, avec alerte par mail : à brancher par le DevOps une fois le domaine de production connu.
- **Journaux** : Laravel écrit dans `storage/logs/laravel-AAAA-MM-JJ.log` (`LOG_STACK=daily`, niveau `warning` en production), dans le volume `storage`. `docker compose -f compose.prod.yaml logs -f --tail=200 web websocket reverb scheduler` montre la sortie des conteneurs ; `docker compose -f compose.prod.yaml exec web sh -c 'tail -f storage/logs/laravel-$(date +%F).log'` le journal applicatif.
- **Supervision métier des panneaux** : chaque Raspberry envoie son état toutes les minutes ; le tableau de bord de l'admin signale un panneau hors ligne, un rapport de plus de 5 minutes et la dernière erreur (voir « Suivi du Raspberry »). Le journal des actions trace les opérations des administrateurs.

Étape suivante recommandée quand la production sera en place : sonde externe sur `/up` et sur `wss://<APP_DOMAIN>/ws`, centralisation des journaux (Loki/Grafana ou CloudWatch, l'image étant déjà sur AWS) et alerte sur les erreurs `ERROR` du journal.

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

L'API (`/api/*`) n'authentifie que les **émetteurs** (clé Bearer, voir plus bas) : aucun jeton personnel d'utilisateur n'existe (Laravel Sanctum a été retiré).

### Entités métier

**Display** (`/admin/displays`) — panneau LED physique rattaché à un Raspberry Pi et à un utilisateur propriétaire. Le Raspberry s'authentifie en WebSocket avec l'`identifier` du display et un token, généré à la création du display ou depuis le bloc « Connexion » de son édition (bouton « Générer un token », affiché une seule fois dans une popup, seul son hash SHA-256 et ses 6 premiers caractères sont stockés pour le reconnaître dans les tableaux). Un display a aussi une **luminosité** (0–100 %) et un **mode nuit** (plage horaire et luminosité dédiées, `0` éteint le panneau) ; Laravel envoie la valeur voulue au Raspberry à chaque changement et à chaque reconnexion.

**Content** (`/admin/contents`) — unité d’affichage réutilisable composée d’**éléments graphiques** (`ContentElement` : texte, icône, rectangle, ligne, pixel, image, pixel art, groupe). Un contenu peut être créé à partir d'un **module** prêt à l'emploi (date et heure, météo OpenWeather, météo + horloge, texte, image, pixel art, alerte, commandes, domotique, image ; le module « Calendrier d’événements » attend une source de calendrier) ; l'aperçu du panneau s'affiche dans l'admin.

**Playlist** (`/admin/playlists`) — séquence ordonnée de contenus (`PlaylistItem`). **DisplayPlaylist** lie un display à une playlist (dates, priorité, activation) ; la playlist valable la plus prioritaire démarre seule (voir plus bas).

**Émetteurs autorisés** (`/admin/authorized-senders`) — systèmes externes (sites revendeurs, site de l’agence, domotique) qui poussent des commandes, alertes, relevés de consommation ou dessins pixel art par HTTP, chacun avec sa propre clé et ses propres autorisations. Ce qu'un système externe doit envoyer sur chaque route : [`docs/api-reference.md`](docs/api-reference.md) (partie 1, avec [`docs/openapi.yaml`](docs/openapi.yaml) pour les outils) ; exploitation, clés et échantillonnage de la consommation : même fichier, partie 2 ; protocole du panneau : [`docs/websocket-protocol.md`](docs/websocket-protocol.md). Index : [`docs/README.md`](docs/README.md).

### Navigation de l'admin

```text
Administration : Displays, Contenus, Playlists, Alertes (badge des alertes actives)
Données        : Commandes, Historique
Système        : Utilisateurs*, Émetteurs*, Journal des actions*, Configuration*
```

\* réservé aux administrateurs (voir « Utilisateurs et droits »).

Le tableau de bord affiche l'état des displays, les displays hors ligne, les **alertes actives** (résolubles depuis la page, bloc masqué quand il n'y en a pas), des statistiques, la **disponibilité de chaque panneau** sur 24 h ou 7 jours (reconstruite depuis les événements de connexion ; un panneau silencieux sans déconnexion journalisée compte comme hors ligne), l'**électricité et la domotique** (puissance actuelle, consommation du jour, température et humidité moyennes, courbe par lieu sur 24 h, 7 j ou 30 j ; blocs masqués tant qu'aucun relevé n'a été reçu) et l'activité récente. La page **Journal des diffusions** (Données) liste tout ce qui s'est passé sur les panneaux : diffusions (avec la transition utilisée), fins, effacements, alertes, erreurs, connexions et déconnexions du Raspberry. Une diffusion ou une alerte a un bouton « Voir l'image » qui ouvre l'Historique sur l'entrée correspondante (où on peut la rejouer) ; le lien disparaît quand l'historique a purgé l'entrée. Lecture seule, filtres par panneau, type et période, badge du nombre d'erreurs des dernières 24 h ; conservation `DISPLAY_EVENT_RETENTION_DAYS` (30 jours, réglable dans Configuration). L'activité récente du tableau de bord en est un extrait (sans les connexions). À ne pas confondre avec l'**Historique** (images exactes, rejouables) ni avec le module « Calendrier d'événements ».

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
# Démo : base neuve + compte de démonstration, un panneau et une playlist (développement uniquement)
# ./vendor/bin/sail artisan migrate:fresh --seed
```

**Migrations.** Il n'y a que des migrations de création de table, une par table (`database/migrations`). Tant que l'application n'est pas en production, un changement de schéma se fait **dans la migration de création** concernée, puis `migrate:fresh` ; une base créée avant un tel changement doit être refaite. Après le premier déploiement, repasser aux migrations d'altération.

- Racine (redirection) : http://localhost → `/admin`
- Filament : http://localhost/admin (port configurable via `APP_PORT` dans `.env`)
- Mailpit (UI) : http://localhost:8025

Créer le premier administrateur (le mot de passe est demandé, sans l'afficher ; ne pas le committer) :

```bash
./vendor/bin/sail artisan user:create "Prénom Nom" admin@exemple.fr --admin
```

Les autres comptes se créent ensuite depuis l'admin (Système → Utilisateurs). `make:filament-user` ne donne pas de droits d'administrateur : à éviter.

### Connecter un panneau

1. Admin → **Displays** → créer le display (son `identifier`, ex. `panel-64x32`).
2. Page d'édition du display → bloc **Connexion** → **Générer un token** (ou le token affiché à la création). Il n'est affiché qu'une fois : le copier.
3. Le coller dans le `.env` **du Raspberry** (`DISPLAY_IDENTIFIER`, `DISPLAY_TOKEN`, `LARAVEL_WS_URL=ws://<ip-du-mac>:8080/ws`), en SSH avec `nano ~/beaconpit-node/.env`. Pas-à-pas complet (SSH, copie du projet, `.env`, service) : [`beacon-pit-node/README.md`](../beacon-pit-node/README.md#installation-sur-le-raspberry-une-seule-fois).

Cette clé est propre à un panneau. Les clés des systèmes externes (revendeurs, domotique…) sont d'une autre nature : voir [`docs/api-reference.md`](docs/api-reference.md).

## Serveur WebSocket du panneau

Le Raspberry se connecte à Laravel en WebSocket (port `DISPLAY_WS_PORT`, défaut **8080**, chemin `/ws`). Deux services Docker dédiés démarrent avec `sail up -d` et redémarrent seuls (`restart: unless-stopped`) :

| Service | Rôle |
| --- | --- |
| `display-websocket` | `artisan display:websocket` : accepte les Raspberry et envoie les trames. Le processus garde le code en mémoire : `./vendor/bin/sail restart display-websocket` après une modification PHP. |
| `scheduler` | `artisan schedule:work` : tâches planifiées (purge quotidienne du journal des diffusions, de l'historique, des alertes résolues et des relevés ; purge **horaire** des trames d'affichage `display_frames` : traitées depuis plus d'1 h, ou en attente depuis plus d'1 jour). |

```bash
./vendor/bin/sail up -d
./vendor/bin/sail logs -f display-websocket
```

**En production, le WebSocket doit passer en TLS** : le jeton du display circule dans le message `hello`. Mettre un reverse proxy devant (exemple Caddy, certificat automatique : [`deploy/Caddyfile`](deploy/Caddyfile)), ne pas publier le port 8080 sur Internet, et configurer le Pi avec `LARAVEL_WS_URL=wss://<domaine>/ws`. Le client Node refuse `ws://` quand `NODE_ENV=production`.

Côté Pi (développement), `LARAVEL_WS_URL` doit pointer vers `ws://<ip-du-mac>:8080/ws`. Si le Pi affiche `socket hang up` / `code 1006`, vérifier que le service `display-websocket` tourne (`sail ps`). Checklist complète (SSH, Cursor, dépannage) : README de `beaconpit-node`.

## Compteurs du menu en temps réel (Laravel Reverb)

Les compteurs du menu (**Alertes**, **Journal des diffusions**) se mettent à jour sans recharger la page. Quand une alerte est créée, résolue ou supprimée, ou qu'une erreur de panneau est enregistrée, un observer (`NavigationBadgeObserver`) diffuse l'événement `NavigationBadgesChanged` sur le canal privé `admin.navigation` de **Laravel Reverb** (service Docker `reverb`, port **8081** en développement). Il ne contient aucune donnée : la page demande ensuite les compteurs à `/admin/navigation-badges`, filtrés selon ce que l'utilisateur peut voir. À la reconnexion de la page, elle se remet à jour seule. Reverb ne sert **qu'à l'admin** : les panneaux gardent le serveur `display:websocket`.

- Si Reverb est arrêté, rien ne casse (l'échec est journalisé en avertissement) ; le menu se met à jour au prochain chargement de page.
- Les erreurs du journal sortent du compteur au bout de 24 h sans événement : le menu se corrige alors au prochain chargement.
- `BROADCAST_CONNECTION=reverb` active la fonction (sinon, aucun script chargé, comportement d'avant). Après un changement de `.env` : `./vendor/bin/sail restart reverb`.
- Les `REVERB_APP_*` se génèrent (`openssl rand -hex 16`) ; `REVERB_HOST`/`REVERB_PORT` sont l'adresse où Laravel publie (réseau privé), `REVERB_CLIENT_*` celle où le navigateur se connecte. En production, Caddy relaie `wss://<domaine>/app` vers le service `reverb` (port 443, aucun port publié) et la politique CSP n'a rien à ajouter ; en développement, elle autorise `ws://localhost:8081`.
- Le client (`resources/js/admin-live.js`) est compilé par Vite : `npm run build` après modification.

Pour afficher un contenu, utiliser l'admin : l'action **Diffuser** (page ou liste d'un display, page ou liste d'un contenu) (avec une durée optionnelle ; équivalent de `display:send`, voir « Note pour le dev ») ; **Effacer le panneau** (page d'un display) le remet au noir.

**Playlists :** l'action **Diffuser** existe aussi sur une playlist (et « Diffuser une playlist » sur un display). Les items défilent dans l'ordre, chacun pendant sa durée, en boucle ; les items désactivés ou dont le contenu est désactivé ou supprimé sont sautés, et le panneau est effacé si plus rien n'est jouable. Les contenus dynamiques (horloge, météo) se rafraîchissent pendant leur item. Une durée donnée à la playlist la rend temporaire, comme pour un contenu : à la fin, le panneau reprend ce qu'elle recouvrait, et une playlist interrompue par un contenu temporaire reprend sur l'item en cours. Chaque item entre avec sa **transition** : *Statique* (d'un coup), *Fondu* ou *Glissement* (direction au choix, gauche par défaut). Sa durée se règle en millisecondes, de 150 à 2000 ms (vide = 500 ms). C'est le Raspberry qui anime (voir ci-dessous). **Playlists programmées :** les affectations d'un display (`DisplayPlaylist`, onglet Playlists du display) démarrent seules, sans commande. Parmi celles qui sont valables à l'instant (activées, dans leur plage de dates, playlist activée et jouable), la plus haute priorité gagne, et à égalité la plus récente. La plage de dates est suivie à la seconde : à son début la playlist démarre ou remplace une moins prioritaire, à sa fin le panneau passe à la suivante ou s'efface. Un affichage manuel (admin ou `display:send`) passe toujours par-dessus la playlist programmée et reste tant qu'on ne le retire pas ; avec « Effacer le panneau », ou à la fin d'un affichage temporaire, la playlist programmée reprend (depuis son premier item) sans écran noir intermédiaire.

Chaque display garde un **état voulu** (table `display_streams`) que le processus `display:websocket` maintient :

- sans `--duration`, le contenu reste affiché indéfiniment (le payload annonce 86400 s, la durée est informative côté Node) ;
- modifier un contenu (ou ses éléments) affiché met à jour tous les panneaux concernés en ~1 s, sans renvoyer de commande ; aucune trame n'est envoyée si le rendu n'a pas changé ;
- un contenu temporaire redonne la main au contenu qu'il recouvrait à la fin de sa durée, ou efface le panneau s'il n'y en avait pas ;
- désactiver ou supprimer le contenu affiché efface le panneau ;
- à la reconnexion du Raspberry, l'état voulu est renvoyé ;
- les contenus dynamiques (horloge, météo) se rafraîchissent selon `DynamicDisplayRefresh`. Un rafraîchissement qui donne la **même image** que la dernière envoyée n'est ni mis en file, ni stocké, ni envoyé au panneau (une horloge `H:i` n'envoie qu'une trame par minute).


### Utilisateurs et droits

Deux rôles. Un **administrateur** gère les comptes (Système → Utilisateurs), les clés des émetteurs (Système → Émetteurs) et la Configuration. Un **utilisateur** gère les displays, les contenus, les playlists, les alertes, l'historique, et son propre profil (menu en haut à droite : nom, e-mail, mot de passe). **Tout est partagé** : l'application est un outil interne, chaque utilisateur voit et pilote tous les displays (le champ « créé par » d'un display ne sert qu'à mémoire).

- **Création de compte : uniquement par un administrateur.** Il n'y a pas d'inscription publique ni de lien « mot de passe oublié » : un administrateur crée le compte et réinitialise un mot de passe depuis la fiche de l'utilisateur.
- **Mot de passe :** 12 caractères minimum, avec des lettres et des chiffres, saisi deux fois. Laissé vide à la modification, il reste inchangé. **Premier accès :** l'administrateur crée le compte avec un mot de passe provisoire ; l'utilisateur se connecte, ouvre son profil (menu en haut à droite) et choisit le sien en saisissant l'ancien. Changer son e-mail demande aussi le mot de passe actuel.
- **Compte actif :** désactiver un compte l'empêche de se connecter et coupe ses sessions ouvertes à la requête suivante, sans rien supprimer.
- **Garde-fous :** on ne peut pas modifier ses propres droits ni se désactiver ou se supprimer soi-même depuis l'admin ; le **dernier administrateur actif** ne peut être ni rétrogradé, ni désactivé, ni supprimé (même en ligne de commande) ; supprimer un compte ne supprime pas les displays qu'il a créés.
- **Connexion :** limitée en nombre d'essais par minute (protection intégrée de Filament).
- **Commandes :** `sail artisan user:create <nom> <email> [--admin]` crée un compte ; `sail artisan user:admin <email> [--revoke]` donne ou retire le rôle d'administrateur. Lors de la mise à jour, le tout premier compte existant devient administrateur.

### Langues

L'admin et les panneaux parlent **français (par défaut), anglais, espagnol, allemand et italien** (`App\Support\Locale`). Le français est aussi la langue de repli : un texte ou une traduction qui manque s'affiche en français.

- **Langue de l'admin** : propre à chaque utilisateur (`users.locale`). Elle se change depuis le **menu de l'avatar** (une entrée par langue, un clic, retour sur la page où l'on était) ou depuis le profil ; un administrateur peut aussi la fixer sur la fiche d'un utilisateur. Elle s'applique à l'interface, aux dates (l'allemand écrit `jj.mm.aaaa`, les autres `jj/mm/aaaa`) et aux e-mails envoyés à l'utilisateur. La page de connexion, où personne n'est encore identifié, reste en français.
- **Langue d'un panneau** : propre à chaque display (`displays.locale`, champ « Langue des textes du panneau », rappelée sur sa fiche). Laravel dessine tout lui-même : le Raspberry ne reçoit que des pixels, donc **le protocole WebSocket ne change pas** et le client Node n'a rien à savoir de la langue. Un contenu diffusé (à la main, par une playlist ou en alerte) est dessiné dans la langue du panneau qui le reçoit ; l'historique garde l'image réellement envoyée.
- **Textes écrits par langue** : le module **Texte** a un onglet par langue. Le français est obligatoire ; les autres sont facultatifs, avec la même limite (40 caractères), et un panneau dont la langue est laissée vide affiche le français. Dans `settings.parameters`, le texte est stocké `{"fr": "…", "en": "…"}`, ou en simple chaîne tant que seul le français est écrit : les contenus existants n'ont pas changé.
- **Ce qui suit la langue du panneau** : les éléments enregistrés d'un contenu restent ceux du français ; dans une autre langue, le module est redessiné à l'envoi. D'où les conditions météo traduites (`lang/{fr,en,es,de,it}/weather.php`, en majuscules sans accent, 10 lettres au plus), l'unité du module Commandes (`CMD`, `ORD`, `PED`, `BEST`) et le format de la date.
- **Police** : elle n'a pas d'accents. L'allemand écrit ä, ö, ü et ß en `AE`, `OE`, `UE` et `SS` ; les autres langues perdent l'accent (`ñ` devient `N`). Elle dessine aussi `" _ ; < > & @ # * = [ ]` (les guillemets « » deviennent `<<` et `>>`). Sous les champs de texte du panneau (modules Texte et Alerte), un message nomme les caractères saisis qu'elle ne sait pas dessiner (`{ } | \ ~ ^ $`) ; il n'empêche pas l'enregistrement.

**Ajouter ou modifier un texte de l'interface** :

1. Écrire le texte français dans `__('Texte français')` : **le texte français est sa propre clé**, il n'y a pas de fichier `lang/fr`. Les valeurs variables sont des paramètres (`__('Supprimer :name ?', ['name' => $nom])`), jamais une concaténation : une phrase, une clé.
2. Ajouter la traduction dans `lang/en.json`, `lang/es.json`, `lang/de.json` et `lang/it.json`. `TranslationCoverageTest` échoue si une clé du code manque dans une langue ou y perd un paramètre `:nom`.
3. Pas de `__()` dans une constante, une propriété statique ou un attribut PHP : ils sont évalués au démarrage, avant que la langue de l'utilisateur soit connue. Utiliser une méthode (`getNavigationLabel()`, `labels()`…).
4. Un paramètre de module écrit par langue : implémenter `HasTranslatableParameters` et marquer le champ `'translatable' => true` dans `filamentFields()`. Un champ dessiné sur le panneau : `'drawn' => true` (il déclenche l'avertissement des caractères).
5. Tout rendu fait pour un panneau passe par `Locale::using($langue, fn () => …)`, qui remet la langue d'avant : le serveur WebSocket et le planificateur tournent des jours, une langue oubliée contaminerait le travail suivant.

**Limites connues** (voir aussi « Reste à faire ») :

- Les **widgets texte des compositions** ne sont pas encore écrits par langue : seul le module Texte l'est.
- L'**aperçu** de l'éditeur suit la langue de l'admin, pas l'onglet affiché.
- Les **textes par défaut** (`BONJOUR`, `ALERTE`, `TROYES`) et les miniatures de choix de modules (« AUCUN DESSIN », « AUCUNE COMPO ») restent en français.
- Les **alertes des émetteurs** s'affichent telles qu'elles sont envoyées, dans une seule langue (`title`) : l'API ne reçoit ni langue ni traductions. Ses messages d'erreur sont en français.
- Les **détails du journal des diffusions** (« Jusqu'au prochain contenu », « Pendant 30 s »…) sont écrits en français au moment de l'événement ; seuls les libellés de la page sont traduits.
- La **date en anglais** s'écrit `jj/mm/aaaa` : il n'y a pas d'ordre américain.
- Le nom par défaut d'une nouvelle playlist (« Nouvelle playlist ») est traduit à sa création, puis enregistré tel quel.
- Les **traductions** ont été faites par une IA et n'ont pas été relues par des locuteurs natifs : une erreur se corrige directement dans `lang/*.json`.

### Configuration

**Système → Configuration** (administrateurs) règle sans redémarrage : la transition par défaut (fondu, glissement ou aucune, sa durée), le rythme du clignotement des alertes, la validité des mesures domotiques, le rafraîchissement des modules Commandes et Domotique, la conservation de l'historique et des alertes résolues. Tant qu'un réglage n'a pas été enregistré, la valeur du `.env` s'applique ; « Rétablir les valeurs par défaut » revient à ces valeurs. Un display peut avoir sa propre transition par défaut (page du display, section « Transition par défaut ») ; vide, il suit celle du système.

### Limitation de débit de l'API

Chaque clé d'émetteur est limitée à `API_RATE_LIMIT_PER_KEY` requêtes par minute (120) et chaque adresse IP à `API_RATE_LIMIT_PER_IP` (300, ce qui couvre aussi les clés inconnues). Au-delà, l'API répond `429` avec un en-tête `Retry-After`.

### Suivi du Raspberry

Chaque minute, le Raspberry envoie un message `status` (version du logiciel, version de Node, temps de fonctionnement, matériel LED actif ou non, luminosité réelle, dernière erreur). La page d'un display (section « Raspberry ») et le tableau de bord (colonne « Version », erreur en rouge) l'affichent ; une nouvelle erreur ajoute une ligne à l'activité récente. Un rapport de plus de 5 minutes est signalé comme ancien et son erreur n'est plus mise en avant.

### Module Image

Le module **Image** (modèle « Image ») convertit une image téléversée en pixels pour le panneau 64×32 : PNG, JPEG, GIF ou WebP, 2 Mo maximum, 2048 px de côté et 4 millions de pixels au plus (une petite image peut occuper des centaines de Mo une fois décodée : la taille en pixels est contrôlée sur le contenu du fichier, pas sur son nom ni son type annoncé ; le SVG est refusé). Réglage « Ajustement » : *Contenir* (image entière, centrée), *Couvrir* (remplit le panneau, rogne le surplus), *Remplir* (étire) ou *Taille réelle* (centrée). Les zones transparentes restent éteintes ; le noir est du noir. Le résultat est mis en cache jusqu'à ce que le fichier change. Tant qu'aucune image n'est choisie, ou si le fichier a disparu, un petit cadre marque la place. L'aperçu de l'image apparaît une fois le contenu enregistré (pas pendant le téléversement). Les fichiers sont dans `storage/app/private/display-images` (disque `DISPLAY_IMAGE_DISK`).

### Alertes sur le panneau

Une alerte reçue par `POST /api/alerts` s'affiche **en priorité sur les displays visés** (champ optionnel `displays` : liste d'identifiants ; absent ou vide = tous les displays activés), par-dessus n'importe quel contenu, et le panneau revient à la normale quand elle est résolue (par l'émetteur ou depuis Administration → Alertes). La couleur suit le niveau (info bleu, avertissement orange, critique rouge) et une alerte critique clignote par défaut (réglable par l'émetteur avec `behavior`). Le contenu « Alerte » d'un module (niveau et comportement fixe ou clignotant au choix) n'est qu'un gabarit pour une info importante placée dans une playlist ; les alertes des émetteurs n'ont pas besoin de contenu. Détails (plusieurs alertes, priorités) : [`docs/api-reference.md`](docs/api-reference.md).

### Historique et rejeu

**Données → Historique** liste chaque changement de ce qu'affichent vos panneaux, avec l'image exacte envoyée (pixels, mode, nom du contenu), son origine (envoi manuel, playlist, playlist programmée, retour après un affichage temporaire, rejeu) et le panneau concerné. Filtres par panneau et par origine.

- Ne sont enregistrés que les **vrais changements** : l'horloge ou la météo qui se rafraîchissent, une modification du même contenu, un effacement ou un changement de luminosité n'en sont pas (les effacements restent dans l'activité récente).
- Les images identiques ne sont stockées qu'une fois : une playlist qui boucle ne fait pas grossir la base.
- **Rejouer** renvoie la même image, avec un nouvel identifiant, sur les panneaux de votre choix (celui d'origine est pré-rempli), avec une durée optionnelle. C'est une diffusion manuelle : fondu par défaut, l'image reste jusqu'à ce qu'un autre contenu la remplace (elle passe par-dessus une playlist en cours), et elle ne change plus même si le contenu d'origine est modifié ou supprimé. Avec une durée, ou si un affichage temporaire est envoyé par-dessus, le panneau revient ensuite au rejeu (en fondu).
- Conservation : `DISPLAY_HISTORY_RETENTION_DAYS` jours (90), purge quotidienne par le planificateur ; une entrée encore affichée par un panneau n'est jamais purgée.

### Transitions

Laravel choisit la transition et l'ajoute au message (`transition`, voir [`docs/websocket-protocol.md`](docs/websocket-protocol.md)) ; le Raspberry joue l'animation, le glissement se faisant par fractions de pixel pour rester fluide.

| Situation | Transition |
| --- | --- |
| Item suivant d'une playlist | celle de l'item (aucune s'il est statique) |
| Démarrage d'une playlist | celle du premier item, sinon fondu de 0,4 s |
| Affichage manuel, retour après un affichage temporaire, effacement | fondu de 0,4 s (vers le noir pour un effacement) |
| Rafraîchissement du même contenu (horloge, météo, modification dans l'admin), reconnexion du Pi | aucune |
| Alerte (contenu ou alerte d'un émetteur) | aucune : elle apparaît tout de suite |

Les transitions ne sont pas visibles dans l'aperçu de l'admin, seulement sur le panneau.

## Configuration (`.env`)

Ces variables donnent les **valeurs par défaut** ; les réglages marqués dans Système → Configuration (transition, clignotement, mesures domotiques, rafraîchissement, conservation) les remplacent dès qu'ils sont enregistrés.

| Variable | Rôle |
| --- | --- |
| `DISPLAY_WS_HOST` / `DISPLAY_WS_PORT` / `DISPLAY_WS_PATH` | Écoute du serveur WebSocket (défaut `0.0.0.0`, `8080`, `/ws`) |
| `DISPLAY_WS_PING_INTERVAL` | Intervalle des `ping` vers les Raspberry, en secondes (30) |
| `DISPLAY_WS_MAX_CONNECTIONS`, `DISPLAY_WS_MAX_UNAUTHENTICATED_PER_IP` | Sockets ouverts en même temps (256) et sockets non authentifiés par adresse IP (10) ; au-delà, la connexion est refusée |
| `DISPLAY_WS_HANDSHAKE_TIMEOUT`, `DISPLAY_WS_AUTH_TIMEOUT` | Secondes laissées pour envoyer la requête d'upgrade (5) puis pour s'authentifier (10) ; au-delà, le socket est fermé |
| `DISPLAY_WS_MAX_AUTH_FAILURES`, `DISPLAY_WS_AUTH_FAILURE_WINDOW`, `DISPLAY_WS_BAN_SECONDS` | Une adresse qui envoie 5 identifiants refusés en 60 s est bannie 300 s (journal : « address banned »). Un Pi mal configuré est donc banni quelques minutes : corriger son `.env` puis attendre la fin du bannissement ou redémarrer `display-websocket` |
| `DISPLAY_WS_TRUSTED_PROXIES` | Adresses ou plages CIDR (séparées par des virgules) du reverse proxy, ex. `172.16.0.0/12`. Derrière lui, le bannissement vise le vrai client (dernière entrée de `X-Forwarded-For`) et non le proxy ; à renseigner, sinon un Pi fautif bannirait tous les panneaux |
| `BROADCAST_CONNECTION`, `REVERB_APP_ID` / `REVERB_APP_KEY` / `REVERB_APP_SECRET` | Compteurs du menu en temps réel : `reverb` pour l'activer et les identifiants de l'application Reverb |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | Où Laravel publie les événements (`reverb`, `8081`, `http` sur le réseau Docker) |
| `REVERB_SERVER_HOST` / `REVERB_SERVER_PORT` | Écoute du serveur Reverb (`0.0.0.0`, `8081`) |
| `REVERB_CLIENT_HOST` / `REVERB_CLIENT_PORT` / `REVERB_CLIENT_SCHEME` | Où le navigateur se connecte (hôte vide = celui de la page ; `8081`/`http` en développement, `443`/`https` en production) |
| `APP_DISPLAY_TIMEZONE` | Fuseau des horloges et du mode nuit (`Europe/Paris`) |
| `OPENWEATHER_API_KEY`, `OPENWEATHER_CITY`, `OPENWEATHER_CACHE_SECONDS`, `OPENWEATHER_TIMEOUT_SECONDS`, `OPENWEATHER_MAX_STALE_SECONDS` | Météo (modules météo) : résultat gardé 10 min, délai d'attente de 3 s par appel. Un échec (clé invalide, quota, réseau) est mémorisé **60 s** : OpenWeather n'est pas rappelé à chaque rendu, car un appel bloquant gèlerait le serveur WebSocket de tous les panneaux. Pendant la panne, le panneau garde la **dernière mesure** pendant `OPENWEATHER_MAX_STALE_SECONDS` (1 h par défaut, 0 pour ne rien garder) ; au-delà, ou sans mesure, il affiche `--` |
| `DISPLAY_EVENT_RETENTION_DAYS` | Conservation du journal des diffusions (30 jours) |
| `DISPLAY_HISTORY_RETENTION_DAYS` | Conservation de l'historique des affichages (90 jours) |
| `DISPLAY_IMAGE_DISK` | Disque de stockage des images du module Image (`local`) |
| `DOMOTICS_FRESH_MINUTES`, `LIVE_MODULES_REFRESH_SECONDS` | Fraîcheur des mesures du module Domotique (30 min) et rafraîchissement des modules Commandes et Domotique (30 s) |
| `SENDER_KEY_LIFETIME_DAYS`, `SENDER_KEY_ROTATION_GRACE_MINUTES`, `DISPLAY_TOKEN_LIFETIME_DAYS` | Validité d'une clé d'émetteur (365 j, 0 = jamais), durée de l'ancienne clé pendant une rotation (1440 min), validité d'un token Raspberry (0 = jamais) |
| `SECURITY_HEADERS`, `SECURITY_CSP`, `SECURITY_HSTS_MAX_AGE` | En-têtes de sécurité (activés), politique de contenu (`enforce`, `report-only` ou `off`), durée de HSTS (31536000 s) |
| `ORDER_RETENTION_DAYS` | Conservation des commandes reçues, en jours (365, réglable dans Configuration → Conservation des données) : le panneau ne compte que les commandes récentes |
| `AUDIT_RETENTION_DAYS` | Conservation du journal des actions en jours (365) |
| `API_RATE_LIMIT_PER_KEY`, `API_RATE_LIMIT_PER_IP` | Requêtes par minute acceptées par clé d'émetteur (120) et par adresse IP (300) |
| `ALERT_RETENTION_DAYS`, `CONSUMPTION_SAMPLE_INTERVAL`, `CONSUMPTION_RETENTION_DAYS` | Conservation des alertes et des relevés de consommation |

## Production

Partir de [`.env.production.example`](.env.production.example) (debug désactivé, `APP_URL` en `https://`, cookies de session `Secure` et chiffrés, `LOG_LEVEL=warning`, mots de passe MySQL et Redis à définir, `TRUSTED_PROXIES` pour le reverse proxy). Avec `APP_ENV=production`, l'application web **refuse de démarrer** (`App\Support\ProductionGuard`) si `APP_DEBUG=true`, si `APP_URL` n'est pas en `https://`, si le cookie de session n'est pas `Secure` et chiffré, si `LOG_LEVEL=debug` ou si le mot de passe MySQL est vide ou par défaut. Le serveur WebSocket et le scheduler (processus console) ne sont pas concernés. `compose.yaml` est un environnement de développement Sail : ne pas l'exposer tel quel en production.

### Droits et partage

Deux niveaux : **utilisateur** (tout l'exploitation : displays, contenus, playlists, compositions, alertes, commandes, historique) et **administrateur** (en plus : utilisateurs, émetteurs, configuration, journal des actions). Tous les utilisateurs voient et gèrent **tous** les displays, quel que soit leur créateur : c'est un choix assumé, les panneaux sont un équipement partagé d'une même équipe, et `user_id` ne sert qu'à retrouver qui a créé un display. Ce qui protège cet équipement, c'est le petit nombre de comptes nominatifs, la 2FA obligatoire, le verrouillage, le journal des actions et la désactivation immédiate d'un compte.

**Ce choix ne tient plus** dès qu'on donne un compte à quelqu'un d'extérieur à l'équipe (client, prestataire) : il faudrait alors restreindre les requêtes des ressources au propriétaire (ou à une équipe) et adapter `DisplayPolicy` et `AdminAccessTest`. Tant que ce n'est pas fait, ne créez de comptes que pour des personnes de confiance.

### Double authentification (2FA) — désactivée pour l'instant

> **État actuel : la 2FA est construite et testée, mais désactivée** (`ADMIN_MFA_ENABLED=false`, valeur par défaut). Aucun écran de configuration dans le profil, aucun code demandé à la connexion, rien d'exigé en production. Pour la réactiver : mettre `ADMIN_MFA_ENABLED=true` dans le `.env` (et `ADMIN_MFA_REQUIRED=true` pour l'imposer à tous, ce que `ProductionGuard` exige dès qu'elle est activée), puis redémarrer l'application. Les comptes qui l'avaient déjà configurée la retrouvent telle quelle ; tant qu'elle est désactivée, ils se connectent avec le mot de passe seul. À réactiver **avant** de donner des comptes à d'autres personnes ou d'exposer l'admin sur Internet.

Chaque compte peut activer une application d'authentification (Google Authenticator, Authy, 1Password…) depuis **Profil** : QR code, puis 8 codes de secours affichés une fois. À la connexion, le mot de passe est suivi du code à 6 chiffres. Le secret et les codes de secours sont chiffrés en base.

Une fois la fonction activée, `ADMIN_MFA_REQUIRED=true` (valeur par défaut quand `APP_ENV=production`, et exigé par `ProductionGuard`) oblige chaque compte à la configurer : sans elle, on est renvoyé vers la page de configuration après la connexion et l'admin reste inaccessible. En développement elle est facultative.

Téléphone perdu : un administrateur ouvre **Système → Utilisateurs** et utilise l'action **Réinitialiser la 2FA** du compte ; la personne en configure une nouvelle à la connexion suivante. Un administrateur ne peut pas la réinitialiser sur son propre compte : prévoir au moins deux administrateurs, et conserver les codes de secours.

### En-têtes de sécurité

Chaque réponse porte `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: same-origin`, `Permissions-Policy` (caméra, micro, géolocalisation coupés), `Cross-Origin-Opener-Policy`, `Strict-Transport-Security` (en HTTPS) et une **Content-Security-Policy** qui n'autorise que les ressources de l'application elle-même, interdit les plugins et les iframes, et limite les formulaires et la base de la page à l'application (`App\Http\Middleware\SecurityHeaders`). Filament, Livewire et Alpine exigent des scripts en ligne et `eval` : `script-src` ne peut pas être plus strict. Les avatars sont dessinés localement (initiales) au lieu d'être demandés à ui-avatars.com, qui aurait reçu le nom de chaque utilisateur de l'admin. Si une page casse, `SECURITY_CSP=report-only` journalise dans la console du navigateur ce que la politique bloquerait sans rien bloquer ; `SECURITY_CSP=off` et `SECURITY_HEADERS=false` coupent la politique ou tous les en-têtes. La politique est suspendue tant que le serveur de développement Vite tourne (`public/hot`). Le `deploy/Caddyfile` pose les trois mêmes en-têtes (HSTS, nosniff, referrer) avec des valeurs identiques : Caddy a la priorité, rien n'est en conflit.

### Journal des actions

**Système → Journal des actions** (administrateurs, lecture seule) garde la trace de qui a fait quoi : création, modification et suppression des comptes, émetteurs et displays, génération des clés et tokens, activation ou retrait de la 2FA, changement de mot de passe, modifications de la Configuration, connexions réussies ou échouées, déconnexions et verrouillages. Chaque entrée porte la date, l'auteur (ou `console` pour une commande artisan), l'adresse IP, le navigateur et, pour une modification, les champs avec leur valeur avant et après. Les secrets (mots de passe, clés, tokens, secret 2FA) sont signalés comme modifiés mais **jamais enregistrés**. Ce que le Raspberry ou les émetteurs mettent à jour eux-mêmes (dernière activité, rapport d'état) n'est pas journalisé.

Les entrées ne peuvent être ni modifiées ni supprimées depuis l'application ; seule la purge quotidienne retire celles de plus de `AUDIT_RETENTION_DAYS` jours (365). Un administrateur disposant d'un accès direct à la base peut cependant les altérer : pour une preuve opposable, exporter ou répliquer le journal vers un stockage séparé en lecture seule.

### Durée de vie des clés

Les clés des émetteurs expirent par défaut au bout d'un an, peuvent être limitées à des adresses IP, et se renouvellent sans coupure (l'ancienne clé reste valable le temps de la transition) : voir [`docs/api-reference.md`](docs/api-reference.md#clés--durée-de-vie-rotation-adresses-autorisées). Les tokens des Raspberry n'expirent pas par défaut (`DISPLAY_TOKEN_LIFETIME_DAYS=0`) car un Pi ne peut pas se renouveler seul ; on peut leur fixer une date dans la fiche du display (le Pi est alors refusé après cette date, jusqu'à ce que le token régénéré soit copié sur le Pi).

### Mot de passe oublié et verrouillage des comptes

- **« Mot de passe oublié »** sur la page de connexion envoie un lien (valable 60 min, à usage unique, 1 demande par minute) à l'adresse du compte. La réponse est la même que l'adresse existe ou non, et un compte désactivé ne reçoit rien. En production, les e-mails partent par l'API HTTP de Mailgun (`MAIL_MAILER=mailgun`, `MAILGUN_DOMAIN`, `MAILGUN_SECRET`, `MAILGUN_ENDPOINT` : `api.eu.mailgun.net` pour un compte en région UE, `api.mailgun.net` en région US ; voir `.env.production.example`). Le domaine d'envoi doit être vérifié chez Mailgun (SPF et DKIM dans son DNS), et `MAIL_FROM_ADDRESS` doit lui appartenir. Pour vérifier l'envoi après le déploiement : « Mot de passe oublié » avec son propre compte ; en développement les e-mails arrivent dans Mailpit (`http://localhost:8025`).
- **Verrouillage par compte** : 10 connexions échouées en 15 minutes pour la même adresse e-mail verrouillent le compte pendant le reste de la fenêtre, même avec le bon mot de passe (en plus de la limite de Filament à 5 essais par minute et par IP). Le verrou s'applique à toute adresse saisie, existante ou non. Une connexion réussie remet le compteur à zéro. Pour débloquer plus vite : « Mot de passe oublié », ou `sail artisan cache:clear`.
- **Mots de passe** : 12 caractères minimum, lettres et chiffres ; en production, un mot de passe présent dans une fuite publique connue est refusé (vérification Have I Been Pwned, sans envoyer le mot de passe).

### Déploiement avec Docker (`compose.prod.yaml`)

`compose.yaml` est l'environnement de **développement** Sail (ports MySQL, Redis et Mailpit publiés, mots de passe par défaut) : ne jamais l'utiliser en production. La production a sa propre pile :

```bash
cp .env.production.example .env          # remplir tous les CHANGE_ME (dont DB_ROOT_PASSWORD, REDIS_PASSWORD, APP_IMAGE et APP_TAG)
docker compose -f compose.prod.yaml pull  # image ECR ${APP_IMAGE}:${APP_TAG}, publiée par docker-release.yml
docker compose -f compose.prod.yaml up -d
docker compose -f compose.prod.yaml exec web php artisan migrate --force
docker compose -f compose.prod.yaml exec web php artisan user:create "Prénom Nom" admin@exemple.fr --admin
```

- **Image** : `compose.prod.yaml` ne construit rien, il lance `${APP_IMAGE}:${APP_TAG}`, un tag exact publié sur ECR (`sha-<commit>` ou `release-N`, jamais `latest`). Mettre à jour ou revenir en arrière, c'est changer `APP_TAG` puis `up -d` ([`docs/RUNBOOK.md`](docs/RUNBOOK.md), étape 5). Essai local sans ECR : `docker build -t beaconpit-api:local .`, les valeurs par défaut (`beaconpit-api:local`) s'appliquent.
- **`web`** : FrankenPHP (Caddy + PHP) sert l'admin et l'API et obtient seul le certificat TLS pour `APP_DOMAIN` ; c'est le **seul** conteneur joignable (ports 80 et 443, modifiables avec `HTTP_PORT` et `HTTPS_PORT` pour un essai à côté d'un autre service). Il relaie `wss://<domaine>/ws` vers `websocket`.
- **`reverb`** : serveur Laravel Reverb (compteurs du menu en temps réel), joint par `web` seulement : Caddy relaie `wss://<domaine>/app` vers lui. Les `REVERB_*` sont à renseigner dans `.env` (modèle : `.env.production.example`).
- **`websocket`** et **`scheduler`** : la même image avec une autre commande ; aucun port publié.
- **`mysql`** et **`redis`** : aucun port publié, mots de passe obligatoires (le démarrage échoue s'ils manquent), sur un réseau privé sans route vers Internet.
- Conteneurs applicatifs en lecture seule, sans capacités Linux superflues ni nouveaux privilèges ; les données vivent dans des volumes nommés (`mysql-data`, `redis-data`, `storage`, `caddy-data`).
- Après une mise à jour : nouveau `APP_TAG`, `pull`, `up -d`, `migrate --force` (liste de contrôle complète dans le runbook). Le serveur WebSocket redémarre avec le reste. Si `websocket` redémarre en boucle juste après le tout premier `up`, c'est qu'il démarre avant les migrations : relancer `migrate --force`, il se rétablit seul.
- Cette pile a été testée de bout en bout : construction de l'image, démarrage, migrations, page de connexion en HTTPS avec les en-têtes de sécurité, poignée de main `wss://…/ws` jusqu'au serveur WebSocket, aucun port MySQL, Redis ni WebSocket publié, Redis refusant l'accès sans mot de passe, Redis sans route vers Internet, système de fichiers de l'application en lecture seule.
- **Sauvegardes** : `./scripts/backup.sh` (dump MySQL `--single-transaction` et archive du volume `storage`, horodatés, empreintes SHA-256, rétention `BACKUP_RETENTION_DAYS`) et `./scripts/restore.sh <jeu>` (vérifie les empreintes, demande confirmation, prend une sauvegarde de sécurité, restaure base et storage). Les deux fonctionnent contre cette pile (`docker compose exec`) ou, pour un essai, contre un conteneur ou un serveur MySQL quelconque (`BACKUP_MODE=container|host`, voir `scripts/backup-common.sh`). Planification (cron nocturne + copie S3), procédure de reprise, RPO/RTO et risques : [`docs/RUNBOOK.md`](docs/RUNBOOK.md). La restauration est testée chaque mois par `backup-restore-test.yml`.

### À savoir avant de déployer

- **Le Pi ne se connecte plus en `ws://` en production.** Le service systemd du Pi fixe `NODE_ENV=production` et le client refuse alors `ws://`. Tant que TLS n'est pas en place, mettre `ALLOW_INSECURE_WS=true` dans le `.env` du Pi (réseau de confiance uniquement, le jeton circule en clair), puis passer à `LARAVEL_WS_URL=wss://<domaine>/ws` et retirer ce réglage.
- **TLS à déployer.** Le code et [`deploy/Caddyfile`](deploy/Caddyfile) sont prêts, mais il faut un serveur, un domaine (`APP_DOMAIN`) et un Caddy lancé. Ne pas publier le port 8080 sur Internet.
- **Derrière Caddy, renseigner `DISPLAY_WS_TRUSTED_PROXIES` et `TRUSTED_PROXIES`** (adresse ou plage CIDR du proxy, voir `.env.production.example`). Sans cela, le bannissement des mauvais identifiants viserait Caddy et couperait tous les panneaux, et les URL générées ne seraient pas en `https`.
- **Redémarrer le serveur WebSocket après une mise à jour** : `./vendor/bin/sail restart display-websocket` (le processus garde l'ancien code en mémoire).
- **Un Pi mal configuré est banni 5 minutes** (par exemple après la régénération de son token). Corriger son `.env`, puis redémarrer `display-websocket` pour vider le bannissement.
- **Configurer le SMTP** avant la mise en production : sans lui, « Mot de passe oublié » ne peut rien envoyer.
- **La 2FA est désactivée** (`ADMIN_MFA_ENABLED=false`) : l'admin n'est protégé que par le mot de passe, le verrouillage et le journal des actions. À réactiver avant d'exposer l'admin à d'autres personnes (voir « Double authentification »). Les colonnes du secret et des codes de récupération sont créées avec la table `users` (`sail artisan migrate`).
- **L'application web refuse de démarrer** si la configuration n'est pas sûre (voir ci-dessus) : le message d'erreur liste les réglages à corriger.
- **Endpoint de test du Pi** : `POST /display` n'existe que si `HTTP_ENABLED=true` côté Pi, et jamais en production.

## Tests

```bash
./vendor/bin/sail artisan test
```

Contenu de la suite en plus des tests fonctionnels : robustesse du serveur WebSocket (trames mal formées, bruit aléatoire reproductible, JSON hostile, 100 panneaux à la fois : `WebSocketRobustnessTest`), parcours des autorisations de **toutes** les pages de l'admin avec invité, compte désactivé, utilisateur et administrateur (`AdminAuthorizationSweepTest`, qui échoue si une nouvelle page n'a pas reçu de décision), et valeurs extrêmes ou hostiles sur chaque champ de l'API (`ApiEdgeCasesTest`).

**Test de bout en bout avec le vrai client Node** : `./scripts/e2e-node-client.sh` (le dépôt `beaconpit-node` doit être à côté, avec `npm install` fait ; `BEACONPIT_NODE_DIR` pour un autre emplacement). Il démarre, dans le conteneur Sail, un serveur WebSocket et l'API sur des ports de test et sur la base `testing`, lance le vrai client Node (matrice LED désactivée) et vérifie : connexion et authentification, rapport d'état, envoi d'un contenu et accusé de réception, alerte par l'API puis résolution, changement de luminosité, reconnexion automatique après une coupure du serveur, absence de plantage et du token dans les journaux. Il ne touche ni à votre serveur WebSocket de développement (port 8080), ni à votre panneau, ni à vos données. À relancer après toute modification du protocole ou du client.

En CI, le job `e2e` de `ci.yml` lance le même scénario directement sur le runner (MySQL 8.4 en service, PHP 8.5, Node 22), lors de l'exécution planifiée quotidienne et à la demande. Ce qui bloque aujourd'hui : le client est dans le dépôt **privé** `agence-webup/beacon-pit-node`, que le `GITHUB_TOKEN` de ce dépôt ne peut pas lire (il ne donne accès qu'au dépôt où tourne le workflow). Il faut une **clé de déploiement en lecture seule** : générer une paire de clés (`ssh-keygen -t ed25519 -N '' -f beacon-pit-node-ci`), ajouter la clé publique dans `beacon-pit-node` (Settings > Deploy keys, sans droit d'écriture) et la clé privée dans ce dépôt comme secret `BEACONPIT_NODE_DEPLOY_KEY`. Choix d'une clé de déploiement plutôt qu'un jeton personnel : limitée à un seul dépôt, en lecture, et indépendante d'un compte nominatif. Tant que le secret n'existe pas, le job passe avec une notice « test ignoré » ; il ne tourne pas sur les pull requests (une PR venant d'un fork ne reçoit pas les secrets, et le test dure plus d'une minute).

Côté langues : `TranslationCoverageTest` (chaque texte du code est traduit dans les quatre langues, paramètres `:nom` conservés), `AdminLanguagesTest` (chaque page de l'admin s'ouvre dans les cinq langues, menu traduit) et `NoFrenchInOtherLanguagesTest` (27 pages dans chaque langue : échoue si une phrase française y reste).

Les tests réinitialisent eux-mêmes leur base (`RefreshDatabase`). Ne jamais lancer `migrate:fresh` avec `--env=testing` : il n'existe pas de `.env.testing`, la commande viserait la base de développement.

### Intégration continue et dépendances

`.github/workflows/ci.yml` lance à chaque push et chaque pull request le style (`pint --test`) et les tests sur MySQL, puis `composer audit` et `npm audit`, et se relance chaque jour pour détecter une nouvelle faille sans changement de code ; l'audit ne bloque alors que cette exécution planifiée, qui ouvre une issue `ci-audit`. Dependabot (`.github/dependabot.yml`) propose chaque jour les mises à jour de Composer et npm ; ses pull requests groupées (mineures, correctifs, sécurité) et celles des dépendances Composer indirectes (mineures, correctifs) sont fusionnées par la CI quand les tests sont verts, puis la CI est relancée sur `main` (une fusion faite avec le `GITHUB_TOKEN` ne déclenche pas de run `push`). En local : `./vendor/bin/sail composer audit`, `npm audit`, `./vendor/bin/sail bin pint --test`. Le fichier `package-lock.json` est versionné pour que l'audit npm soit reproductible.

## Reste à faire

- Module « Calendrier d’événements » (aucune source de calendrier branchée ; la source n'est pas encore choisie).
- Transitions sur les alertes (elles apparaissent toujours d'un coup).
- Choix du lieu et mesures lumière / présence du module Domotique.
- Déploiement en production : à faire par le DevOps à partir de l'image ECR (procédure : [`docs/RUNBOOK.md`](docs/RUNBOOK.md)). Cron de `scripts/backup.sh` avec copie S3, et sonde externe sur `/up`, à brancher à ce moment-là (voir « Supervision de l'application »). Le TLS est prévu via [`deploy/Caddyfile`](deploy/Caddyfile).
- Validation sur le panneau réel du rendu et des polices (côté Raspberry), dont les minuscules (police 5×7, `g j p q y` à queue d'un pixel), les glyphes ajoutés (`" _ ; < > & @ # * = [ ]`) et la translittération allemande (`AE OE UE SS`).
- Langues : relecture des traductions par des locuteurs natifs, textes de composition écrits par langue, aperçu qui suit l'onglet affiché, langue de la page de connexion, et les autres limites listées dans « Langues ».

## Note pour le dev

Le serveur WebSocket garde le code PHP en mémoire : après une modification du code (rendu, flux d'affichage, WebSocket…), le recharger avec :

```bash
./vendor/bin/sail restart display-websocket
```

Le Raspberry se reconnecte seul en quelques secondes et reçoit à nouveau le contenu affiché. Les changements de contenu faits dans l'admin n'ont pas besoin de ce redémarrage.

Envoyer un contenu à un panneau en ligne de commande (test) :

```bash
./vendor/bin/sail artisan display:send <identifier> "<contenu>"                  # reste affiché jusqu'au prochain envoi
./vendor/bin/sail artisan display:send <identifier> "<contenu>" --duration=30    # temporaire : revient au contenu précédent
```

## Dépôt Git

Dépôt hébergé sur GitHub (`agence-webup/beacon-pit-api`, public). Ne pas versionner `.env`, `vendor/`, `node_modules/` ni autres secrets (voir `.gitignore`).
