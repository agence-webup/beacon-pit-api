# Protocole WebSocket du panneau (v1)

Ce document décrit ce que le **Raspberry** (client Node.js, dépôt `beaconpit-node`) et le **serveur Laravel** s'échangent. Il s'adresse à ceux qui écrivent ou testent un client de panneau. Les systèmes externes (boutique, domotique…) n'ont rien à voir ici : ils utilisent l'API HTTP décrite dans [`api-reference.md`](api-reference.md).

Le contrat est implémenté des deux côtés : serveur dans `app/Support/Display/` (`DisplayWebSocketSession`, `DisplayPayload`), client dans `beacon-pit-node/src/`. La version décrite est `protocol_version: 1`.

## Connexion

| Élément | Valeur |
| --- | --- |
| URL | `wss://<domaine>/ws` en production, `ws://<ip>:8080/ws` en développement |
| Port et chemin | `DISPLAY_WS_PORT` (8080) et `DISPLAY_WS_PATH` (`/ws`) |
| Format | Trames **texte** contenant un objet JSON |
| Qui initie | Le Raspberry (il se reconnecte seul après une coupure : 3 s, puis 30 s doublant jusqu'à 10 min après un refus `Unauthorized`, pour ne pas être banni) |

En production le chiffrement est obligatoire : le jeton circule dans le message `hello`, et le client Node refuse `ws://` quand `NODE_ENV=production`.

### Délais et protections du serveur

| Règle | Valeur par défaut |
| --- | --- |
| Envoyer la requête d'upgrade WebSocket | 5 s (`DISPLAY_WS_HANDSHAKE_TIMEOUT`) |
| Envoyer un `hello` valide après l'ouverture | 10 s (`DISPLAY_WS_AUTH_TIMEOUT`) ; sinon la socket est fermée |
| Ping applicatif du serveur | toutes les 30 s (`DISPLAY_WS_PING_INTERVAL`) |
| Connexions simultanées | 256 au plus ; 10 par adresse IP tant qu'elles ne sont pas authentifiées |
| Bannissement | 5 `hello` refusés en 60 s : l'adresse est refusée 5 minutes |
| Connexion muette | Un socket authentifié qui n'envoie rien pendant 3 intervalles de ping (90 s) est fermé : une liaison à moitié morte (Wi-Fi coupé sans fermeture TCP) ne reste pas ouverte à côté de sa remplaçante |
| Même panneau, deux sockets | Quand un panneau se reconnecte, son ancien socket est fermé ; seul le dernier reçoit les messages |
| Taille côté Pi | Le client Node refuse un message de plus de 1 Mio et un `display` de plus de `width × height` pixels (`Too many pixels`) |

Une erreur d'authentification est suivie de la fermeture de la connexion par le serveur. Les champs inconnus sont ignorés (le protocole peut évoluer sans casser un ancien client).

## Vue d'ensemble des messages

Tous les messages portent `type` et `protocol_version` (sauf indication). Un message avec une autre `protocol_version` est ignoré (ou refusé pour `hello`).

| `type` | Sens | Rôle |
| --- | --- | --- |
| `hello` | Pi → Laravel | S'identifier (premier message obligatoire) |
| `hello.ack` | Laravel → Pi | Identification acceptée |
| `display` | Laravel → Pi | Afficher une image (ou une alerte) |
| `clear` | Laravel → Pi | Effacer le panneau |
| `brightness` | Laravel → Pi | Régler la luminosité |
| `display.ack` | Pi → Laravel | Accuser réception d'un `display`, `clear` ou `brightness` |
| `status` | Pi → Laravel | Rapport d'état, chaque minute |
| `ping` / `pong` | les deux | Vérifier que la liaison vit |
| `error` | les deux | Signaler une erreur |

## Messages

### `hello` (Pi → Laravel)

```json
{
  "type": "hello",
  "protocol_version": 1,
  "identifier": "panel-64x32",
  "token": "7f3c…clé-du-panneau…"
}
```

`identifier` est l'identifiant du panneau dans l'admin ; `token` sa clé (affichée une seule fois à la génération, jamais écrite dans les journaux). Un panneau désactivé, une clé fausse ou expirée donnent `error` puis la fermeture.

### `hello.ack` (Laravel → Pi)

```json
{ "type": "hello.ack", "protocol_version": 1, "display_id": 1 }
```

Le panneau passe « en ligne » dans l'admin. Laravel envoie ensuite l'état courant : la luminosité voulue et l'image à afficher (une alerte active en priorité, sinon le contenu ou la playlist en cours, sinon un `clear`).

### `display` (Laravel → Pi)

Le message ne porte **aucune langue** : les textes sont déjà dessinés en pixels, dans la langue du panneau (réglage `locale` du display côté Laravel). Le client n'a rien à connaître ni à traduire ; `name` est le nom du contenu tel qu'il est saisi dans l'admin.

```json
{
  "type": "display",
  "protocol_version": 1,
  "id": "3b0e5a52-8f0c-4a3e-9d52-5f3f6c3d2b11",
  "mode": "DISPLAY",
  "duration": 30,
  "name": "Démo · Date/heure · heure",
  "transition": { "type": "slide", "direction": "left", "duration_ms": 500 },
  "width": 64,
  "height": 32,
  "pixels": [
    [10, 5, "#FF0000"],
    [11, 5, "#FF0000"],
    [12, 5, "#00B4FF"]
  ]
}
```

| Champ | Règle |
| --- | --- |
| `id` | UUID, nouveau à chaque envoi (un rejeu a aussi un nouvel `id`). Sert à l'acquittement. |
| `mode` | `DISPLAY` (contenu normal) ou `ALERT` (alerte, jamais animée). |
| `duration` | Secondes. **Informatif** : le Pi ne change pas d'écran à l'échéance, c'est Laravel qui enchaîne. `86400` signifie « jusqu'au prochain message ». |
| `name` | Facultatif. Nom du contenu, utilisé seulement pour les journaux du Pi. |
| `transition` | Facultatif, voir ci-dessous. |
| `blink` | Facultatif, voir ci-dessous. Uniquement pour les alertes. |
| `width`, `height` | Doivent valoir **64** et **32** (la matrice). |
| `pixels` | Liste de `[x, y, "#RRGGBB"]` ; `x` de 0 à 63, `y` de 0 à 31. Les pixels absents sont **noirs**. `#RRGGBBAA` est accepté (l'alpha module l'intensité sur fond noir). |

Un `display` **remplace entièrement** l'écran précédent. Un `display` invalide est refusé par le Pi avec un `error` ; il garde alors l'image précédente.

#### `transition` (facultatif, sur `display` et `clear`)

```json
{ "type": "fade", "duration_ms": 400 }
```

```json
{ "type": "slide", "direction": "up", "duration_ms": 500 }
```

- `type` : `fade` (fondu) ou `slide` (glissement). `direction` : `left` (défaut), `right`, `up`, `down` ; ignorée pour `fade`.
- `duration_ms` : de 50 à 5000, `500` par défaut.
- Absente ou invalide : l'image est remplacée d'un coup (une transition invalide n'empêche jamais l'affichage).
- Laravel n'en met pas sur les alertes ni sur un simple rafraîchissement du même contenu (horloge, météo).

#### `blink` (facultatif, sur `display`)

```json
{ "on_ms": 600, "off_ms": 400 }
```

Le Pi affiche l'image `on_ms`, éteint le panneau `off_ms`, et recommence jusqu'à l'arrivée d'un autre message. Durées de 100 à 5000 ms. Un `blink` invalide est ignoré (image fixe).

### `clear` (Laravel → Pi)

```json
{
  "type": "clear",
  "protocol_version": 1,
  "id": "9f1c2d44-3f4e-4a07-8d8e-0a8f9e6b7c10",
  "transition": { "type": "fade", "duration_ms": 400 }
}
```

Éteint tous les pixels (`transition` facultative : fondu vers le noir).

### `brightness` (Laravel → Pi)

```json
{
  "type": "brightness",
  "protocol_version": 1,
  "id": "0d7c1b0e-6a8c-42a1-b6b3-2f6a4d1c9e55",
  "brightness": 60
}
```

Entier de 0 à 100 (%). `0` éteint le panneau en **gardant la dernière image**, réaffichée au retour de la lumière. Laravel décide de la valeur (réglage du panneau, plage horaire de nuit) et la renvoie à chaque connexion. Le changement s'applique tout de suite à l'image affichée.

### `display.ack` (Pi → Laravel)

```json
{
  "type": "display.ack",
  "protocol_version": 1,
  "id": "3b0e5a52-8f0c-4a3e-9d52-5f3f6c3d2b11"
}
```

Envoyé dès que le message est **validé** (sans attendre la fin d'une animation). L'`id` est celui du message acquitté.

### `status` (Pi → Laravel)

Envoyé après `hello.ack`, puis **toutes les minutes** tant que la connexion est ouverte.

```json
{
  "type": "status",
  "protocol_version": 1,
  "app_version": "1.0.0",
  "node_version": "v24.21.0",
  "uptime_seconds": 5479,
  "led_enabled": true,
  "brightness": 100,
  "last_error": {
    "message": "Invalid display: pixel out of bounds",
    "at": "2026-10-13T09:41:54.622Z"
  }
}
```

`last_error` vaut `null` tant qu'aucune erreur de rendu n'a eu lieu depuis le démarrage. `led_enabled` est `false` en mode logiciel (sans matrice). Laravel garde la dernière valeur de chaque champ (tronquée et bornée), l'affiche sur la fiche du panneau et le tableau de bord, et ajoute une ligne à l'activité récente pour chaque **nouvelle** erreur. Le jeton n'est jamais inclus. Un `status` compte comme une preuve d'activité (il évite le passage « hors ligne »).

### `ping` et `pong`

```json
{ "type": "ping", "protocol_version": 1 }
```

```json
{ "type": "pong", "protocol_version": 1 }
```

Chaque `ping` reçoit un `pong`, dans les deux sens. Le serveur envoie un `ping` toutes les 30 s ; le Pi répond. Sans aucune activité du Pi (`pong`, `status`, acquittement), le tableau de bord le marque « Hors ligne » au bout d'une à deux minutes.

### `error` (les deux sens)

Refus d'authentification (Laravel → Pi, avant fermeture) :

```json
{ "type": "error", "protocol_version": 1, "message": "Unauthorized" }
```

Le même message coupe une connexion déjà ouverte quand le panneau n'a plus le droit d'y rester (vérifié toutes les 5 s). Un champ `reason` précise alors pourquoi : `disabled` (panneau désactivé), `deleted` (supprimé), `token_expired` (jeton expiré) ou `token_replaced` (jeton régénéré). Il est absent d'un refus au `hello`.

```json
{ "type": "error", "protocol_version": 1, "message": "Unauthorized", "reason": "disabled" }
```

Image refusée par le Pi (Pi → Laravel) :

```json
{
  "type": "error",
  "protocol_version": 1,
  "id": "3b0e5a52-8f0c-4a3e-9d52-5f3f6c3d2b11",
  "message": "Invalid display: pixel out of bounds"
}
```

`id` est présent quand l'erreur concerne un message précis. Une erreur du Pi laisse la socket ouverte ; l'image précédente reste affichée.

## Déroulé typique

```text
Pi      → Laravel   hello
Laravel → Pi        hello.ack
Laravel → Pi        brightness      (luminosité courante)
Pi      → Laravel   display.ack
Laravel → Pi        display         (état courant : contenu, alerte ou clear)
Pi      → Laravel   display.ack
Pi      → Laravel   status          (puis chaque minute)
… un envoi depuis l'admin, une alerte reçue par l'API, un changement de playlist :
Laravel → Pi        display
Pi      → Laravel   display.ack
```

Si la liaison est perdue plus de `OFFLINE_BLANK_DELAY_SECONDS` (120 s par défaut, `0` pour désactiver) le Pi éteint le panneau ; à la reconnexion Laravel renvoie l'état courant (une alerte résolue entre-temps n'est pas réaffichée).

## Tester sans Laravel

Le client Node expose, **en développement uniquement** (`HTTP_ENABLED=true`, refusé en production), un point d'entrée local `POST http://127.0.0.1:3000/display` qui prend le même corps qu'un message `display` et répond `{"type":"display.ack","id":"…"}` (`200`) ou `{"type":"error","message":"…"}` (`400`). Voir `beacon-pit-node/docs/postman-display.md`.

Côté serveur, `./vendor/bin/sail artisan display:send <identifiant> <contenu> [--duration=15]` envoie un contenu à un panneau connecté. Le test de bout en bout avec le vrai client Node : `./scripts/e2e-node-client.sh` (voir le README).
