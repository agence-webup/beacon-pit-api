<?php

namespace Tests\Unit;

use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\Filament\ResourceNavigation;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ResourceNavigationTest extends TestCase
{
    #[Test]
    public function navigation_groups_are_ordered_for_the_admin_panel(): void
    {
        $cases = BeaconPitNavigationGroup::cases();

        $this->assertSame('Administration', $cases[0]->getLabel());
        $this->assertSame('Données', $cases[1]->getLabel());
        $this->assertSame('Système', $cases[2]->getLabel());
    }

    #[Test]
    public function future_resource_conventions_use_unique_sort_keys_within_each_group(): void
    {
        $byGroup = [];

        foreach (ResourceNavigation::conventions() as $convention) {
            $group = $convention['group']->value;
            $byGroup[$group][] = $convention['sort'];
        }

        foreach ($byGroup as $sorts) {
            $this->assertSame(count($sorts), count(array_unique($sorts)));
        }
    }
}
