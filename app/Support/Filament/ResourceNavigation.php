<?php

namespace App\Support\Filament;

use Filament\Support\Icons\Heroicon;

/**
 * Conventions de navigation pour les futures Resources et Pages Filament.
 *
 * Copier les propriétés statiques correspondantes lors de la création de chaque
 * Resource (voir {@see docs/filament-navigation.md}).
 *
 * @phpstan-type NavigationConvention array{
 *     group: LedPanelNavigationGroup,
 *     label: string,
 *     sort: int,
 *     icon: Heroicon,
 *     kind: 'resource'|'page',
 * }
 */
final class ResourceNavigation
{
    /**
     * @return array<string, NavigationConvention>
     */
    public static function conventions(): array
    {
        return [
            'DisplayResource' => [
                'group' => LedPanelNavigationGroup::Administration,
                'label' => 'Displays',
                'sort' => 10,
                'icon' => Heroicon::OutlinedComputerDesktop,
                'kind' => 'resource',
            ],
            'ContentResource' => [
                'group' => LedPanelNavigationGroup::Administration,
                'label' => 'Contenus',
                'sort' => 20,
                'icon' => Heroicon::OutlinedDocumentText,
                'kind' => 'resource',
            ],
            'PlaylistResource' => [
                'group' => LedPanelNavigationGroup::Administration,
                'label' => 'Playlists',
                'sort' => 30,
                'icon' => Heroicon::OutlinedQueueList,
                'kind' => 'resource',
            ],
            'AlertResource' => [
                'group' => LedPanelNavigationGroup::Administration,
                'label' => 'Alertes',
                'sort' => 40,
                'icon' => Heroicon::OutlinedBell,
                'kind' => 'resource',
            ],
            'DisplayEventResource' => [
                'group' => LedPanelNavigationGroup::Donnees,
                'label' => 'Journal des diffusions',
                'sort' => 10,
                'icon' => Heroicon::OutlinedClipboardDocumentList,
                'kind' => 'resource',
            ],
            'OrderResource' => [
                'group' => LedPanelNavigationGroup::Donnees,
                'label' => 'Commandes',
                'sort' => 20,
                'icon' => Heroicon::OutlinedShoppingCart,
                'kind' => 'resource',
            ],
            'DisplayHistoryResource' => [
                'group' => LedPanelNavigationGroup::Donnees,
                'label' => 'Historique',
                'sort' => 30,
                'icon' => Heroicon::OutlinedClock,
                'kind' => 'resource',
            ],
            'UserResource' => [
                'group' => LedPanelNavigationGroup::Systeme,
                'label' => 'Utilisateurs',
                'sort' => 10,
                'icon' => Heroicon::OutlinedUsers,
                'kind' => 'resource',
            ],
            'AuthorizedSenderResource' => [
                'group' => LedPanelNavigationGroup::Systeme,
                'label' => 'Émetteurs',
                'sort' => 15,
                'icon' => Heroicon::OutlinedKey,
                'kind' => 'resource',
            ],
            'ConfigurationPage' => [
                'group' => LedPanelNavigationGroup::Systeme,
                'label' => 'Configuration',
                'sort' => 20,
                'icon' => Heroicon::OutlinedCog6Tooth,
                'kind' => 'page',
            ],
        ];
    }
}
