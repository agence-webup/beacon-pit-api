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
 *     group: BeaconPitNavigationGroup,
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
                'group' => BeaconPitNavigationGroup::Diffusion,
                'label' => __('Panneaux'),
                'sort' => 10,
                'icon' => Heroicon::OutlinedComputerDesktop,
                'kind' => 'resource',
            ],
            'ContentResource' => [
                'group' => BeaconPitNavigationGroup::Diffusion,
                'label' => __('Contenus'),
                'sort' => 20,
                'icon' => Heroicon::OutlinedDocumentText,
                'kind' => 'resource',
            ],
            'PlaylistResource' => [
                'group' => BeaconPitNavigationGroup::Diffusion,
                'label' => __('Playlists'),
                'sort' => 30,
                'icon' => Heroicon::OutlinedQueueList,
                'kind' => 'resource',
            ],
            'AlertResource' => [
                'group' => BeaconPitNavigationGroup::Diffusion,
                'label' => __('Alertes'),
                'sort' => 40,
                'icon' => Heroicon::OutlinedBell,
                'kind' => 'resource',
            ],
            'DisplayEventResource' => [
                'group' => BeaconPitNavigationGroup::Donnees,
                'label' => __('Journal des diffusions'),
                'sort' => 10,
                'icon' => Heroicon::OutlinedClipboardDocumentList,
                'kind' => 'resource',
            ],
            'OrderResource' => [
                'group' => BeaconPitNavigationGroup::Donnees,
                'label' => __('Commandes'),
                'sort' => 20,
                'icon' => Heroicon::OutlinedShoppingCart,
                'kind' => 'resource',
            ],
            'DisplayHistoryResource' => [
                'group' => BeaconPitNavigationGroup::Donnees,
                'label' => __('Historique'),
                'sort' => 30,
                'icon' => Heroicon::OutlinedClock,
                'kind' => 'resource',
            ],
            'UserResource' => [
                'group' => BeaconPitNavigationGroup::Systeme,
                'label' => __('Utilisateurs'),
                'sort' => 10,
                'icon' => Heroicon::OutlinedUsers,
                'kind' => 'resource',
            ],
            'AuthorizedSenderResource' => [
                'group' => BeaconPitNavigationGroup::Systeme,
                'label' => __('Émetteurs'),
                'sort' => 15,
                'icon' => Heroicon::OutlinedKey,
                'kind' => 'resource',
            ],
            'AuditLogResource' => [
                'group' => BeaconPitNavigationGroup::Systeme,
                'label' => __('Journal des actions'),
                'sort' => 30,
                'icon' => Heroicon::OutlinedShieldCheck,
                'kind' => 'resource',
            ],
            'ConfigurationPage' => [
                'group' => BeaconPitNavigationGroup::Systeme,
                'label' => __('Configuration'),
                'sort' => 20,
                'icon' => Heroicon::OutlinedCog6Tooth,
                'kind' => 'page',
            ],
        ];
    }
}
