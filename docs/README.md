# Documentation de l'API Beacon Pit

| Document | Pour qui | Contenu |
| --- | --- | --- |
| [`api-reference.md`](api-reference.md) | **Partie 1** : équipes et clients qui envoient des données (boutique, domotique, supervision, site de pixel art). **Partie 2** : l'administrateur | Partie 1 : ce qu'il faut envoyer sur chaque route (champs, limites, exemples de corps JSON, réponses, erreurs, bonnes pratiques). Partie 2 : créer un émetteur, rotation et expiration des clés, adresses autorisées, conservation des données, ce que le panneau fait des données |
| [`openapi.yaml`](openapi.yaml) | Outils (Postman, Swagger UI, générateurs de clients) | La partie 1 au format OpenAPI 3.1 |
| [`websocket-protocol.md`](websocket-protocol.md) | Qui écrit ou teste un **client de panneau** (Raspberry) | Connexion, authentification, messages `hello`, `display`, `clear`, `brightness`, `status`… avec des exemples. C'est la **référence unique** du protocole : le dépôt `beaconpit-node` y renvoie |
| [`filament-navigation.md`](filament-navigation.md) | Développement de l'admin | Groupes, libellés et ordre du menu |
| [`RUNBOOK.md`](RUNBOOK.md) | Exploitation (DevOps, astreinte) | Sauvegarde et restauration (MySQL, storage), procédure de reprise pas à pas, retour à l'image précédente par tag SHA, vérifications, RPO/RTO, risques de mise en production |

## Démarrer une intégration

1. Demander un émetteur et sa clé à l'administrateur.
2. Lire la partie 1 de `api-reference.md`, puis tester avec le script `post` de sa dernière section.
3. Facultatif : importer `openapi.yaml` dans Postman (Import → fichier) ou l'afficher avec `npx @redocly/cli preview-docs docs/openapi.yaml`.

## Règles

- Le **code fait foi** : `app/Http/Requests/*` pour l'API, `app/Support/Display/DisplayPayload.php` pour le protocole du panneau. En cas de désaccord, corriger le document.
- Un texte de l'admin s'écrit en français dans `__('…')` et se traduit dans `lang/{en,es,de,it}.json` (voir « Langues » dans le `README.md` du dépôt) ; les documents d'ici sont en français.
- Un changement de route, de champ ou de message s'accompagne de la mise à jour de `api-reference.md`, de `openapi.yaml` ou de `websocket-protocol.md`.
- Un changement du protocole du panneau touche aussi le dépôt `beaconpit-node` (son client) : modifier les deux, puis relancer `scripts/e2e-node-client.sh`.
