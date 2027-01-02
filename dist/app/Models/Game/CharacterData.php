<?php

namespace App\Models\Game;

use App\Classes\Character\HunterItemConfig\HunterEmblems;
use App\Classes\Character\CharacterItemConfig;
use App\Classes\Character\RunnerItemConfig\CharacterHair;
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

    // Same as the defaults of the table: a row that was just created for a new character does not know those yet
    protected $attributes = [
        'experience' => 0,
        'level' => 1,
        'prestige_level' => 0,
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
            $this->removeExtraEmblems();
            $this->ensureEmblemEquipped($itemConfigClass);
        }

        if($itemConfigClass::getHair() !== null)
            $this->ensureHairEquipped($itemConfigClass::getHair());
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
        // Blind bolt 001-009 -> RN_Weapon_Blind_T3 (level 10)
        '1FABFAF6C6453D3F8D56F29C7BF0EA13' => '034E7E491F4CAB9EB7DC1EB685E49907',
        '3EBC85D1FC4DAD677BE2EF9586403F3B' => '034E7E491F4CAB9EB7DC1EB685E49907',
        '8A8006EB324404A0E256A2B29B074CCC' => '034E7E491F4CAB9EB7DC1EB685E49907',
        'AEF37D45414DD23E22D4EEAAC11BBA5E' => '034E7E491F4CAB9EB7DC1EB685E49907',
        'E68A96159B413BBD2471E194AFD9DC48' => '034E7E491F4CAB9EB7DC1EB685E49907',
        'C1D0F3677C4005ED9EF64294BF8B11EA' => '034E7E491F4CAB9EB7DC1EB685E49907',
        'AA99DEA2E94482D1B8DB8E82E35F8676' => '034E7E491F4CAB9EB7DC1EB685E49907',
        '7945E2A9324EBA3DBB34A4B7B557577E' => '034E7E491F4CAB9EB7DC1EB685E49907',
        'D9C06D50BE4225B1F162F18BC23574C8' => '034E7E491F4CAB9EB7DC1EB685E49907',
        // Reveal bolt 001-009 -> RN_Weapon_Reveal_T3 (level 10)
        '3071188DB6410B98379C46A1B958248E' => '46B80945394773BBD4D49C85D6AF1B5E',
        'B832A2F94B4497E7FE5BF491F9ED6CE6' => '46B80945394773BBD4D49C85D6AF1B5E',
        'B588077C014B6372145CC0BFC98E4C04' => '46B80945394773BBD4D49C85D6AF1B5E',
        'FA57F9610145104A2141BB953D6901CA' => '46B80945394773BBD4D49C85D6AF1B5E',
        '5EE7F46D2B4AFAF190FD2CB8E8EA946F' => '46B80945394773BBD4D49C85D6AF1B5E',
        '87794F747C4CF55E278BD6B32A0355B5' => '46B80945394773BBD4D49C85D6AF1B5E',
        'D7E0D499384591F777EBEE9253F7E019' => '46B80945394773BBD4D49C85D6AF1B5E',
        'C49D41BB4C419185370ACF854F7730E0' => '46B80945394773BBD4D49C85D6AF1B5E',
        '2498ADD12C45D37F1EDBCEB7C1D13BFA' => '46B80945394773BBD4D49C85D6AF1B5E',
        // Stun bolt 001-009 -> RN_Weapon_Stun_T3 (level 10)
        '7D650F35984B4B140CE70792B3BEC94E' => '6A2E6DEA824698D7AE806B89D0C398A5',
        '282E071CEE40FEBF8FEAE5AE87387964' => '6A2E6DEA824698D7AE806B89D0C398A5',
        'AF4E5328A642A3DD236D20A6799E763A' => '6A2E6DEA824698D7AE806B89D0C398A5',
        'F4AF5CE6014B5BCFEC3EE4AAA1FF6E0A' => '6A2E6DEA824698D7AE806B89D0C398A5',
        '0C47E8293C455D126EBE40A9819B436D' => '6A2E6DEA824698D7AE806B89D0C398A5',
        'BA868717EF4CD8E96C0C21AFDCDE7BB8' => '6A2E6DEA824698D7AE806B89D0C398A5',
        '73F11373914F51666D8965A6CA28781C' => '6A2E6DEA824698D7AE806B89D0C398A5',
        '23557A8A7041C8579B14B39E4AF0CCA4' => '6A2E6DEA824698D7AE806B89D0C398A5',
        'EA1A5004A246A22D1BE01AA913D36072' => '6A2E6DEA824698D7AE806B89D0C398A5',
        // Virus bolt 001-009 -> RN_Weapon_Virus_T3 (level 10)
        '388E2E52F14AE4FA58FE018E68B279E2' => 'C103FA15344A1C5F717883BF56F57137',
        '5CAE59AC0248E6B6AE93509EFAA71CF9' => 'C103FA15344A1C5F717883BF56F57137',
        '96CF75B7994176D7731253B2EAFF3F39' => 'C103FA15344A1C5F717883BF56F57137',
        '40136E663E47625504398D9A6C662D20' => 'C103FA15344A1C5F717883BF56F57137',
        'AEE13A924F4338A55A3791BA16103C11' => 'C103FA15344A1C5F717883BF56F57137',
        '46DB5FB9464483DD93901FA7A5835786' => 'C103FA15344A1C5F717883BF56F57137',
        '447B352ADC461599B6F99A88EBE5D70D' => 'C103FA15344A1C5F717883BF56F57137',
        '759A4E711046C81A569D04A5B4D61616' => 'C103FA15344A1C5F717883BF56F57137',
        '678C7541F04616217507938A90401AC0' => 'C103FA15344A1C5F717883BF56F57137',
        // Slow bolt 001-009 -> RN_Weapon_SpeedDebuff_T3 (level 10)
        '99CA434C474C0E5D0CAADEA48A263FFA' => 'FB451C6548B09083C206BDA0287EDAE0',
        '41BD8DD8DE4A72280B603196E06CC14A' => 'FB451C6548B09083C206BDA0287EDAE0',
        '0CEDEBEF8F4AC6F77D87CDBED1FAF14E' => 'FB451C6548B09083C206BDA0287EDAE0',
        'E8DB6DB08847789D4FD24D9072E8FC1C' => 'FB451C6548B09083C206BDA0287EDAE0',
        'DDE756B9CC4BFC7FBF983EA033BBEA98' => 'FB451C6548B09083C206BDA0287EDAE0',
        '4D9B7F8BE54D1BE089CD008FC31DC74E' => 'FB451C6548B09083C206BDA0287EDAE0',
        'AEBFD51488430C044C721390F51FD948' => 'FB451C6548B09083C206BDA0287EDAE0',
        '2B81D4EED047D6FE2856CDA4C501EF41' => 'FB451C6548B09083C206BDA0287EDAE0',
        '2B91F4348247DBF10122A680011B8A4B' => 'FB451C6548B09083C206BDA0287EDAE0',
        // Power Up Lv01-Lv09 -> RN_Weapon_StaminaBuff_001 (level 10)
        '96F8B03B1D40D60E0D16EB91ECE481A5' => '318284880C6BC565DBE56D8944D9290D',
        '9449E42FC44BB727691ECB89FE626577' => '318284880C6BC565DBE56D8944D9290D',
        '3D78BDC05141E276B9A1D999A23DD1EF' => '318284880C6BC565DBE56D8944D9290D',
        '5A175D7A2A47005646AFDE801042F4D0' => '318284880C6BC565DBE56D8944D9290D',
        'DAF621667A47E675C0D63B8914D2A6E8' => '318284880C6BC565DBE56D8944D9290D',
        '9312926B8648871AE42FAEBA39C62493' => '318284880C6BC565DBE56D8944D9290D',
        'E84813D95D47590A655405B9B22DB1C5' => '318284880C6BC565DBE56D8944D9290D',
        '1888DBC334472E2BA3A7B599907E039A' => '318284880C6BC565DBE56D8944D9290D',
        '0788687B3B41757056A703ADF11429F7' => '318284880C6BC565DBE56D8944D9290D',
    ];

    /**
     * The menu shows a power's level as the highest level the player owns along the chain, so every level
     * of the chains above must be in the inventory (accounts created before a chain was added miss them).
     */
    protected function ensurePowerLevelsOwned(string|CharacterItemConfig $itemConfigClass): void
    {
        static::grantPowerLevels($this->playerData, [$itemConfigClass]);
    }

    /**
     * Adds every level of the power chains in MAX_POWER_LEVEL that the given characters can use to the inventory.
     * Levels missing from the catalog table are skipped and logged, so one missing item does not block the rest.
     * Called from the inventory request too, because the client reads the inventory before the metadata groups.
     *
     * @param array<class-string<CharacterItemConfig>>|null $itemConfigClasses null: all characters
     */
    public static function grantPowerLevels(PlayerData $playerData, ?array $itemConfigClasses = null): void
    {
        if ($itemConfigClasses === null)
            $itemConfigClasses = array_map(fn (Characters $c) => $c->getCharacter()->getItemConfigClass(), Characters::cases());

        $chainIds = array_unique([...array_keys(static::MAX_POWER_LEVEL), ...array_values(static::MAX_POWER_LEVEL)]);
        $ids = [];
        foreach ($itemConfigClasses as $configClass)
            $ids = [...$ids, ...array_intersect(array_map('strtoupper', $configClass::getDefaultWeapons()), $chainIds)];
        static::grantItems($playerData, $ids, 'Power levels');
    }

    /**
     * Adds the basic emblems / weapon charms (HunterEmblems::OWNED) to the inventory, for accounts that were created
     * before an emblem became a basic one.
     */
    public static function grantBasicEmblems(PlayerData $playerData): void
    {
        static::grantItems($playerData, HunterEmblems::OWNED, 'Basic emblems');
    }

    /**
     * Adds the staff emblem / weapon charm (HunterEmblems::STAFF). It stays in the inventory if the role is taken away.
     */
    public static function grantStaffEmblems(PlayerData $playerData): void
    {
        static::grantItems($playerData, HunterEmblems::STAFF, 'Staff emblems');
    }

    /**
     * Adds the hairstyles and hair colors of all characters with an Appearance tab to the inventory.
     */
    public static function grantHair(PlayerData $playerData): void
    {
        static::grantItems($playerData, CharacterHair::ofEveryone(), 'Hair');
    }

    /**
     * Adds the items that the player does not own yet. Items missing from the catalog table are skipped and logged.
     *
     * @param string[] $hexIds
     * @param string $what name for the log
     */
    protected static function grantItems(PlayerData $playerData, array $hexIds, string $what): void
    {
        $hexIds = array_values(array_unique($hexIds));
        if (count($hexIds) === 0)
            return;

        $uuids = UuidHelper::convertFromHexToUuidCollecton($hexIds, true);
        try {
            $owned = $playerData->inventory()->allRelatedIds()->map(fn ($id) => strtolower((string)$id));
            $missing = $uuids->filter(fn ($id) => !$owned->contains(strtolower($id)))->values();
            if ($missing->isEmpty())
                return;

            $existing = CatalogItem::whereIn('id', $missing)->pluck('id')->map(fn ($id) => strtolower((string)$id));
            $notInCatalog = $missing->filter(fn ($id) => !$existing->contains(strtolower($id)));
            if ($notInCatalog->isNotEmpty())
                Log::channel('single')->warning($what . ' missing from the catalog table: ' . UuidHelper::convertFromUuidToHexCollection($notInCatalog)->implode(', '));

            if ($existing->isNotEmpty())
                $playerData->inventory()->syncWithoutDetaching($existing->all());
        } catch (\Illuminate\Database\QueryException $e) {
            Log::channel('single')->error($e->getMessage());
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
     * Leaves one emblem equipped. Before the emblems were equippable, saving a loadout stored No Emblem next to the
     * chosen emblem, and the game may then show No Emblem.
     */
    protected function removeExtraEmblems(): void
    {
        $equipped = UuidHelper::convertFromUuidToHexCollection($this->equipment()->allRelatedIds());
        $extra = $equipped->diff(HunterEmblems::keepOne($equipped->values()->all()))->values();

        if ($extra->isNotEmpty())
            $this->equipment()->detach(UuidHelper::convertFromHexToUuidCollecton($extra->all()));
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

    /**
     * Leaves exactly one hairstyle and one hair color of the character equipped. Items that are missing from the catalog
     * table are not attached (foreign key), so an older catalog does not break the login.
     *
     * @param class-string<CharacterHair> $hairClass
     */
    protected function ensureHairEquipped(string $hairClass): void
    {
        $hair = CharacterHair::ofEveryone();
        $equipped = UuidHelper::convertFromUuidToHexCollection($this->equipment()->allRelatedIds())
            ->map(fn ($hexId) => strtoupper($hexId))
            ->values()
            ->all();
        $now = array_values(array_intersect($equipped, $hair));
        $wanted = array_values(array_intersect($hairClass::complete($equipped), $hair));

        $extra = array_values(array_diff($now, $wanted));
        if (count($extra) > 0)
            $this->equipment()->detach(UuidHelper::convertFromHexToUuidCollecton($extra));

        $missing = array_values(array_diff($wanted, $now));
        if (count($missing) === 0)
            return;

        $existing = CatalogItem::whereIn('id', UuidHelper::convertFromHexToUuidCollecton($missing, true))->pluck('id');
        if ($existing->isNotEmpty())
            $this->equipment()->attach($existing->all());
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
