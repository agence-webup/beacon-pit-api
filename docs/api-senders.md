# API d'ingestion — émetteurs autorisés

Les systèmes externes (sites revendeurs, site de l'agence, domotique…) poussent leurs données par HTTP. Chacun est un **émetteur autorisé** (`authorized_senders`) avec **sa propre clé** et la liste des endpoints qu'il peut appeler.

## Créer un émetteur

```bash
./vendor/bin/sail artisan sender:create "Revendeur Paris" --type=reseller --ability=orders --ability=alerts
```

La clé (`lps_…`) est affichée **une seule fois** ; seul son hash SHA-256 est stocké. Types : `reseller`, `agency`, `home`, `other`. Abilities : `orders`, `alerts`, `consumption`, `pixel-art` (par défaut : toutes). Régénérer une clé : `AuthorizedSender::generateToken()` (l'ancienne cesse de fonctionner). Désactiver un émetteur : `enabled = false`.

## Authentification

`Authorization: Bearer <clé>` — `401` clé inconnue/émetteur désactivé, `403` ability manquante, `422` payload invalide. L'origine de chaque donnée est l'émetteur de la clé : elle n'est jamais lue dans le payload.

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
  "level": "critical",
  "title": "Paiement en échec",
  "detail": "Le module de paiement ne répond plus.",
  "occurred_at": "2026-10-01T14:30:00+02:00"
}
```

`level` : `info` | `warning` | `critical`. `title` (≤120 car., affiché sur le panneau). `detail` et `occurred_at` optionnels (défaut : maintenant). Réponse `201 {"id": 1}`.

## POST /api/consumption — ability `consumption`

```json
{
  "location": "Salon",
  "kind": "electricity",
  "value": 1.25,
  "unit": "kWh",
  "measured_at": "2026-10-01T14:30:00+02:00"
}
```

`kind` : `electricity` (défaut) | `water` | `gas`. `unit` optionnel (défaut `kWh` pour l'électricité, `m3` sinon). `measured_at` optionnel (défaut : maintenant). Réponse `201 {"id": 1}`.

## POST /api/pixel-art — ability `pixel-art`

Inchangé côté payload (`drawing`). Il utilise désormais la clé d'un émetteur autorisé : l'ancienne variable `PIXEL_ART_TOKEN` n'est plus lue.
