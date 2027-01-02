<?php

use App\Helper\Uuid\UuidHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Skandi's hair for the Appearance tab: her six hairstyles in the catalog, her tag on the hair colors (the same items as
 * Deadfall's), and all of them in the inventory of every player. Like add_skandi it needs no catalog import, leaves
 * items alone that an import brought already, and can run again.
 */
return new class extends Migration
{
    private const STYLES = [
        '3A02599439B6568DBBEF906DC48FFBEE' => 'RN_SKANDI_Hairstyle_LooseWaves_Item_Loose Waves',
        '1FFF498102585678A12E791B386DEEA4' => 'RN_SKANDI_Hairstyle_Bob_Item_Bob',
        '2944D319BFDF5D0B87AD3CECFF943CCF' => 'RN_SKANDI_Hairstyle_HalfUp_Item_Half-Up Braids',
        '1F360716E7D654C6BC55F2E99149C0B2' => 'RN_SKANDI_Hairstyle_SideBraid_Item_Side Braid',
        '8449FC8D64845047874F27825C47C533' => 'RN_SKANDI_Hairstyle_Ponytail_Item_Ponytail',
        '0264FFC2612D58B7AF3E3A27DF181A32' => 'RN_SKANDI_Hairstyle_Undercut_Item_Undercut',
    ];

    private const COLORS = [
        '04A4627BC56A5B0DB887B6D7A9948771', // Auburn
        '1565708FD2E25946A3FCB91AC66C8EFD', // Black
        '77A5EF6E13FB5E01BCD00C636846F361', // Blond
        '9FB265EA280250E3999FA9A31D02A6F9', // Brown
        '59CCD937C96259D1A9A5CD1398CC36F5', // Gray
        '4EF74EC433AF559DAA375E9416D4224D', // Red
        'DC5C5F8CF7D05447B61D47D367916989', // White
    ];

    private const TAG = 'Runner.Skandi';

    public function up(): void
    {
        DB::transaction(function () {
            foreach (self::STYLES as $hexId => $name) {
                [$id] = $this->uuids([$hexId]);
                if (DB::table('catalog_items')->where('id', $id)->exists())
                    continue;

                DB::table('catalog_items')->insert([
                    'id' => $id,
                    'display_name' => $name,
                    'initial_quantity' => 1,
                    'consumable' => false,
                    'purchasable' => false,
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
                ]);
                $this->addTag($id, 'Customization.RN.Section.Hair');
                $this->addTag($id, self::TAG);
            }

            // A color that is missing from the catalog is skipped, it comes with an import
            $colors = DB::table('catalog_items')->whereIn('id', $this->uuids(self::COLORS))->pluck('id')->all();
            foreach ($colors as $id)
                $this->addTag($id, self::TAG);

            foreach ([...$this->uuids(array_keys(self::STYLES)), ...$colors] as $id)
                $this->giveToAllPlayers($id);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            // Inventories, equipment and tags go with the items (foreign keys). The colors stay, Deadfall has them too
            DB::table('catalog_items')->whereIn('id', $this->uuids(array_keys(self::STYLES)))->delete();
            DB::table('catalog_item_meta_gameplay_tags')
                ->whereIn('catalog_item_id', $this->uuids(self::COLORS))
                ->where('gameplay_tag', self::TAG)
                ->delete();
        });
    }

    private function uuids(array $hexIds): array
    {
        return UuidHelper::convertFromHexToUuidCollecton($hexIds, true)->values()->all();
    }

    private function addTag(string $id, string $tag): void
    {
        $row = ['catalog_item_id' => $id, 'gameplay_tag' => $tag];
        if (! DB::table('catalog_item_meta_gameplay_tags')->where($row)->exists())
            DB::table('catalog_item_meta_gameplay_tags')->insert($row);
    }

    private function giveToAllPlayers(string $id): void
    {
        DB::table('catalog_item_player_data')->insertUsing(
            ['catalog_item_id', 'player_data_id', 'created_at', 'updated_at'],
            DB::table('player_data')
                ->selectRaw('?, id, ?, ?', [$id, now(), now()])
                ->whereNotExists(fn ($query) => $query->from('catalog_item_player_data')
                    ->whereColumn('player_data_id', 'player_data.id')
                    ->where('catalog_item_id', $id))
        );
    }
};
