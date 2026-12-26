<?php

namespace App\Console\Commands;

use App\Classes\Character\HunterItemConfig\HunterEmblems;
use App\Helper\Uuid\UuidHelper;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Takes the reserved emblems / weapon charms (HunterEmblems::reserved) out of every inventory and unequips them.
 * Only counts without --delete. It can't tell how a player got an emblem, so don't use it anymore once players
 * can earn them (challenges, events).
 */
class RemoveReservedEmblems extends Command
{
    protected $signature = 'app:remove-reserved-emblems {--delete : Remove them, without this option they are only counted}';

    protected $description = 'Removes the reserved weapon charms / emblems from every player, the basic ones stay';

    public function handle(): int
    {
        $ids = UuidHelper::convertFromHexToUuidCollecton(HunterEmblems::reserved(), true)->all();
        $this->info('Database: ' . DB::connection()->getDatabaseName());
        $this->printCounts($ids);

        if (!$this->option('delete')) {
            $this->warn('Nothing changed. Add --delete to remove them.');
            return self::SUCCESS;
        }

        $file = storage_path('app/emblems_removed_' . date('Ymd_His') . '.json');
        $backup = json_encode([
            'character_data_equipment' => $this->rows('character_data_equipment', $ids)->get(),
            'catalog_item_player_data' => $this->rows('catalog_item_player_data', $ids)->get(),
        ]);
        if ($backup === false || @file_put_contents($file, $backup) === false) {
            $this->error('Could not write the backup ' . $file . ', nothing removed.');
            return self::FAILURE;
        }
        $this->info('Backup of the removed rows: ' . $file);

        DB::transaction(function () use ($ids) {
            // characters without an emblem get the default one again on the next login
            $this->info('Unequipped: ' . $this->rows('character_data_equipment', $ids)->delete());
            $this->info('Removed from inventories: ' . $this->rows('catalog_item_player_data', $ids)->delete());
        });
        $this->printCounts($ids);

        return self::SUCCESS;
    }

    private function printCounts(array $ids): void
    {
        $this->info(sprintf(
            'Reserved emblems: %d, in the catalog: %d, owned: %d (by %d players), equipped: %d',
            count($ids),
            DB::table('catalog_items')->whereIn('id', $ids)->count(),
            $this->rows('catalog_item_player_data', $ids)->count(),
            $this->rows('catalog_item_player_data', $ids)->distinct()->count('player_data_id'),
            $this->rows('character_data_equipment', $ids)->count(),
        ));
    }

    private function rows(string $table, array $ids): Builder
    {
        return DB::table($table)->whereIn('catalog_item_id', $ids);
    }
}
