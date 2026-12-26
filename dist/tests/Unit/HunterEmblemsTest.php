<?php

namespace Tests\Unit;

use App\Classes\Character\HunterItemConfig\HunterEmblems;
use PHPUnit\Framework\TestCase;

class HunterEmblemsTest extends TestCase
{
    public function test_weapon_charms_can_be_equipped_and_are_not_retired(): void
    {
        $this->assertNotEmpty(HunterEmblems::WEAPON_CHARMS);

        foreach (HunterEmblems::WEAPON_CHARMS as $hexId) {
            $this->assertMatchesRegularExpression('/^[0-9A-F]{32}$/', $hexId);
            $this->assertTrue(HunterEmblems::isEmblem($hexId));
            $this->assertTrue(HunterEmblems::isEmblem(strtolower($hexId)));
            $this->assertArrayNotHasKey($hexId, HunterEmblems::RETIRED);
        }
    }

    public function test_weapon_charms_are_not_given_to_everyone(): void
    {
        $this->assertSame([], array_intersect(HunterEmblems::WEAPON_CHARMS, [HunterEmblems::DEFAULT_EMBLEM, ...HunterEmblems::OWNED]));
    }

    public function test_retired_emblems_are_replaced_by_an_emblem_that_can_be_equipped(): void
    {
        foreach (HunterEmblems::RETIRED as $retired => $replacement) {
            $this->assertFalse(HunterEmblems::isEmblem($retired));
            $this->assertTrue(HunterEmblems::isEmblem($replacement));
        }
    }
}
