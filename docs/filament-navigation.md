# Navigation Filament — Beacon Pit API

Ce document décrit la structure de navigation prévue pour l’administration. **Seules les entrées dont la Resource ou la Page existe apparaissent dans Filament** ; les groupes vides ne sont pas affichés.

## Groupes (ordre)

1. **Diffusion** — panneaux, contenus, playlists, compositions, alertes  
2. **Données** — événements, commandes, historique des affichages  
3. **Système** — utilisateurs, configuration  

L’ordre des groupes est défini par l’enum `App\Support\Filament\BeaconPitNavigationGroup` et enregistré sur le panel admin.

## Conventions par entrée

Référence centralisée : `App\Support\Filament\ResourceNavigation::conventions()`.

Lors de la création d’une Resource Filament, appliquer par exemple :

```php
use App\Support\Filament\BeaconPitNavigationGroup;
use Filament\Support\Icons\Heroicon;

protected static string | UnitEnum | null $navigationGroup = BeaconPitNavigationGroup::Diffusion;

protected static ?string $navigationLabel = 'Panneaux';

protected static ?int $navigationSort = 10;

protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedComputerDesktop;
```

### Diffusion

| Entrée | Label | Sort | Icône Heroicon |
|---------------|-------|------|----------------|
| `DisplayResource` | Panneaux | 10 | `OutlinedComputerDesktop` |
| `ContentResource` | Contenus | 20 | `OutlinedDocumentText` |
| `PlaylistResource` | Playlists | 30 | `OutlinedQueueList` |
| `AlertResource` | Alertes | 40 | `OutlinedBell` |

### Données

| Entrée | Label | Sort | Icône Heroicon |
|---------------|-------|------|----------------|
| `DisplayEventResource` | Journal des diffusions | 10 | `OutlinedClipboardDocumentList` |
| `OrderResource` | Commandes | 20 | `OutlinedShoppingCart` |
| `DisplayHistoryResource` | Historique | 30 | `OutlinedClock` |

### Système

| Entrée | Label | Sort | Icône Heroicon |
|---------------|-------|------|----------------|
| `UserResource` | Utilisateurs | 10 | `OutlinedUsers` |
| `AuthorizedSenderResource` | Émetteurs | 15 | `OutlinedKey` |
| `ConfigurationPage` (Page Filament) | Configuration | 20 | `OutlinedCog6Tooth` |
| `AuditLogResource` | Journal des actions | 30 | `OutlinedShieldCheck` |

## Dashboard

Page : `App\Filament\Pages\Dashboard`.

Widgets implémentés : statistiques (`PanelStatsOverview`), état des displays (`DisplaysStatusTable`), displays hors ligne (`OfflineDisplaysAlert`), activité récente (`RecentActivityTable`).

## Pages placeholder

Ne pas ajouter de Page Filament tant qu’elle n’a pas de contenu utile (ex. **Configuration** : à créer avec la fonctionnalité associée).
