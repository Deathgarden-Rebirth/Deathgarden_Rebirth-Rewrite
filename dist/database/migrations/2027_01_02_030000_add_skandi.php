<?php

use App\Classes\Character\RunnerItemConfig\SkandiItemConfig;
use App\Helper\Uuid\UuidHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Adds Skandi, the 8th Scavenger (Runner.Skandi, RunnerGroupH).
 *
 * Everything she needs is in here, no catalog import or other command has to run for her: the enum columns, her
 * character and default outfit in the catalog, and the outfit and kit in the inventory of every player.
 * Items that are already in the catalog (from an import) are left as they are. Safe to run again after a failure.
 *
 * She is locked: in the catalog with a price, but not purchasable. To give her to a player:
 *   php artisan game:add-characters-to-user {user} Skandi
 */
return new class extends Migration
{
    private const COLUMNS = [
        ['catalog_items', 'meta_group_type', 'RunnerGroupH'],
        ['character_data', 'character', 'Skandi'],
        ['player_data', 'last_runner', 'Skandi'],
        ['archived_player_progressions', 'played_character', 'Skandi'],
    ];

    private const CHARACTER = '5c03546e-9c68-57ff-83a5-84ecc6a89ed4';

    private const OUTFIT = [
        'Head' => '82656c83-d607-5de9-baf7-d2878c2ee04f',
        'UpperBody' => 'b4921bb2-a6f6-5c40-907c-195d2faf174a',
        'LowerBody' => 'bdb046f6-5dcf-5330-ab03-b960f3cf1511',
        'Vambrace' => '7bda09c9-139c-5ccb-a5ff-f8eaade1796b',
    ];

    private const NO_EMBLEM = '4845cb3f-49b8-aa6b-f81f-4991625008b7';

    private const TAG = 'Runner.Skandi';

    // The kit the game shows for her (RN_Character_Skandi), Deadfall's until hers is decided
    private const ASSIGNMENTS = [
        '99CA434C474C0E5D0CAADEA48A263FFA', // RN_Weapon_SpeedDebuff_001
        '96F8B03B1D40D60E0D16EB91ECE481A5', // RN_Weapon_StaminaBuff_Lv01
        '025C87CE056D99889EFADA4FE367A79E', // RN_Bonus_Rally
        '4FCC00267539921E397E361DA42E31DB', // RN_Bonus_Surveyor
        'EA847D638A3230A542DCD94B248FF8AE', // RN_Perk_VanishingAct_001
        '3F0F7FEA92EFDB1C19E0AF3B94E69FC8', // RN_Perk_Transfusion_001
        '2AF0F38E9AA1EEB2251CD3C9B5694B07', // RN_Perk_Salvage_001
        'F5B1C0AADCB833BC8C76E57A048704F1', // RN_Perk_Bulwark_001
        'F17A128902284F6D8E2DEABF13576C6F', // RN_Perk_Pacemaker_001
        '1A9E03720A2138B787971AEADB5894EA', // RN_Perk_Backtrace_001
        '487DEBE247818A01797AF5B3FD04C2B2', // RN_Consumable_Empty
        'C8AF3D534973F82FADBB40BDA96F9DCD', // RN_ICR_Caltrops
    ];

    // Ink Cells (CurrencyC) a level costs => CurrencyB it gives. There is no prestige outfit for her yet
    private const PRESTIGE = [
        10000 => 1000, 10500 => 2000, 11000 => 3000, 11500 => 4000,
        12000 => 5000, 12500 => 7500, 13000 => 10000, 13500 => 15000,
    ];

    public function up(): void
    {
        // Databases made after she was added to the enums have the values already (so do the SQLite ones of the tests)
        if ($this->isMySql())
            foreach (self::COLUMNS as [$table, $column, $value])
                $this->setValues($table, $column, [...$this->currentValues($table, $column), $value]);

        DB::transaction(function () {
            $this->addCharacter();
            foreach (self::OUTFIT as $slot => $id)
                $this->addOutfitPart($id, $slot);

            // No Emblem is the emblem of every Scavenger
            if ($this->existing([self::NO_EMBLEM]) !== [])
                $this->addTags(self::NO_EMBLEM, [self::TAG]);

            $this->giveToAllPlayers();
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            // Inventories, equipment, tags, assignments and prestige levels go with the items (foreign keys)
            DB::table('catalog_items')->whereIn('id', [self::CHARACTER, ...array_values(self::OUTFIT)])->delete();
            DB::table('catalog_item_meta_gameplay_tags')->where('gameplay_tag', self::TAG)->delete();
            DB::table('character_data')->where('character', 'Skandi')->delete();
            DB::table('archived_player_progressions')->where('played_character', 'Skandi')->delete();
            DB::table('player_data')->where('last_runner', 'Skandi')->update(['last_runner' => 'Smoke']);
        });

        if ($this->isMySql())
            foreach (self::COLUMNS as [$table, $column, $value])
                if (! DB::table($table)->where($column, $value)->exists())
                    $this->setValues($table, $column, array_diff($this->currentValues($table, $column), [$value]));
    }

    private function addCharacter(): void
    {
        $isNew = $this->addItem(self::CHARACTER, 'RN_Character_Skandi_Skandi', [
            'default_cost_currency_c' => 1000,
            'purchasable' => false,
            'meta_group_type' => 'RunnerGroupH',
        ], ['Entity.Character']);

        if (! $isNew)
            return;

        foreach ($this->existing(UuidHelper::convertFromHexToUuidCollecton(self::ASSIGNMENTS, true)->all()) as $id)
            DB::table('catalog_item_assignment')->insert(['catalog_item_id' => self::CHARACTER, 'assigned_item_id' => $id]);

        foreach (self::PRESTIGE as $cost => $amount) {
            $level = DB::table('catalog_prestige_rewards')->insertGetId([
                'catalog_item_id' => self::CHARACTER,
                'cost_currency_c' => $cost,
            ]);
            DB::table('prestige_rewards')->insert([
                'prestige_reward_id' => $level,
                'currency' => 'CurrencyB',
                'amount' => $amount,
            ]);
        }
    }

    private function addOutfitPart(string $id, string $slot): void
    {
        $this->addItem($id, "RN_SKANDI_{$slot}_DEFT_Item_Skandi", [
            'initial_quantity' => 1,
            'purchasable' => true,
        ], ["Customization.RN.Character.$slot", self::TAG]);
    }

    /**
     * @return bool false if the item was there already
     */
    private function addItem(string $id, string $name, array $values, array $tags): bool
    {
        if ($this->existing([$id]) !== [])
            return false;

        DB::table('catalog_items')->insert([
            'id' => $id,
            'display_name' => $name,
            'initial_quantity' => 0,
            'consumable' => false,
            'meta_min_player_level' => 0,
            'meta_min_character_level' => 0,
            'meta_is_unbreakable_fullset' => false,
            'meta_origin' => 'None',
            'meta_quality' => 'Basic',
            'meta_group_type' => '',
            'meta_has_bundle_items' => false,
            'has_reward_bundle_items' => false,
            'created_at' => now(),
            'updated_at' => now(),
            ...$values,
        ]);
        $this->addTags($id, $tags);

        return true;
    }

    private function addTags(string $id, array $tags): void
    {
        $table = DB::table('catalog_item_meta_gameplay_tags')->where('catalog_item_id', $id);
        foreach (array_diff($tags, $table->pluck('gameplay_tag')->all()) as $tag)
            DB::table('catalog_item_meta_gameplay_tags')->insert(['catalog_item_id' => $id, 'gameplay_tag' => $tag]);
    }

    /**
     * New players get these when their account is created, this is for everyone who has one. The character herself is
     * not among them.
     */
    private function giveToAllPlayers(): void
    {
        $items = [
            ...SkandiItemConfig::getDefaultEquipment(),
            ...SkandiItemConfig::getDefaultEquippedPerks(),
            ...SkandiItemConfig::getDefaultEquippedBonuses(),
            ...SkandiItemConfig::getDefaultWeapons(),
            ...SkandiItemConfig::getDefaultPowers(),
        ];

        foreach ($this->existing(UuidHelper::convertFromHexToUuidCollecton($items, true)->unique()->all()) as $id)
            DB::table('catalog_item_player_data')->insertUsing(
                ['catalog_item_id', 'player_data_id', 'created_at', 'updated_at'],
                DB::table('player_data')
                    ->selectRaw('?, id, ?, ?', [$id, now(), now()])
                    ->whereNotExists(fn ($query) => $query->from('catalog_item_player_data')
                        ->whereColumn('player_data_id', 'player_data.id')
                        ->where('catalog_item_id', $id))
            );
    }

    /**
     * @param string[] $ids
     * @return string[] the ones that are in the catalog
     */
    private function existing(array $ids): array
    {
        return DB::table('catalog_items')->whereIn('id', $ids)->pluck('id')->all();
    }

    private function isMySql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    /*
     * The value is ADDED to what the column allows now: a database can hold values from other branches
     * (e.g. CircuitBreaker) that the enums of this branch don't know.
     */
    private function currentValues(string $table, string $column): array
    {
        $type = DB::selectOne(
            'SELECT COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        )->t;
        preg_match_all("/'((?:[^'\\\\]|''|\\\\.)*)'/", $type, $m);

        return array_map(fn ($v) => str_replace("''", "'", $v), $m[1]);
    }

    private function setValues(string $table, string $column, array $values): void
    {
        $values = array_values(array_unique($values));
        if ($values === $this->currentValues($table, $column))
            return;

        Schema::table($table, function (Blueprint $t) use ($column, $values) {
            $t->enum($column, $values)->change();
        });
    }
};
