# Runbook : sauvegarde, reprise et mise en production

Procédure d'exploitation de la pile `compose.prod.yaml`. À suivre telle quelle pendant un incident ; chaque commande se lance depuis le dossier de la pile sur le serveur (celui qui contient `compose.prod.yaml` et `.env`). Raccourci utilisé ci-dessous :

```bash
alias dc='docker compose -f compose.prod.yaml'
```

## 1. Ce qui est sauvegardé

| Donnée | Où | Sauvegarde | Si elle est perdue |
|---|---|---|---|
| Base MySQL (comptes, panneaux, contenus, playlists, historique, journal des actions) | volume `mysql-data` | `scripts/backup.sh` : `mysqldump --single-transaction` (instantané cohérent sans verrouiller les tables), compressé | Perte de toutes les données métier : **critique** |
| Fichiers téléversés (images, pixel art) et journaux | volume `storage` (`/app/storage`) | `scripts/backup.sh` : archive `tar.gz` (sans `framework/`, reconstruit au démarrage) | Images absentes des contenus |
| Certificats TLS (Caddy) | volume `caddy-data` | Non sauvegardé par le script : Caddy les redemande seul | Nouveau certificat demandé ; attention à la limite de Let's Encrypt (5 certificats identiques par semaine) si on recrée la pile en boucle |
| Redis (cache, sessions, file de tâches) | volume `redis-data` | Non : données reconstruites | Sessions fermées (reconnexion), tâches en attente perdues |
| Secrets (`.env` : `APP_KEY`, mots de passe, clés Mailgun, Reverb…) | fichier `.env` du serveur | **Hors des sauvegardes**, dans le gestionnaire de secrets de l'équipe (ou AWS Secrets Manager) | Sans le même `APP_KEY`, les sessions et les secrets 2FA chiffrés deviennent illisibles |
| Code | image ECR `beacon-pit-api/app:sha-…` et `release-N` | Publiée par `docker-release.yml`, une étiquette par commit | Reconstruire l'image depuis le tag git |

Chaque sauvegarde produit trois fichiers horodatés (UTC) dans `BACKUP_DIR` : `beaconpit-<date>-db.sql.gz`, `beaconpit-<date>-storage.tar.gz` et `beaconpit-<date>-SHA256SUMS` (empreintes, vérifiées avant toute restauration). Le script refuse un dump tronqué (dernière ligne `-- Dump completed` absente) et supprime les jeux plus vieux que `BACKUP_RETENTION_DAYS` (14 jours par défaut).

### Planification (à poser par le DevOps sur le serveur)

```cron
# Sauvegarde chaque nuit à 02:30, copie hors du serveur, journal
30 2 * * * cd /srv/beaconpit && BACKUP_DIR=/srv/backups ./scripts/backup.sh >> /var/log/beaconpit-backup.log 2>&1 && aws s3 sync /srv/backups s3://<bucket-sauvegardes>/beaconpit/ --exclude 'pre-restore/*'
```

Une sauvegarde restée sur le même disque n'en est pas une : la copie S3 (bucket versionné, règle de cycle de vie à 35 jours, accès en écriture seule pour le serveur) protège contre la perte du serveur et contre un effacement malveillant.

### Preuve que la restauration fonctionne

- **Automatique, chaque mois** : `.github/workflows/backup-restore-test.yml` (cron du 1er du mois, et *Run workflow* à la demande). MySQL 8.4, schéma réel (`migrate --seed`), 200 000 lignes de journal, sauvegarde, base supprimée et storage effacé, refus d'une sauvegarde altérée, restauration, puis comparaison **table par table** (nombre de lignes et `CHECKSUM TABLE`) et **fichier par fichier** (SHA-256), absence de migration en attente. Durées de sauvegarde et de restauration dans le résumé du run ; un échec ouvre une issue `backup-restore`.
- **Démonstration locale du 21/12/2026** (conteneur MySQL 8.4 jetable, migrations et seeder réels, 200 130 lignes dans 32 tables, 6 fichiers de storage) : sauvegarde en 1 s (2,8 Mo compressés), sauvegarde altérée refusée, restauration sans confirmation refusée, **restauration en 1,9 s**, 32 tables et 6 fichiers identiques, `migrate:status` complet. Journal complet joint à la soutenance (`backup_restore_demo.log`).

## 2. Objectifs

| Objectif | Valeur | Ce qui le permet |
|---|---|---|
| **RPO** (perte de données maximale acceptée) | 24 h | Sauvegarde nocturne. Pour descendre sous l'heure : journaux binaires MySQL copiés en continu (restauration à un instant donné), à décider avec le client |
| **RTO** (durée maximale d'interruption) | 1 h | Restauration mesurée en quelques secondes pour 200 000 lignes : l'essentiel du temps est le diagnostic, la décision et les vérifications. Retour à l'image précédente : 2 à 5 min |

Le RTO réel de chaque incident alimente la métrique DORA *time to restore* (tableau de bord de `metrics.yml`).

## 3. Procédure de reprise pas à pas

### Étape 0 : détecter

Signaux : sonde externe sur `https://<APP_DOMAIN>/up` en échec, conteneur `unhealthy` (`dc ps`), panneaux hors ligne sur le tableau de bord de l'admin, erreurs `ERROR` dans les journaux, issue `ci-metrics` ou retour d'un utilisateur. Noter l'heure de début : elle sert au calcul du MTTR.

### Étape 1 : diagnostiquer et décider

```bash
dc ps                                                    # état et santé de chaque service
dc logs --since=30m --tail=200 web websocket reverb scheduler
dc exec web sh -c 'tail -n 100 storage/logs/laravel-$(date +%F).log'
grep APP_TAG .env                                        # version en cours
```

| Constat | Décision |
|---|---|
| Panne apparue juste après un déploiement, données intactes | **Retour à l'image précédente** : étape 5 seule (puis 6) |
| Le déploiement a lancé une migration qui casse ou détruit des données | Image précédente **et** restauration de la sauvegarde prise avant le déploiement : étapes 2 à 6 |
| Données supprimées ou corrompues (erreur humaine, bug), code sain | Restauration : étapes 2, 3, 4 et 6 |
| Serveur perdu | Nouveau serveur : Docker, dossier de la pile, `.env` depuis le gestionnaire de secrets, dernière sauvegarde depuis S3, puis étapes 3 à 6 (la pile démarre vide avant la restauration) |
| Une dépendance externe est en panne (Mailgun, API météo, DNS) | Pas de restauration : attendre ou contourner, informer |

Annoncer la décision et l'heure prévue de retour (canal de l'équipe, client).

### Étape 2 : geler et protéger l'existant

```bash
dc exec web php artisan down --retry=60      # page de maintenance (le script de restauration le fait aussi)
ls -lt /srv/backups | head                   # choisir le jeu à restaurer (le plus récent avant l'incident)
```

Aucun déploiement pendant la reprise. `restore.sh` prend lui-même une **sauvegarde de sécurité** de l'état actuel (`BACKUP_DIR/pre-restore/`) avant d'écraser quoi que ce soit : on peut revenir en arrière si on s'est trompé de jeu.

### Étape 3 : restaurer MySQL (et le storage)

```bash
BACKUP_DIR=/srv/backups ./scripts/restore.sh /srv/backups/beaconpit-20261221T023000Z
```

Le script, dans l'ordre : vérifie les empreintes SHA-256 et l'intégrité gzip (arrêt si un seul fichier diffère), demande de **retaper le nom de la base**, prend la sauvegarde de sécurité, met l'application en maintenance, recrée la base (`utf8mb4_unicode_ci`) et y rejoue le dump, restaure le volume `storage`, sort de la maintenance et redémarre `websocket`, `reverb` et `scheduler` (ils gardent sinon des connexions et un cache d'avant la restauration). Il affiche la durée de chaque partie.

Sauvegarde venant de S3 : `aws s3 cp s3://<bucket>/beaconpit/beaconpit-<date>-db.sql.gz /srv/backups/` (et les deux autres fichiers du même jeu) avant de lancer le script.

### Étape 4 : restaurer le storage seul (si la base est saine)

```bash
cd /srv/backups && sha256sum -c beaconpit-<date>-SHA256SUMS
docker compose -f /srv/beaconpit/compose.prod.yaml exec -T web sh -c 'cd /app/storage && tar -xzf -' < beaconpit-<date>-storage.tar.gz
```

Sans suppression préalable : on rajoute les fichiers manquants sans toucher aux fichiers téléversés depuis.

### Étape 5 : redéployer l'image précédente par son tag SHA

Chaque image publiée sur ECR porte le SHA court du commit (`sha-1a2b3c4`) et le nom de la release (`release-N`). `compose.prod.yaml` lance `${APP_IMAGE}:${APP_TAG}` : revenir en arrière, c'est changer `APP_TAG`.

```bash
grep APP_TAG .env                                                     # tag actuel (le noter dans le rapport d'incident)
aws ecr describe-images --repository-name beacon-pit-api/app --region eu-west-3 \
  --query 'reverse(sort_by(imageDetails,&imagePushedAt))[:5].[imageTags,imagePushedAt]' --output table
aws ecr get-login-password --region eu-west-3 | docker login --username AWS --password-stdin <compte>.dkr.ecr.eu-west-3.amazonaws.com
sed -i 's/^APP_TAG=.*/APP_TAG=sha-<précédent>/' .env
dc pull web && dc up -d                                               # recrée web, websocket, reverb, scheduler
```

Si la version fautive a lancé des migrations, il faut d'abord les défaire **avec la version fautive encore en place** (`dc exec web php artisan migrate:rollback --step=<n>`, seulement si ses méthodes `down()` ne perdent rien), ou restaurer la sauvegarde prise avant le déploiement (étape 3). Une image ne se rejoue jamais avec `latest` : sans tag précis, on ne sait plus quel code tourne.

### Étape 6 : vérifier

| Vérification | Commande ou action | Attendu |
|---|---|---|
| Santé des conteneurs | `dc ps` | Tous `running (healthy)` sauf `scheduler` (sans healthcheck) |
| Application | `curl -fsS -o /dev/null -w '%{http_code}\n' https://<APP_DOMAIN>/up` | `200` |
| Version | `dc exec web php artisan about --only=environment` et `grep APP_TAG .env` | La version voulue |
| Base | `dc exec web php artisan migrate:status` | Aucune migration `Pending` |
| Données | Nombre de panneaux, contenus et dernière entrée du journal des actions dans l'admin | Cohérent avec l'heure de la sauvegarde |
| Panneau réel | Tableau de bord de l'admin : panneau « en ligne », dernier rapport de moins de 5 min ; envoyer un contenu de test | Le panneau l'affiche et l'accusé de réception arrive |
| WebSocket | `curl -i -N -H 'Connection: Upgrade' -H 'Upgrade: websocket' -H 'Sec-WebSocket-Version: 13' -H 'Sec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==' https://<APP_DOMAIN>/ws` | `101 Switching Protocols` |
| Connexion admin | Se connecter, ouvrir une page de chaque groupe du menu | Pas d'erreur |
| Journaux | `dc logs --since=10m web websocket reverb scheduler \| grep -i error` | Rien de nouveau |
| Images | Ouvrir un contenu avec image | Image affichée |

### Étape 7 : clore

Sortir de la maintenance si ce n'est pas fait (`dc exec web php artisan up`), annoncer le retour, puis rédiger une note d'incident : début, détection, décision, fin, cause, action pour éviter la récidive. Ces dates alimentent le MTTR et le *change failure rate* (une release qui a demandé un retour arrière est un changement en échec).

## 4. Mettre en production sans casser

Avant chaque déploiement :

1. **Sauvegarde juste avant** : `BACKUP_DIR=/srv/backups ./scripts/backup.sh` (point de retour si une migration se passe mal).
2. **Variables d'environnement** : comparer les clés attendues et présentes :
   `diff <(grep -oE '^[A-Z_]+=' .env.production.example | sort) <(grep -oE '^[A-Z_]+=' .env | sort)` (récupérer le `.env.production.example` de la nouvelle version).
3. **Migrations** : lire ce qui va tourner, `git diff release-<N-1>..release-<N> -- database/migrations`, puis `dc exec web php artisan migrate --pretend` avec la nouvelle image.
4. **Image** : n'utiliser qu'un tag publié par `docker-release.yml` (CI rejouée sur le tag, scan Trivy passé) ; vérifier qu'il existe avant de toucher au `.env` : `aws ecr describe-images --repository-name beacon-pit-api/app --image-ids imageTag=<tag>`.
5. Déployer : `APP_TAG=<nouveau>` dans `.env`, `dc pull && dc up -d && dc exec web php artisan migrate --force`, puis les vérifications de l'étape 6.

### Risques concrets de mise en production

| Risque | Ce qu'on voit | Prévention | Parade |
|---|---|---|---|
| **Nouvelle variable d'environnement absente** du `.env` du serveur | L'application refuse de démarrer (garde-fou `ProductionGuard`) ou une fonction échoue (mail, Reverb) | Diff des clés (point 2), variables documentées dans `.env.production.example` dans la même PR que le code | Ajouter la variable, `dc up -d` |
| **Migration oubliée** | Erreurs 500 `Unknown column` / `Base table not found` | `migrate --force` dans la procédure, `migrate:status` dans les vérifications | Lancer la migration |
| **Migration destructive** (colonne ou table supprimée, type changé) | Données perdues ; l'image précédente ne fonctionne plus avec le nouveau schéma | Migrations en deux temps (*expand/contract* : ajouter, migrer, supprimer dans une release ultérieure), relecture en PR, sauvegarde juste avant | Restaurer la sauvegarde d'avant déploiement + image précédente (étapes 3 et 5) |
| **Image non promue ou mauvais tag** (`latest`, tag d'une branche, faute de frappe) | `pull` en échec, ou code inattendu en production | `compose.prod.yaml` exige un tag ; seuls les tags `release-*` passent CI + Trivy ; vérification ECR (point 4) | Remettre le tag précédent (étape 5) |
| **Secret expiré ou révoqué** (clés AWS pour ECR, clé Mailgun, mot de passe MySQL changé d'un seul côté) | `pull` refusé, mails non envoyés, connexion MySQL refusée | Rotation planifiée et notée ; OIDC plutôt que des clés AWS longue durée ; `APP_KEY` jamais régénéré en production | Renouveler le secret dans le gestionnaire puis le `.env`, `dc up -d` |
| **Certificat TLS** non obtenu ou expiré | Navigateur et panneaux refusent la connexion `https` / `wss` | DNS pointé avant le déploiement, ports 80 et 443 ouverts, volume `caddy-data` conservé, sonde qui surveille l'expiration | Corriger DNS/pare-feu ; Caddy renouvelle seul |
| **Incompatibilité entre l'API et le client Node** du Raspberry (protocole WebSocket, version de Node < 20) | Panneaux hors ligne ou contenus refusés après le déploiement | Protocole compatible avec la version N-1 du client, `e2e-node-client.sh` avant la release, version de Node vérifiée sur le Pi | Image précédente de l'API, ou mise à jour du client sur le Pi |
| **Proxies de confiance absents** (`TRUSTED_PROXIES`, `DISPLAY_WS_TRUSTED_PROXIES`) | Tous les panneaux bannis en même temps (le bannissement vise Caddy) | Variables dans le diff du point 2 | Les renseigner, redémarrer `websocket` |
| **Serveur WebSocket resté sur l'ancien code** | Comportement de l'ancienne version côté panneau | `dc up -d` recrée tous les conteneurs de l'application | `dc restart websocket` |
| **Disque plein** (journaux, sauvegardes locales) | MySQL en lecture seule, écritures refusées | Rétention de `backup.sh`, copie S3, rotation quotidienne des journaux Laravel | Libérer de la place, relancer |
