# API d'ingestion — émetteurs autorisés

Les systèmes externes (sites revendeurs, site de l'agence, domotique…) poussent leurs données par HTTP. Chacun est un **émetteur autorisé** (`authorized_senders`) avec **sa propre clé** et la liste des endpoints qu'il peut appeler.

## Créer un émetteur

```bash
./vendor/bin/sail artisan sender:create "Revendeur Paris" --type=reseller --ability=orders --ability=alerts
```

La clé (`lps_…`) est affichée **une seule fois** ; seul son hash SHA-256 est stocké. Types : `reseller`, `agency`, `home`, `other`. Abilities : `orders`, `alerts`, `consumption`, `domotics`, `pixel-art` (par défaut : toutes). Régénérer une clé : `AuthorizedSender::generateToken()` (l'ancienne cesse de fonctionner). Désactiver un émetteur : `enabled = false`.

## Administration

Système → **Émetteurs** : créer un émetteur (la clé est affichée une seule fois dans une notification), choisir ses autorisations, le désactiver, **régénérer sa clé** ou le supprimer (ses commandes, alertes et relevés partent avec). Données → **Commandes** et Administration → **Alertes** (badge du nombre d'alertes actives) sont en lecture seule ; une alerte active s'y résout d'un clic.

## Authentification

`Authorization: Bearer <clé>` — `401` clé inconnue, expirée ou émetteur désactivé, `403` ability manquante ou appel depuis une adresse IP non autorisée, `422` payload invalide. L'origine de chaque donnée est l'émetteur de la clé : elle n'est jamais lue dans le payload.

### Conservation et données personnelles des commandes

Une commande ne contient que son identifiant (`external_id`), son montant, sa devise, son nombre d'articles, sa date et l'émetteur. **N'y mettez aucune donnée personnelle** : pas de nom, d'e-mail ni de numéro de client dans `external_id`, seulement un numéro de commande opaque. Les commandes de plus d'un an (`ORDER_RETENTION_DAYS`, réglable dans Configuration) sont supprimées chaque nuit : le panneau ne compte que les commandes récentes.

### Dates acceptées

`ordered_at`, `occurred_at` et `measured_at` sont des **chaînes** au format ISO 8601 (`2026-10-01T14:30:00+02:00`), comprises entre le **1er janvier 2000** et **demain** (les horloges des appareils dérivent). Une date hors de cette plage, ou un nombre à la place d'une chaîne, est refusée en `422`. Pourquoi : la base ne sait pas stocker une date avant 1970 ou après 2038, et une mesure domotique datée très loin dans le futur aurait été « plus récente » que toutes les suivantes, qui auraient été ignorées.

### Durée de vie, rotation et adresses autorisées

- **Expiration** : une clé expire `SENDER_KEY_LIFETIME_DAYS` jours (365 par défaut, `0` = jamais) après son émission ; la date se règle aussi par émetteur dans l'admin. Passé cette date : `401` jusqu'à la régénération. La liste des émetteurs colore la date en orange à moins de 30 jours, en rouge une fois expirée.
- **Rotation sans coupure** : « Régénérer la clé » propose de **garder l'ancienne clé valable** `SENDER_KEY_ROTATION_GRACE_MINUTES` minutes (24 h par défaut) : les deux clés fonctionnent, le temps de reconfigurer l'émetteur, puis l'ancienne s'arrête. Sans cette option, l'ancienne clé s'arrête immédiatement.
- **Adresses autorisées** : un émetteur peut être limité à des adresses IP ou plages CIDR (IPv4 et IPv6), dans l'admin (« Adresses autorisées ») ou avec `sender:create --ip=203.0.113.7 --ip=198.51.100.0/24`. Vide : toutes les adresses. Ailleurs : `403`, journalisé. L'adresse est celle vue par l'application : derrière un reverse proxy, renseigner `TRUSTED_PROXIES`, sinon c'est l'adresse du proxy qui est testée.

## POST /api/orders — ability `orders`

```json
{
  "external_id": "WEB-1042",
  "amount": 129.90,
  "currency": "EUR",
  "items_count": 3,
  "ordered_at": "2026-10-01T14:30:00+02:00"
}
```

`external_id` et `currency` (défaut `EUR`) sont optionnels. Renvoyer un `external_id` déjà connu du même émetteur ne crée rien : `200` avec la commande existante (retry sans doublon) ; sinon `201`. Réponse : `{"id": 1}`.

## POST /api/alerts — ability `alerts`

```json
{
  "external_id": "db-down",
  "level": "critical",
  "behavior": "blink",
  "title": "Paiement en échec",
  "detail": "Le module de paiement ne répond plus.",
  "occurred_at": "2026-10-01T14:30:00+02:00"
}
```

`level` : `info` | `warning` | `critical`. `behavior` (optionnel) : `static` | `blink`, sinon décidé par le niveau. `title` (≤120 car., affiché sur le panneau). `detail`, `occurred_at` (défaut : maintenant) et `external_id` sont optionnels. Réponse `{"id": 1}`.

**Affichage sur les panneaux.** Une alerte active prend le dessus sur tout ce qu'affichent les panneaux (contenu, playlist, envoi manuel, rejeu) : elle apparaît tout de suite, sans transition, sur chaque display activé. Pendant ce temps, les changements faits dans l'admin sont enregistrés mais n'atteignent pas l'écran. Dès que plus aucune alerte n'est active, le panneau revient à son affichage normal (en fondu). S'il y a plusieurs alertes actives, la plus grave s'affiche (`critical`, puis `warning`, puis `info`), à égalité la plus récente ; quand elle est résolue, la suivante prend sa place. Le texte affiché est le `title` (gabarit du module Alerte, taille adaptée) ; le `detail` n'est pas affiché. La **couleur suit le niveau** : `info` bleu, `warning` orange, `critical` rouge. Une alerte `critical` **clignote** par défaut (message environ 0,6 s, écran noir 0,4 s) ; les autres restent fixes. Le champ optionnel `behavior` (`static` ou `blink`) force le choix pour une alerte donnée. Délai : environ une seconde.

Une alerte est **active** jusqu'à ce qu'elle soit résolue. Renvoyer un `external_id` déjà connu du même émetteur met l'alerte à jour et la **rouvre** (`200`, sinon `201`).

### POST /api/alerts/{external_id}/resolve — ability `alerts`

Résout l'alerte de l'émetteur portant cet `external_id` (`404` si inconnue ou si elle appartient à un autre émetteur). Idempotent. Une alerte sans `external_id` se résout depuis l'admin (Administration → Alertes). Les alertes résolues sont purgées après `ALERT_RETENTION_DAYS` jours (90), les actives sont conservées.

## POST /api/consumption — ability `consumption`

```json
{
  "location": "Salon",
  "kind": "electricity",
  "metric": "instant",
  "value": 1250,
  "unit": "W",
  "measured_at": "2026-10-01T14:30:00+02:00"
}
```

`kind` : `electricity` (défaut) | `water` | `gas`. `unit` optionnel (défaut `kWh` pour l'électricité, `m3` sinon). `measured_at` optionnel (défaut : maintenant).

`metric` dit comment lire `value` :

- `instant` (défaut) : une puissance ou un débit mesuré à cet instant (W, L/min…).
- `index` : un compteur qui ne fait que croître (kWh, m3). Une baisse est lue comme une remise à zéro du compteur.

**Échantillonnage.** Les envois ne sont pas tous stockés : ceux d'un même émetteur, lieu et type qui tombent dans le même créneau (`CONSUMPTION_SAMPLE_INTERVAL`, 300 s) sont fusionnés en un échantillon (moyenne pour `instant`, dernière valeur pour `index`). Réponse `201` si l'envoi ouvre un nouveau créneau, `200` s'il est fusionné dans le créneau courant. Les échantillons sont purgés après `CONSUMPTION_RETENTION_DAYS` jours (400).

**Calculs** (`App\Support\Consumption\ConsumptionStats`, à la demande, à partir des échantillons) :

| | `instant` (ex. W) | `index` (ex. kWh) |
|---|---|---|
| instantané | dernier échantillon | débit entre les deux derniers échantillons (kWh/h) |
| moyenne sur une période | moyenne pondérée par le nombre d'envois fusionnés | cumul ÷ durée (kWh/h) |
| cumul sur une période | valeur × durée du créneau (W·h) | somme des hausses du compteur (kWh) |

```php
$stats = new ConsumptionStats('Salon', 'electricity');
$stats->instant();
$stats->average(now()->subDay());
$stats->cumulative(now()->startOfDay());
$stats->unit(); $stats->cumulativeUnit();
```

## POST /api/domotics — ability `domotics`

```json
{
  "location": "Salon",
  "metric": "temperature",
  "value": 21.5,
  "measured_at": "2026-10-01T14:30:00+02:00"
}
```

`metric` : `temperature` (°C, entre -50 et 100) ou `humidity` (%, entre 0 et 100). `measured_at` optionnel (défaut : maintenant). Seule la **dernière valeur** de chaque lieu et mesure est conservée : un nouvel envoi remplace l'ancien (`200`), le premier d'un lieu répond `201`. Une valeur plus ancienne que celle déjà stockée est ignorée (`200`), pour qu'un renvoi tardif n'écrase pas une valeur récente. Réponse : `{"id": 1}`. La consommation électrique a son propre endpoint (`/api/consumption`).

## Ce que le panneau en fait

Les modules **Commandes** et **Domotique** affichent ces données en direct et se rafraîchissent toutes les `LIVE_MODULES_REFRESH_SECONDS` secondes (30).

- **Commandes** : nombre (`count`) ou montant arrondi à l'euro (`amount`) des commandes d'aujourd'hui, de la semaine (depuis lundi) ou du mois, dans le fuseau d'affichage, toutes origines confondues. Sans commande, le compteur affiche `0`.
- **Domotique** : une mesure n'est montrée que si elle a été reçue dans les `DOMOTICS_FRESH_MINUTES` dernières minutes (30) ; sinon le panneau affiche `--` (jamais une valeur périmée). Température et humidité : moyenne des lieux qui ont reporté récemment. Consommation : puissance électrique en W, somme des lieux (`/api/consumption`, `kind` électricité) ; les unités `W`, `kW`, `Wh/h` et `kWh/h` (un compteur en kWh lu comme un débit) sont reconnues, les autres ignorées.

## POST /api/pixel-art — ability `pixel-art`

Inchangé côté payload (`drawing`). Il utilise désormais la clé d'un émetteur autorisé : l'ancienne variable `PIXEL_ART_TOKEN` n'est plus lue.
