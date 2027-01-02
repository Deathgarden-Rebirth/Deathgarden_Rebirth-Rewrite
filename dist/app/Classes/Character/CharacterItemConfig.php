<?php

namespace App\Classes\Character;

use App\Classes\Character\RunnerItemConfig\CharacterHair;
use Illuminate\Support\Arr;
use Ramsey\Uuid\Type\Hexadecimal;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

abstract class CharacterItemConfig
{
    const RUNNER_EQUIPPED_PERK_COUNT = 2;

    const RUNNER_EQUIPPED_WEAPON_COUNT = 1;

    const HUNTER_EQUIPPED_PERK_COUNT = 2;

    const HUNTER_EQUIPPED_WEAPON_COUNT = 2;

    protected static string $characterId;

    protected static array $defaultEquippedPerks;

    protected static array $defaultEquippedWeapons;

    protected static array $defaultEquipment;

    protected static array $defaultEquippedBonuses;

    protected static array $defaultEquippedPowers = [];

    /**
     * Cosmetics every player owns for this character without equipping them (e.g. emblems)
     *
     * @var array
     */
    protected static array $defaultCustomizations = [];

    /**
     * Hairstyles and hair colors of a character with an Appearance tab.
     *
     * @var class-string<CharacterHair>|null
     */
    protected static ?string $hair = null;

    /**
     * additional perks for Runners and Equipped Powers for Hunters
     *
     * @var array
     */
    protected static array $additionalPerks;

    protected static array $additionalWeapons;

    protected static array $additionalPowers = [];

    public static function getCharacterId(): UuidInterface
    {
        return Uuid::fromHexadecimal(new Hexadecimal(static::$characterId));
    }

    public static function getDefaultEquippedPerks(): array
    {
        return static::$defaultEquippedPerks;
    }

    public static function getDefaultEquippedWeapons(): array
    {
        return [
            ...static::$defaultEquippedWeapons,
        ];
    }

    public static function getDefaultEquipment(): array
    {
        return static::$defaultEquipment;
    }

    public static function getDefaultCustomizations(): array
    {
        return static::$defaultCustomizations;
    }

    /**
     * @return class-string<CharacterHair>|null
     */
    public static function getHair(): ?string
    {
        return static::$hair;
    }

    public static function getDefaultEquippedBonuses(): array
    {
        return static::$defaultEquippedBonuses;
    }

    public static function getDefaultPowers(): array
    {
        return [
            ...static::$defaultEquippedPowers,
            ...static::$additionalPowers,
        ];
    }

    public static function getDefaultWeapons(): array {
        return [
            ...static::$defaultEquippedWeapons,
            ...static::$additionalWeapons,
        ];
    }

    public static function getAllowedPerks(): array
    {
        return [...static::$additionalPerks, ...static::$defaultEquippedPerks];
    }

    public static function getAllowedWeapons(): array
    {
        return [...static::$additionalWeapons, ...static::$defaultEquippedWeapons];
    }

    public static function getAllItems(): array
    {
        return [
            ...static::$additionalPowers,
            ...static::$defaultEquippedPerks,
            ...static::$defaultEquippedWeapons,
            ...static::$defaultEquipment,
            ...static::$defaultEquippedBonuses,
            ...static::$defaultEquippedPowers,
            ...static::$additionalPerks,
            ...static::$additionalWeapons,
            static::$characterId,
        ];
    }
}