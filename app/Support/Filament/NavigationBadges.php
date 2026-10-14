<?php

namespace App\Support\Filament;

use Filament\Facades\Filament;
use Filament\Resources\Resource;

/**
 * The counters of the admin menu, rendered the way Filament renders them, for the page to swap in without a reload.
 */
final class NavigationBadges
{
    /**
     * @return array<string, string> The URL of each menu entry of the current panel that the user can see, and the
     *                               HTML of its counter (empty when it has none).
     */
    public static function render(): array
    {
        $badges = [];

        /** @var class-string<resource> $resource */
        foreach (Filament::getCurrentOrDefaultPanel()->getResources() as $resource) {
            if (! $resource::shouldRegisterNavigation() || ! $resource::canAccess()) {
                continue;
            }

            $badge = $resource::getNavigationBadge();

            $badges[$resource::getNavigationUrl()] = blank($badge) ? '' : trim(view('filament.navigation.badge', [
                'badge' => $badge,
                'color' => $resource::getNavigationBadgeColor(),
                'tooltip' => $resource::getNavigationBadgeTooltip(),
            ])->render());
        }

        return $badges;
    }
}
