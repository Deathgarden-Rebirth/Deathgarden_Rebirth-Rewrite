<?php

namespace Tests\Unit;

use App\Classes\Character\HunterItemConfig\HunterEmblems;
use App\Enums\Game\Hunter;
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

    public function test_basic_emblems_can_be_equipped_and_every_hunter_gets_them(): void
    {
        $this->assertCount(5, HunterEmblems::OWNED);

        foreach (HunterEmblems::OWNED as $hexId) {
            $this->assertMatchesRegularExpression('/^[0-9A-F]{32}$/', $hexId);
            $this->assertTrue(HunterEmblems::isEmblem($hexId));
            $this->assertArrayNotHasKey($hexId, HunterEmblems::RETIRED);
        }

        foreach (Hunter::cases() as $hunter)
            $this->assertSame([], array_diff(HunterEmblems::OWNED, $hunter->getItemConfigClass()::getDefaultCustomizations()));
    }

    public function test_reserved_emblems_are_everything_except_the_default_and_basic_ones(): void
    {
        $this->assertCount(32, array_unique(HunterEmblems::reserved()));
        $this->assertSame([], array_intersect(HunterEmblems::reserved(), [HunterEmblems::DEFAULT_EMBLEM, ...HunterEmblems::OWNED]));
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

    public function test_only_one_emblem_stays_and_a_real_one_wins_over_no_emblem(): void
    {
        $none = HunterEmblems::DEFAULT_EMBLEM;
        [$charm, $other] = HunterEmblems::WEAPON_CHARMS;
        $head = '00000000000000000000000000000001';

        $this->assertSame([$head, $charm], HunterEmblems::keepOne([$none, $head, $charm]));
        $this->assertSame([$head, $charm], HunterEmblems::keepOne([$charm, $head, $none, $other]));
        $this->assertSame([$head, $none], HunterEmblems::keepOne([$head, $none]));
        $this->assertSame([$head, $charm], HunterEmblems::keepOne([$head, $charm]));
        $this->assertSame([$head], HunterEmblems::keepOne([$head]));
    }
}
