<?php

namespace Tests\Unit;

use App\Classes\Character\HunterItemConfig\HunterEmblems;
use App\Classes\Character\RunnerItemConfig\DeadfallHair;
use PHPUnit\Framework\TestCase;

class DeadfallHairTest extends TestCase
{
    private const HEAD = '5E9C4E036A3A873BC3B5D7C3550525FF';

    public function test_ids_are_valid_and_unique(): void
    {
        $this->assertCount(6, DeadfallHair::STYLES);
        $this->assertCount(7, DeadfallHair::COLORS);
        $this->assertCount(13, array_unique(DeadfallHair::all()));
        $this->assertContains(DeadfallHair::DEFAULT_STYLE, DeadfallHair::STYLES);
        $this->assertContains(DeadfallHair::DEFAULT_COLOR, DeadfallHair::COLORS);

        foreach (DeadfallHair::all() as $hexId) {
            $this->assertMatchesRegularExpression('/^[0-9A-F]{32}$/', $hexId);
            $this->assertFalse(HunterEmblems::isEmblem($hexId));
        }
    }

    public function test_missing_hair_is_filled_with_what_is_equipped_or_the_default(): void
    {
        $afro = DeadfallHair::STYLES[5];
        $red = DeadfallHair::COLORS[5];

        $this->assertSame([self::HEAD, DeadfallHair::DEFAULT_STYLE, DeadfallHair::DEFAULT_COLOR], DeadfallHair::complete([self::HEAD]));
        $this->assertSame([self::HEAD, $afro, $red], DeadfallHair::complete([self::HEAD], [$red, $afro, self::HEAD]));
        $this->assertSame([self::HEAD, $afro, DeadfallHair::DEFAULT_COLOR], DeadfallHair::complete([$afro, self::HEAD]));
    }

    public function test_new_hair_replaces_the_equipped_one(): void
    {
        [$veryShort, , $punk] = DeadfallHair::STYLES;
        [$auburn, $black] = DeadfallHair::COLORS;

        $this->assertSame([$punk, $auburn], DeadfallHair::complete([strtolower($punk)], [$veryShort, $auburn]));
        $this->assertSame([$punk, $black], DeadfallHair::complete([$veryShort, $punk, $auburn, $black], [$veryShort, $auburn]));
        $this->assertSame([$veryShort, $auburn], DeadfallHair::complete([$veryShort, $auburn], [$veryShort, $auburn]));
    }
}
