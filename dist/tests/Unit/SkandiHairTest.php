<?php

namespace Tests\Unit;

use App\Classes\Character\HunterItemConfig\HunterEmblems;
use App\Classes\Character\RunnerItemConfig\CharacterHair;
use App\Classes\Character\RunnerItemConfig\DeadfallHair;
use App\Classes\Character\RunnerItemConfig\SkandiHair;
use App\Enums\Game\Characters;
use PHPUnit\Framework\TestCase;

class SkandiHairTest extends TestCase
{
    private const HEAD = '82656C83D6075DE9BAF7D2878C2EE04F';

    public function test_ids_are_valid_and_unique(): void
    {
        $this->assertCount(6, SkandiHair::STYLES);
        $this->assertSame(DeadfallHair::COLORS, SkandiHair::COLORS);
        $this->assertSame([], array_intersect(DeadfallHair::STYLES, SkandiHair::STYLES));
        $this->assertCount(19, CharacterHair::ofEveryone());
        $this->assertContains(SkandiHair::DEFAULT_STYLE, SkandiHair::STYLES);
        $this->assertContains(SkandiHair::DEFAULT_COLOR, SkandiHair::COLORS);

        foreach (SkandiHair::all() as $hexId) {
            $this->assertMatchesRegularExpression('/^[0-9A-F]{32}$/', $hexId);
            $this->assertFalse(HunterEmblems::isEmblem($hexId));
        }
    }

    public function test_every_character_has_its_own_set(): void
    {
        $sets = [];
        foreach (Characters::cases() as $character) {
            $hair = $character->getCharacter()->getItemConfigClass()::getHair();
            if ($hair !== null)
                $sets[$character->value] = $hair;
        }

        $this->assertSame(SkandiHair::class, $sets['Skandi']);
        $this->assertCount(2, $sets);
        $this->assertEqualsCanonicalizing(CharacterHair::SETS, array_values($sets));
    }

    public function test_missing_hair_is_filled_with_what_is_equipped_or_the_default(): void
    {
        $bob = SkandiHair::STYLES[1];
        $red = SkandiHair::COLORS[5];

        $this->assertSame([self::HEAD, SkandiHair::DEFAULT_STYLE, SkandiHair::DEFAULT_COLOR], SkandiHair::complete([self::HEAD]));
        $this->assertSame([self::HEAD, $bob, $red], SkandiHair::complete([self::HEAD], [$red, $bob, self::HEAD]));
        $this->assertSame([self::HEAD, $bob, $red], SkandiHair::complete([self::HEAD, strtolower($bob)], [$red, SkandiHair::DEFAULT_STYLE]));
    }

    public function test_hairstyles_of_the_other_character_are_removed(): void
    {
        $this->assertSame(
            [self::HEAD, SkandiHair::DEFAULT_STYLE, SkandiHair::DEFAULT_COLOR],
            SkandiHair::complete([self::HEAD, strtolower(DeadfallHair::STYLES[2])], DeadfallHair::STYLES)
        );
        $this->assertSame(
            [DeadfallHair::DEFAULT_STYLE, DeadfallHair::DEFAULT_COLOR],
            DeadfallHair::complete([SkandiHair::STYLES[2]], SkandiHair::STYLES)
        );
    }
}
