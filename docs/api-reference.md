# API Beacon Pit : contrat des routes et exploitation

Ce document décrit l'API HTTP que les systèmes externes (boutique, domotique, supervision, site de pixel art…) appellent pour alimenter les panneaux LED. Il se donne tel quel aux équipes et aux clients qui développent leur côté de l'intégration.

Ce document a deux parties :

1. **Contrat des routes** (pour les équipes et clients qui envoient des données) : ce qu'il faut envoyer sur chaque route, avec des exemples de corps JSON, les réponses et les erreurs.
2. **Exploitation** (pour l'administrateur, tout à la fin) : créer un émetteur, clés et rotation, conservation des données, ce que le panneau fait des données.

Documents voisins :

- [`openapi.yaml`](openapi.yaml) : la partie 1 au format OpenAPI 3.1 (génération de clients, Postman, Swagger UI) ;
- [`websocket-protocol.md`](websocket-protocol.md) : le protocole du Raspberry, qui n'est **pas** un client de cette API.

En cas de désaccord entre ces documents, c'est le code qui fait foi (`app/Http/Requests/*`) : le signaler pour corriger le document.

## En bref

| Méthode et chemin | Droit (ability) | Rôle |
| --- | --- | --- |
| `POST /api/orders` | `orders` | Annoncer une commande (compteurs et montants affichés sur le panneau) |
| `POST /api/alerts` | `alerts` | Lever ou mettre à jour une alerte, affichée en priorité sur les panneaux |
| `POST /api/alerts/{external_id}/resolve` | `alerts` | Résoudre une alerte |
| `POST /api/domotics` | `domotics` | Envoyer une température ou une humidité |
| `POST /api/consumption` | `consumption` | Envoyer une consommation (électricité, eau, gaz) |
| `POST /api/pixel-art` | `pixel-art` | Envoyer un dessin 64 × 32 |

Toutes les routes sont en `POST`, en JSON, et il n'y a pas de numéro de version dans l'URL.

## Ce qu'il faut demander à l'administrateur de Beacon Pit

1. **Un émetteur** (Système → Émetteurs → Créer), avec uniquement les droits utiles à votre intégration.
2. **Sa clé**, qui commence par `lps_`. Elle n'est affichée **qu'une seule fois** à la création ou à la régénération : la copier tout de suite.
3. **L'adresse de base** de l'API (par exemple `https://beaconpit.exemple.fr`). Les exemples ci-dessous utilisent `$API` pour `https://beaconpit.exemple.fr/api` et `$KEY` pour la clé.
4. Si vous appelez depuis un serveur à adresse fixe : demander la **restriction d'adresses** de l'émetteur (adresses IP ou plages CIDR autorisées).
5. Pour les alertes ciblées : les **identifiants des panneaux** (visibles sur la fiche de chaque panneau).

## Pour toutes les requêtes

### En-têtes

```
Authorization: Bearer lps_xxxxxxxx
Content-Type: application/json
Accept: application/json
```

Le corps est un objet JSON. Un champ inconnu est ignoré. Un champ présent avec la valeur `null` équivaut à un champ absent, sauf indication contraire.

### Authentification

La clé (Bearer) identifie l'émetteur. Une clé est refusée dans les cas suivants :

- clé inconnue, ou émetteur désactivé : **401** ;
- clé **expirée** : **401**. Par défaut une clé dure un an (la date est visible dans l'admin). Il faut alors en demander une nouvelle ;
- appel depuis une **adresse non autorisée** : **403** ;
- l'émetteur n'a **pas le droit** demandé par la route : **403**.

### Dates

Toutes les dates se donnent en **ISO 8601 avec le fuseau**, par exemple `2026-10-13T14:30:00+02:00` ou `2026-10-13T12:30:00Z`. Contraintes :

- une chaîne de caractères uniquement (pas un nombre) ;
- **au plus tard demain** (`+1 jour` par rapport à l'heure du serveur : l'horloge d'un appareil peut avoir dérivé) ;
- **à partir du 1er janvier 2000**.

Une date hors de ces bornes est refusée en 422. Quand une date est facultative et absente, le serveur prend l'heure de réception.

### Réponses

| Code | Signification |
| --- | --- |
| `201` | Créé (nouvelle commande, nouvelle alerte, nouvelle tranche de consommation, nouveau lieu domotique, nouveau dessin) |
| `200` | Accepté mais **rien de nouveau** : doublon, mise à jour ou fusion (voir chaque route) |
| `401` | Clé absente, inconnue, expirée ou émetteur désactivé |
| `403` | Adresse non autorisée, ou droit manquant pour cette route |
| `404` | Alerte à résoudre introuvable (uniquement `…/resolve`) |
| `422` | Données invalides : le détail est dans `errors` |
| `429` | Trop de requêtes (voir plus bas) |

Un succès renvoie du JSON court, par exemple `{"id": 42}`.

Une erreur de validation (422) a toujours cette forme (les clés de `errors` sont les noms de champs envoyés, y compris `displays.0` ou `drawing.12.x`) :

```json
{
  "message": "Le champ titre est obligatoire. (and 1 more error)",
  "errors": {
    "title": ["Le champ titre est obligatoire."],
    "level": ["La valeur choisie pour niveau n’est pas valide."]
  }
}
```

Les textes de `message` et de `errors` sont **en français** et peuvent changer : un client doit s'appuyer sur le code HTTP et sur les **clés** de `errors`, pas sur le texte.

Les autres erreurs (401, 403, 404, 429) renvoient `{"message": "..."}`, par exemple :

```json
{ "message": "Invalid sender token." }
```

```json
{ "message": "This sender may not push [domotics] data." }
```

```json
{ "message": "This sender may not call from this address." }
```

```json
{ "message": "Too Many Attempts." }
```

(Ces messages sont en anglais et ne sont pas traduits ; ne pas s'appuyer dessus.) En développement la réponse contient en plus des détails techniques (`exception`, `trace`) ; ils n'existent pas en production.

### Limite de débit

**120 requêtes par minute et par clé**, et **300 par minute et par adresse IP** (toutes clés confondues). Au-delà : `429` avec l'en-tête `Retry-After` (secondes à attendre). Les en-têtes `X-RateLimit-Limit` et `X-RateLimit-Remaining` sont présents sur chaque réponse.

### Bonnes pratiques

- **Réessayer après une erreur réseau ou un `5xx`** : les routes sont conçues pour être rejouées sans effet de bord quand vous fournissez un `external_id` (commandes, alertes) ou un `measured_at` (domotique, consommation).
- **Ne jamais réessayer une `4xx`** sans corriger la requête (sauf `429`, après `Retry-After`).
- **Envoyer l'heure réelle de l'événement** (`ordered_at`, `occurred_at`, `measured_at`) plutôt que de laisser le serveur mettre l'heure de réception, surtout si l'envoi peut être retardé.
- Garder la clé côté serveur, jamais dans une application ou une page web publique.

---

## `POST /api/orders`

Droit : `orders`. Annonce une commande. Le panneau affiche le nombre ou le montant des commandes du jour, de la semaine ou du mois (mis à jour toutes les 30 secondes environ).

### Corps

| Champ | Type | Obligatoire | Règles |
| --- | --- | --- | --- |
| `external_id` | texte | non | 100 caractères au plus. Référence de la commande chez vous ; **rejouer le même** ne crée pas de doublon. Sans lui, chaque appel crée une commande. |
| `amount` | nombre | oui | De `0` à `99999999.99`. Montant de la commande (en `currency`). |
| `currency` | texte | non | 3 lettres (`EUR`, `usd` accepté, mis en majuscules). `EUR` par défaut. |
| `items_count` | entier | oui | De `1` à `100000`. Nombre d'articles. |
| `ordered_at` | date | oui | Voir « Dates ». Moment de la commande. |

### Exemple

Corps :

```json
{
  "external_id": "CMD-10234",
  "amount": 129.90,
  "currency": "EUR",
  "items_count": 3,
  "ordered_at": "2026-10-13T14:30:00+02:00"
}
```

```bash
curl -X POST "$API/orders" \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"external_id":"CMD-10234","amount":129.90,"currency":"EUR","items_count":3,"ordered_at":"2026-10-13T14:30:00+02:00"}'
```

Réponse `201` :

```json
{ "id": 17 }
```

Corps minimal (sans `external_id` ni `currency`) :

```json
{ "amount": 59.00, "items_count": 1, "ordered_at": "2026-10-13T10:46:00Z" }
```

Erreur `422` (montant négatif, nombre d'articles et date absents) :

```json
{
  "message": "Le champ montant doit être supérieur ou égal à 0. (and 2 more errors)",
  "errors": {
    "amount": ["Le champ montant doit être supérieur ou égal à 0."],
    "items_count": ["Le champ nombre d’articles est obligatoire."],
    "ordered_at": ["Le champ date de commande est obligatoire."]
  }
}
```

### Réponses

- `201` `{"id": 17}` : commande créée.
- `200` `{"id": 17}` : cet `external_id` était déjà connu pour votre émetteur ; **rien n'est modifié** (la commande conserve ses valeurs d'origine). L'`external_id` n'est unique que **par émetteur**.

> Le montant affiché sur le panneau est arrondi à l'euro ; les devises ne sont pas converties (le montant est additionné tel quel).

---

## `POST /api/alerts`

Droit : `alerts`. Lève une alerte. Dès qu'elle est enregistrée, elle s'affiche **par-dessus tout** sur les panneaux visés (contenus, playlists, envois manuels), jusqu'à sa résolution. Le texte affiché est le `title`, dans la couleur du niveau (bleu, orange ou rouge).

### Corps

| Champ | Type | Obligatoire | Règles |
| --- | --- | --- | --- |
| `external_id` | texte | non | 100 caractères au plus. Identifie l'alerte chez vous. **Renvoyer le même `external_id` met l'alerte à jour et la rouvre** si elle était résolue. C'est aussi ce qui sert à la résoudre. |
| `level` | texte | oui | `info` (bleu), `warning` (orange) ou `critical` (rouge). |
| `title` | texte | oui | 120 caractères au plus. **C'est le texte affiché sur le panneau** (il passe à la ligne tout seul ; préférer court). Il est affiché **tel quel sur tous les panneaux, quelle que soit leur langue** : l'API ne reçoit pas de traductions, écrire le texte dans la langue des panneaux visés (sans accent pour l'allemand : `ä`, `ö`, `ü` s'écrivent `AE`, `OE`, `UE`). |
| `detail` | texte | non | 2000 caractères au plus. Information complémentaire pour l'équipe : visible dans l'admin (tableau de bord, liste des alertes), **pas sur le panneau**. |
| `behavior` | texte | non | `static` (fixe) ou `blink` (clignotement). Par défaut : `critical` **clignote**, `info` et `warning` sont **fixes**. |
| `displays` | tableau de textes | non | 50 identifiants de panneaux au plus, sans doublon. Absent, `null` ou `[]` : **tous** les panneaux. Un identifiant inconnu : **422**, rien n'est créé. |
| `occurred_at` | date | non | Voir « Dates ». Moment de l'événement (par défaut : maintenant). |

### Exemples

Alerte critique ciblée sur un panneau (clignote par défaut) :

```json
{
  "external_id": "disque-srv1",
  "level": "critical",
  "title": "DISQUE PLEIN",
  "detail": "srv1 : 98 % utilisé",
  "displays": ["panel-64x32"],
  "occurred_at": "2026-10-13T14:30:00+02:00"
}
```

Information fixe sur tous les panneaux, forcée en clignotement :

```json
{ "external_id": "maj-dispo", "level": "info", "behavior": "blink", "title": "MISE A JOUR" }
```

Alerte minimale :

```json
{ "level": "warning", "title": "TEMPERATURE CAVE" }
```

```bash
curl -X POST "$API/alerts" \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"external_id":"disque-srv1","level":"critical","title":"DISQUE PLEIN","detail":"srv1 : 98 % utilisé","displays":["panel-64x32"]}'
```

Réponse `201` (créée) ou `200` (mise à jour) :

```json
{ "id": 5 }
```

Erreur `422` (niveau inconnu, titre absent, panneau inexistant) :

```json
{
  "message": "La valeur choisie pour niveau n’est pas valide. (and 2 more errors)",
  "errors": {
    "level": ["La valeur choisie pour niveau n’est pas valide."],
    "title": ["Le champ titre est obligatoire."],
    "displays.0": ["La valeur choisie pour panneau n’est pas valide."]
  }
}
```

### Réponses

- `201` `{"id": 5}` : alerte créée.
- `200` `{"id": 5}` : alerte existante mise à jour (et rouverte), y compris son ciblage.

Quand plusieurs alertes sont actives sur un panneau, **la plus grave s'affiche** (critique avant avertissement avant information) ; à gravité égale, celle dont `occurred_at` est le plus récent. À la résolution, la suivante prend sa place.

## `POST /api/alerts/{external_id}/resolve`

Droit : `alerts`. Résout l'alerte de **votre émetteur** qui porte cet `external_id`. Pas de corps. Si le panneau n'a plus rien d'autre à afficher en priorité, il retourne à son contenu en fondu.

```bash
curl -X POST "$API/alerts/disque-srv1/resolve" \
  -H "Authorization: Bearer $KEY" -H "Accept: application/json"
```

- `200` :

```json
{ "id": 5, "resolved_at": "2026-10-13T12:30:00.000000Z" }
```

- `404` (aucune alerte de cet émetteur avec cet `external_id`) :

```json
{ "message": "No query results for model [App\\Models\\Alert]." }
```

- `404` : aucune alerte de cet émetteur avec cet `external_id` (une alerte envoyée **sans** `external_id` ne peut pas être résolue par l'API : toujours en fournir un).

Un `external_id` encodé dans l'URL doit être **échappé** s'il contient des caractères spéciaux (`/`, espace…).

---

## `POST /api/domotics`

Droit : `domotics`. Envoie la **dernière valeur** d'une mesure pour un lieu. Le panneau affiche la moyenne des lieux qui ont rapporté **récemment** (30 minutes par défaut, réglable dans la Configuration) ; une mesure plus ancienne s'affiche `--`. Chaque envoi alimente aussi un **historique** qui sert aux statistiques du jour, de la semaine et du mois (moyenne, minimum, maximum).

### Corps

| Champ | Type | Obligatoire | Règles |
| --- | --- | --- | --- |
| `location` | texte | oui | 100 caractères au plus. Nom libre du lieu (« Salon »). Garder **la même orthographe** à chaque envoi, sinon vous créez un second lieu. |
| `metric` | texte | oui | `temperature` (°C) ou `humidity` (%). |
| `value` | nombre | oui | `temperature` : de `-50` à `100`. `humidity` : de `0` à `100`. |
| `measured_at` | date | non | Voir « Dates ». Moment de la mesure (par défaut : maintenant). |

### Exemples

Température :

```json
{ "location": "Salon", "metric": "temperature", "value": 21.5, "measured_at": "2026-10-13T14:30:00+02:00" }
```

Humidité (heure du serveur) :

```json
{ "location": "Chambre", "metric": "humidity", "value": 55 }
```

```bash
curl -X POST "$API/domotics" \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"location":"Salon","metric":"temperature","value":21.5,"measured_at":"2026-10-13T14:30:00+02:00"}'
```

Réponse `201` (premier envoi de ce lieu et de cette mesure) ou `200` :

```json
{ "id": 3 }
```

Erreur `422` pour `{"location": "Salon", "metric": "foo", "value": 150}` (mesure inconnue ; avec une mesure inconnue, la borne de la valeur est celle de la température) :

```json
{
  "message": "La valeur choisie pour mesure n’est pas valide. (and 1 more error)",
  "errors": {
    "metric": ["La valeur choisie pour mesure n’est pas valide."],
    "value": ["Le champ valeur doit être compris entre -50 et 100."]
  }
}
```

Erreur `422` pour une humidité hors bornes (`"metric": "humidity", "value": 150`) :

```json
{
  "message": "Le champ valeur doit être compris entre 0 et 100.",
  "errors": {
    "value": ["Le champ valeur doit être compris entre 0 et 100."]
  }
}
```

### Réponses

- `201` `{"id": 3}` : première valeur de ce lieu et de cette mesure.
- `200` `{"id": 3}` : lieu connu. La valeur courante est remplacée **sauf** si `measured_at` est plus ancien que celui déjà enregistré (un envoi en retard ne remplace pas une valeur plus récente) ; il entre toujours dans l'historique.

Fréquence conseillée : toutes les 1 à 5 minutes par lieu. Plusieurs envois du même lieu dans la même tranche de 5 minutes sont fusionnés dans l'historique (moyenne, minimum et maximum de la tranche).

---

## `POST /api/consumption`

Droit : `consumption`. Envoie un relevé de consommation (électricité, eau, gaz). Seule l'**électricité** est affichée pour l'instant (puissance actuelle, consommation du jour, graphique, statistiques du module Domotique).

### Corps

| Champ | Type | Obligatoire | Règles |
| --- | --- | --- | --- |
| `location` | texte | oui | 100 caractères au plus. Nom du lieu ou du compteur. |
| `kind` | texte | non | `electricity` (par défaut), `water` ou `gas`. |
| `metric` | texte | non | `instant` (par défaut) : une **puissance ou un débit à cet instant** (W, kW…). `index` : l'**index d'un compteur** qui ne fait que croître (kWh, m³…). |
| `value` | nombre | oui | De `0` à `999999999.999`. |
| `unit` | texte | non | 16 caractères au plus. **À toujours envoyer.** Valeur par défaut si absente : `kWh` pour l'électricité, `m3` pour l'eau et le gaz, ce qui est faux pour une puissance (`instant`) en watts. |
| `measured_at` | date | non | Voir « Dates ». Moment du relevé (par défaut : maintenant). |

Unités électriques comprises : `W`, `kW` (puissances), `Wh`, `kWh` (énergies et index). Une autre unité est **ignorée sans erreur** pour l'affichage : le relevé est enregistré mais n'est pas compté.

**Ne pas mélanger `instant` et `index` pour un même lieu.** Choisir l'un des deux par compteur : c'est ce qui permet de calculer les totaux correctement.

### Exemples

Puissance instantanée :

```json
{ "location": "Salon", "kind": "electricity", "metric": "instant", "value": 850, "unit": "W", "measured_at": "2026-10-13T14:30:00+02:00" }
```

Index d'un compteur en kWh :

```json
{ "location": "Maison", "kind": "electricity", "metric": "index", "value": 12345.678, "unit": "kWh" }
```

Réponse `201` (nouvelle tranche de 5 minutes) ou `200` (fusionné) :

```json
{ "id": 8 }
```

Erreur `422` (valeur négative, type inconnu) :

```json
{
  "message": "Le champ valeur doit être supérieur ou égal à 0. (and 1 more error)",
  "errors": {
    "kind": ["La valeur choisie pour type de consommation n’est pas valide."],
    "value": ["Le champ valeur doit être supérieur ou égal à 0."]
  }
}
```

Avec `curl` :

```bash
# Puissance instantanée (compteur communicant, pince ampèremétrique…)
curl -X POST "$API/consumption" -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"location":"Salon","kind":"electricity","metric":"instant","value":850,"unit":"W"}'

# Index d'un compteur en kWh : envoyer la valeur lue sur le compteur
curl -X POST "$API/consumption" -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"location":"Maison","kind":"electricity","metric":"index","value":12345.678,"unit":"kWh"}'
```

### Réponses

- `201` `{"id": 8}` : ce relevé ouvre une **nouvelle tranche de 5 minutes** pour ce lieu.
- `200` `{"id": 8}` : fusionné dans la tranche en cours (moyenne pour `instant`, dernière valeur pour `index`).

Fréquence conseillée : **toutes les 5 minutes** par lieu (envoyer plus souvent est accepté, les relevés d'une même tranche sont fusionnés). Un index qui **diminue** est lu comme une remise à zéro du compteur. Le **premier** relevé d'un index sert de point de départ : il ne produit pas de consommation à lui seul.

---

## `POST /api/pixel-art`

Droit : `pixel-art`. Envoie un dessin sur la matrice **64 × 32** (le site de pixel art l'utilise). Le dernier dessin envoyé peut ensuite être diffusé depuis l'admin avec le modèle « Pixel art ».

### Corps

| Champ | Type | Obligatoire | Règles |
| --- | --- | --- | --- |
| `drawing` | tableau | oui | Présent (peut être vide `[]`), 4096 pixels au plus. Chaque élément est un pixel allumé ; les pixels non listés restent éteints. |
| `drawing[].x` | entier | oui | Colonne, de `0` (gauche) à `63`. |
| `drawing[].y` | entier | oui | Ligne, de `0` (haut) à `31`. |
| `drawing[].r`, `g`, `b` | entiers | oui | Composantes de couleur, de `0` à `255`. |

### Exemple

Corps :

```json
{
  "drawing": [
    { "x": 0, "y": 0, "r": 255, "g": 0, "b": 0 },
    { "x": 1, "y": 0, "r": 0, "g": 255, "b": 0 },
    { "x": 63, "y": 31, "r": 0, "g": 0, "b": 255 }
  ]
}
```

```bash
curl -X POST "$API/pixel-art" \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"drawing":[{"x":0,"y":0,"r":255,"g":0,"b":0},{"x":1,"y":0,"r":0,"g":255,"b":0},{"x":63,"y":31,"r":0,"g":0,"b":255}]}'
```

### Réponse

`201` :

```json
{ "id": 12, "pixels": 3 }
```

Erreur `422` (pixel hors de la matrice) :

```json
{
  "message": "Le champ abscisse x doit être compris entre 0 et 63. (and 1 more error)",
  "errors": {
    "drawing.0.x": ["Le champ abscisse x doit être compris entre 0 et 63."],
    "drawing.0.b": ["Le champ bleu (b) est obligatoire."]
  }
}
```

`pixels` est le nombre de pixels retenus. Chaque appel crée un **nouveau** dessin (pas de dédoublonnage).

---

## Aide-mémoire des limites

| Champ | Limite |
| --- | --- |
| `external_id` | 100 caractères |
| `title` (alerte) | 120 caractères |
| `detail` (alerte) | 2000 caractères |
| `displays` (alerte) | 50 identifiants |
| `location` | 100 caractères |
| `unit` | 16 caractères |
| `amount` (commande) | 0 à 99 999 999,99 |
| `items_count` | 1 à 100 000 |
| Température | -50 à 100 °C |
| Humidité | 0 à 100 % |
| Consommation | 0 à 999 999 999,999 |
| Dessin | 4096 pixels, x 0–63, y 0–31, couleurs 0–255 |
| Dates | de 2000-01-01 à maintenant + 1 jour |
| Débit | 120 requêtes/min par clé, 300/min par IP |

## Tester sans écrire de code

```bash
export API=https://beaconpit.exemple.fr/api KEY=lps_xxxxxxxx
post() { curl -s -w "  -> HTTP %{http_code}\n" -X POST "$API/$1" \
  -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" -H "Accept: application/json" ${2:+-d "$2"}; }

post alerts '{"external_id":"essai","level":"warning","title":"ESSAI"}'
post alerts/essai/resolve
```

---

# Exploitation : créer les émetteurs, gérer les clés, comprendre les données

Cette seconde partie s'adresse à **l'administrateur** de Beacon Pit, pas aux clients qui envoient les données.

## Créer et administrer un émetteur

En ligne de commande :

```bash
./vendor/bin/sail artisan sender:create "Revendeur Paris" --type=reseller --ability=orders --ability=alerts
```

- La clé (`lps_…`) est affichée **une seule fois** ; seul son hash SHA-256 est stocké.
- Types : `reseller`, `agency`, `home`, `other`. Droits (`--ability`, répétable) : `orders`, `alerts`, `consumption`, `domotics`, `pixel-art` (par défaut : tous).
- `--identifier=` fixe l'identifiant technique (par défaut tiré du nom), `--ip=` limite les adresses (voir plus bas).

Dans l'admin, Système → **Émetteurs** permet de créer un émetteur (la clé s'affiche une fois dans une popup), de choisir ses droits, de le désactiver, de **régénérer sa clé** ou de le supprimer : ses commandes, alertes et relevés partent avec lui. Données → **Commandes** et Diffusion → **Alertes** sont en lecture seule ; une alerte active s'y résout d'un clic.

L'origine de chaque donnée est l'émetteur de la clé : elle n'est **jamais** lue dans le corps de la requête.

## Clés : durée de vie, rotation, adresses autorisées

- **Expiration.** Une clé expire `SENDER_KEY_LIFETIME_DAYS` jours (365 par défaut, `0` pour jamais) après son émission ; la date se règle aussi par émetteur dans l'admin. Passé cette date : `401` jusqu'à la régénération. La liste des émetteurs colore la date en orange à moins de 30 jours et en rouge une fois expirée (infobulle « Clé expirée »).
- **Rotation sans coupure.** « Régénérer la clé » propose de **garder l'ancienne clé valable** `SENDER_KEY_ROTATION_GRACE_MINUTES` minutes (24 h par défaut) : les deux clés fonctionnent le temps de reconfigurer l'émetteur, puis l'ancienne s'arrête. Sans cette option, l'ancienne clé s'arrête immédiatement.
- **Adresses autorisées.** Un émetteur peut être limité à des adresses IP ou plages CIDR (IPv4 et IPv6), dans l'admin (« Adresses autorisées ») ou avec `sender:create --ip=203.0.113.7 --ip=198.51.100.0/24`. Vide : toutes les adresses. Ailleurs : `403`, journalisé. L'adresse testée est celle vue par l'application : derrière un reverse proxy, renseigner `TRUSTED_PROXIES`, sinon c'est l'adresse du proxy qui est testée.

## Données conservées

| Donnée | Conservation | Réglage |
| --- | --- | --- |
| Commandes | 365 jours | `ORDER_RETENTION_DAYS`, ou Configuration → « Commandes reçues » |
| Alertes résolues (les actives sont gardées) | 90 jours | `ALERT_RETENTION_DAYS`, ou Configuration → « Alertes résolues » |
| Relevés de consommation | 400 jours | `CONSUMPTION_RETENTION_DAYS` |
| Historique domotique (température, humidité) | 400 jours | `DOMOTICS_HISTORY_RETENTION_DAYS` |

La purge est quotidienne (service `scheduler`).

**Commandes et données personnelles.** Une commande ne contient que son identifiant (`external_id`), son montant, sa devise, son nombre d'articles, sa date et l'émetteur. **N'y mettre aucune donnée personnelle** : pas de nom, d'e-mail ni de numéro de client dans `external_id`, seulement un numéro de commande opaque. Le panneau ne compte que les commandes récentes.

**Pourquoi ces bornes de dates.** La base ne sait pas stocker une date avant 1970 ou après 2038, et une mesure domotique datée très loin dans le futur aurait été « plus récente » que toutes les suivantes, qui auraient alors été ignorées.

## Ce que le panneau fait des données

Les modules **Commandes** et **Domotique** se rafraîchissent tout seuls toutes les `LIVE_MODULES_REFRESH_SECONDS` secondes (30).

### Commandes

Nombre (`count`) ou montant arrondi à l'euro (`amount`) des commandes d'aujourd'hui, de la semaine (depuis lundi) ou du mois, dans le fuseau d'affichage, toutes origines confondues. Sans commande : `0`.

### Domotique

Le module affiche une, deux ou trois mesures (température, humidité, consommation) avec ces réglages : **période** (instantanée, aujourd'hui, cette semaine depuis lundi, ce mois), **statistique** (moyenne, minimum, maximum, cumul pour la consommation), **unités** (°C ou °F, W ou kW) et affichage ou non de l'unité.

- **Valeur instantanée** : n'est montrée que si elle a été reçue dans les `DOMOTICS_FRESH_MINUTES` dernières minutes (30, réglable dans Configuration) ; sinon `--`, jamais une valeur périmée. Température et humidité : moyenne des lieux qui ont rapporté récemment. Consommation : puissance électrique en W, somme des lieux ; unités reconnues `W`, `kW`, `Wh/h` et `kWh/h`, les autres sont ignorées.
- **Jour, semaine, mois** : calculés depuis l'historique (tranches de 5 minutes, `DOMOTICS_SAMPLE_INTERVAL`). Température et humidité : moyenne pondérée, minimum et maximum. Consommation : moyenne de la puissance, pic et creux de la puissance totale (lieux additionnés tranche par tranche), cumul en kWh. Sans historique : `--`.

### Alertes

Une alerte active prend le dessus sur tout ce qu'affichent les panneaux (contenu, playlist, envoi manuel, rejeu) : elle apparaît tout de suite, **sans transition**, sur chaque panneau activé visé. Pendant ce temps, les changements faits dans l'admin sont enregistrés mais n'atteignent pas l'écran. Quand plus aucune alerte n'est active, le panneau revient à son affichage normal, en fondu.

- Plusieurs alertes actives : la plus grave s'affiche (`critical`, `warning`, `info`) ; à égalité, celle dont `occurred_at` est le plus récent. À sa résolution, la suivante prend sa place.
- Le texte affiché est le `title` (gabarit du module Alerte, taille adaptée) ; le `detail` n'est pas affiché. Le `title` n'est pas traduit : il s'affiche dans la langue où il a été envoyé, même sur un panneau réglé dans une autre langue.
- La couleur suit le niveau : `info` bleu, `warning` orange, `critical` rouge. Une alerte `critical` clignote par défaut (message environ 0,6 s, écran noir 0,4 s, réglable dans Configuration) ; `behavior` force le choix pour une alerte.
- Délai : environ une seconde. Un panneau hors ligne reprend directement son affichage normal à la reconnexion, sans repasser par une alerte résolue entre-temps.
- Le contenu « Alerte » d'un module n'est qu'un **gabarit** pour une information importante placée dans une playlist ; les alertes des émetteurs n'ont pas besoin de contenu.

### Consommation : échantillonnage et calculs

Les envois ne sont pas tous stockés : ceux d'un même émetteur, lieu et type qui tombent dans le même créneau (`CONSUMPTION_SAMPLE_INTERVAL`, 300 s) sont fusionnés en un échantillon. Les calculs se font à la demande (`App\Support\Consumption\ConsumptionStats`) :

| | `instant` (ex. W) | `index` (ex. kWh) |
| --- | --- | --- |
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
