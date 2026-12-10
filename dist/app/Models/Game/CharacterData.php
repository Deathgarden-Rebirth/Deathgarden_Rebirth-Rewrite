<?php

namespace App\Models\Game;

use App\Classes\Character\HunterItemConfig\HunterEmblems;
use App\Classes\Character\CharacterItemConfig;
use App\Enums\Game\Characters;
use App\Helper\Uuid\UuidHelper;
use App\Models\User\PlayerData;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\UuidInterface;

/**
 * @mixin IdeHelperCharacterData
 */
class CharacterData extends Model
{
    use HasFactory;

    protected $fillable = [
        'id',
        'character',
    ];

    protected $casts = [
        'character' => Characters::class,
    ];

    protected $attributes = [
        'readout_version' => 1,
    ];

    static ?LoggerInterface $resetItemsLogger = null;

    public function playerData(): BelongsTo
    {
        return $this->belongsTo(PlayerData::class);
    }

    public function equipment(): BelongsToMany
    {
        return $this->belongsToMany(CatalogItem::class,'character_data_equipment');
    }

    public function equippedPerks(): BelongsToMany
    {
        return $this->belongsToMany(CatalogItem::class,'character_data_equipped_perks');
    }

    public function equippedWeapons(): BelongsToMany
    {
        return $this->belongsToMany(CatalogItem::class,'character_data_equipped_weapons');
    }

    public function pickedChallenges(): HasMany
    {
        return $this->hasMany(PickedChallenge::class);
    }

    public function getPicketChallengeForItem(UuidInterface $uuid): Collection|PickedChallenge|null
    {
        $challenges = $this->pickedChallenges;

        return $challenges->firstWhere('catalog_item_id', '=', $uuid->toString());
    }

    public function addExperience(int $experienceToAdd, bool $save = true): CharacterData
    {
        $xpToReach = static::getExperienceForLevel($this->level);
        $this->experience += $experienceToAdd;

        // if we reached teh experience threshold, add a level to the character and faction
        // Set the new xp to reach and do it again if necessary.
        while ($this->experience >= $xpToReach) {
            ++$this->level;
            $this->experience -= $xpToReach;
            $this->playerData->addFactionExperience($this->character->getFaction());
            $xpToReach = static::getExperienceForLevel($this->level);

            if($save) {
                $this->playerData->save();
            }
        }

        return $this;
    }

    public static function getExperienceForLevel(int $level): int
    {
        --$level;
        // f(x) = 12500 + 20000x * 0.0004x
        return 12500 + (20000 * $level) * (0.0004 * $level);
    }

    public function validateEquippedItems(): void
    {
        /** @var CharacterItemConfig|string $itemConfigClass */
        $itemConfigClass = $this->character->getCharacter()->getItemConfigClass();

        $equippedPerks = UuidHelper::convertFromUuidToHexCollection($this->equippedPerks()->allRelatedIds());

        if($equippedPerks->count() > ($this->character->isHunter() ? CharacterItemConfig::HUNTER_EQUIPPED_PERK_COUNT : CharacterItemConfig::RUNNER_EQUIPPED_PERK_COUNT))
            $this->resetEquippedPerks($itemConfigClass);
        else {
            $allowedPerks = $itemConfigClass::getAllowedPerks();
            $hasUnAllowedPerks = count(array_diff($equippedPerks->toArray(), $allowedPerks)) > 0;

            if($hasUnAllowedPerks)
                $this->resetEquippedPerks($itemConfigClass);
        }

        $this->ensurePowerLevelsOwned($itemConfigClass);

        $equippedWeapons = UuidHelper::convertFromUuidToHexCollection($this->equippedWeapons()->allRelatedIds());

        if($equippedWeapons->count() > ($this->character->isHunter() ? CharacterItemConfig::HUNTER_EQUIPPED_WEAPON_COUNT : CharacterItemConfig::RUNNER_EQUIPPED_WEAPON_COUNT))
            $this->resetEquippedWeapons($itemConfigClass);
        else {
            $allowedWeapons = $itemConfigClass::getAllowedWeapons();
            $hasUnAllowedWeapons = count(array_diff($equippedWeapons->toArray(), $allowedWeapons)) > 0;

            if($hasUnAllowedWeapons)
                $this->resetEquippedWeapons($itemConfigClass);
            else
                $this->equipMaxPowerLevel();
        }

        $equippedEquipment = $this->equipment()->allRelatedIds();
        if($equippedEquipment->count() === 0)
            $this->resetEquipment($itemConfigClass);
        else {
            $this->replaceRetiredEmblems();
            $this->ensureEmblemEquipped($itemConfigClass);
        }
    }

    /**
     * Powers whose lower levels only exist so the menu can count the level (all levels are owned).
     * An equipped lower level is swapped for the top level.
     */
    protected const MAX_POWER_LEVEL = [
        // Degenerate bolt 001-009 -> RN_Weapon_Degenerate_T3 (level 10)
        'A0E5A056894C53526FC85FB4CA020600' => '980AF83AFF47B9089DF28091979FE589',
        'B0AC496AB94370D74927E08A1441D526' => '980AF83AFF47B9089DF28091979FE589',
        'E6F28061D84389202681D8A683772B36' => '980AF83AFF47B9089DF28091979FE589',
        '2789087A564E1D48BBCF6D86F0465739' => '980AF83AFF47B9089DF28091979FE589',
        '8D286CBEF34633C6E80007ADD2ED9BFC' => '980AF83AFF47B9089DF28091979FE589',
        '0B6A4C300C4D53DFB4822E80528B79BC' => '980AF83AFF47B9089DF28091979FE589',
        'C7C57C1B45486CC1CFFB7CBDD6C0E341' => '980AF83AFF47B9089DF28091979FE589',
        'D1A8EC86724386B7CCF215988FF3066C' => '980AF83AFF47B9089DF28091979FE589',
        '2B8FD6AF404948C1E5E8B9A114A0549F' => '980AF83AFF47B9089DF28091979FE589',
    ];

    /**
     * The menu shows a power's level as the highest level the player owns along the chain, so every level
     * of the chains above must be in the inventory (accounts created before a chain was added miss them).
     */
    protected function ensurePowerLevelsOwned(string|CharacterItemConfig $itemConfigClass): void
    {
        $chainIds = array_unique([...array_keys(static::MAX_POWER_LEVEL), ...array_values(static::MAX_POWER_LEVEL)]);
        $ids = array_values(array_intersect(array_map('strtoupper', $itemConfigClass::getDefaultWeapons()), $chainIds));
        if (count($ids) === 0)
            return;

        try {
            $this->playerData->inventory()->syncWithoutDetaching(UuidHelper::convertFromHexToUuidCollecton($ids, true));
        } catch (\Illuminate\Database\QueryException $e) {
            \Log::channel('single')->error($e->getMessage());
        }
    }

    protected function equipMaxPowerLevel(): void
    {
        $equipped = UuidHelper::convertFromUuidToHexCollection($this->equippedWeapons()->allRelatedIds());
        foreach ($equipped as $hexId) {
            $replacement = static::MAX_POWER_LEVEL[strtoupper($hexId)] ?? null;
            if ($replacement === null)
                continue;

            $this->equippedWeapons()->detach(UuidHelper::convertFromHexToUuidCollecton([$hexId]));
            if (!$equipped->contains(fn ($id) => strtoupper($id) === $replacement)) {
                $this->equippedWeapons()->attach(UuidHelper::convertFromHexToUuidCollecton([$replacement]));
                $equipped->push($replacement);
            }
        }
    }

    /**
     * Swaps retired duplicate emblems (see HunterEmblems::RETIRED) for the emblem that replaces them.
     */
    protected function replaceRetiredEmblems(): void
    {
        $equipped = UuidHelper::convertFromUuidToHexCollection($this->equipment()->allRelatedIds());
        foreach (HunterEmblems::RETIRED as $retired => $replacement) {
            if (!$equipped->contains(fn ($hexId) => strtoupper($hexId) === $retired))
                continue;

            $this->equipment()->detach(UuidHelper::convertFromHexToUuidCollecton([$retired]));
            if (!$equipped->contains(fn ($hexId) => strtoupper($hexId) === $replacement))
                $this->equipment()->attach(UuidHelper::convertFromHexToUuidCollecton([$replacement]));
        }
    }

    /**
     * Equips the character's default emblem when no emblem is equipped, e.g. after an older equipment update
     * from the client that did not contain the emblem.
     */
    protected function ensureEmblemEquipped(string|CharacterItemConfig $itemConfigClass): void
    {
        $equipped = UuidHelper::convertFromUuidToHexCollection($this->equipment()->allRelatedIds());
        if($equipped->contains(fn ($hexId) => HunterEmblems::isEmblem($hexId)))
            return;

        $defaultEmblems = array_values(array_filter(
            $itemConfigClass::getDefaultEquipment(),
            fn ($hexId) => HunterEmblems::isEmblem($hexId)
        ));

        if(count($defaultEmblems) === 0)
            return;

        $this->equipment()->attach(UuidHelper::convertFromHexToUuidCollecton($defaultEmblems));
    }

    protected function resetEquippedPerks(string|CharacterItemConfig $itemConfigClass): void
    {
        // Remove all equipped Perks and reset to default config
        $this->equippedPerks()->detach();
        $defaultPerkIds = UuidHelper::convertFromHexToUuidCollecton($itemConfigClass::getDefaultEquippedPerks());
        $this->equippedPerks()->attach($defaultPerkIds);

        $user = Auth::user();
        static::getResetItemsLogger()->warning(sprintf('User %s(%s) had unallowed Perks Equipped', $user->id, $user->last_known_username));
    }

    protected function resetEquippedWeapons(string|CharacterItemConfig $itemConfigClass): void
    {
        // Remove all equipped Weapons and reset to default config
        $this->equippedWeapons()->detach();
        $defaultWeaponIds = UuidHelper::convertFromHexToUuidCollecton($itemConfigClass::getDefaultEquippedWeapons());
        $this->equippedWeapons()->attach($defaultWeaponIds);

        $user = Auth::user();
        static::getResetItemsLogger()->warning(sprintf('User %s(%s) had unallowed Weapons Equipped', $user->id, $user->last_known_username));
    }

    protected function resetEquipment(string|CharacterItemConfig $itemConfigClass): void
    {
        // Remove all Equipment and reset to default config
        $this->equipment()->detach();
        $defaultEquipmentIds = UuidHelper::convertFromHexToUuidCollecton($itemConfigClass::getDefaultEquipment());
        $this->equipment()->attach($defaultEquipmentIds);

        $user = Auth::user();
        static::getResetItemsLogger()->warning(sprintf('User %s(%s) had unallowed Equipment Equipped', $user->id, $user->last_known_username));
    }

    protected static function getResetItemsLogger(): LoggerInterface
    {
        if(static::$resetItemsLogger === null) {
            static::$resetItemsLogger = Log::build([
                'driver' => 'single',
                'path' => storage_path('logs/resetEquippedItems.log'),
            ]);
        }

        return static::$resetItemsLogger;
    }

}
