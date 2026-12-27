<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The weapons of four Hunter outfits were still Specialized when the rest of the outfit got its rarity.
 */
return new class extends Migration
{
    const QUALITIES = [
        '55CF5EF14AFDA4A8A6C9FD9DE572C572' => 'Epic', // Suppression (Sushko's Knife)
        '2EACF8B9420F0EFA29ECB799230DC0FB' => 'Epic', // Only Darkness (Hunting the Impure)
        '333EE19D4C1073FB2EC1D7BC3A8ADE63' => 'Epic', // Do or Die (The Final Battle)
        'EA19897C4CFF7AA7A7A3B480BAA505A9' => 'Superior', // Death's Heralds (Blood Initiation)
    ];

    public function up(): void
    {
        foreach (self::QUALITIES as $id => $quality)
            DB::table('catalog_items')->whereIn('id', self::spellings($id))->where('meta_quality', 'Specialized')->update(['meta_quality' => $quality]);
    }

    public function down(): void
    {
        foreach (array_keys(self::QUALITIES) as $id)
            DB::table('catalog_items')->whereIn('id', self::spellings($id))->update(['meta_quality' => 'Specialized']);
    }

    /** Item ids are uuids in the database and plain in the catalog. */
    private static function spellings(string $id): array
    {
        $uuid = preg_replace('/^(.{8})(.{4})(.{4})(.{4})(.{12})$/', '$1-$2-$3-$4-$5', $id);

        return [$id, $uuid, strtolower($id), strtolower($uuid)];
    }
};
