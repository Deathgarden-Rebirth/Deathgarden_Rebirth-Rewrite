<?php

namespace App\Console\Commands;

use App\Enums\Game\ItemGroupType;
use App\Enums\Game\ItemOrigin;
use App\Enums\Game\ItemQuality;
use App\Http\Controllers\Api\Catalog\CatalogController;
use App\Models\Game\CatalogItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;

/**
 * Imports the original Deathgarden catalog (catalog_og.json) into the database of the OG deployment.
 *
 * The OG catalog only has the fields the OG client knows (see docs/og-compat-report.md §4c), so the
 * Bloodharvest-only columns get neutral values. The only OG currency is PROGRESSION_CURRENCY, which is
 * stored in the currency A columns.
 */
class ImportOgCatalog extends Command
{
    protected $signature = 'app:import-og-catalog {--path= : Catalog path on the local disk (default: game.og.catalog_path)}';

    protected $description = 'Imports the original Deathgarden (OG) catalog into the database';

    public function handle(): int
    {
        $path = $this->option('path') ?? config('game.og.catalog_path');
        $json = Storage::disk('local')->get($path);

        if ($json === null) {
            $this->error("Catalog file \"$path\" not found on the local disk.");
            return self::FAILURE;
        }

        $catalog = json_decode($json, true)['result'];
        $this->info('Importing '.count($catalog).' OG catalog items...');

        foreach ($catalog as $item) {
            $this->importItem($item);
        }

        // Second pass, every item exists now so relations can be set.
        foreach ($catalog as $item) {
            $model = CatalogItem::findOrFail(Uuid::fromString($item['id'])->toString());
            $model->addGameplayTags($item['metaData']['gameplayTags']);

            $bundleIds = collect($item['metaData']['bundleItems'])
                ->map(fn (string $id) => Uuid::fromString($id)->toString());
            $model->meta_has_bundle_items = $bundleIds->isNotEmpty();
            $model->bundleItems()->sync($bundleIds->all());
            $model->save();
        }

        $this->info('Finished importing the OG catalog.');

        return self::SUCCESS;
    }

    protected function importItem(array $item): void
    {
        $uuid = Uuid::fromString($item['id'])->toString();
        $currencyId = config('game.og.currency_id');

        $cost = null;
        foreach ($item['defaultCost'] as $entry) {
            if ($entry['currencyId'] !== $currencyId) {
                $this->warn("Item {$item['displayName']}: unknown currency \"{$entry['currencyId']}\" ignored.");
                continue;
            }
            $cost = ($cost ?? 0) + $entry['price'];
        }

        $origin = ItemOrigin::tryFrom($item['metaData']['origin']);
        if ($origin === null) {
            $this->warn("Item {$item['displayName']}: OG origin \"{$item['metaData']['origin']}\" has no backend value, stored as None.");
            $origin = ItemOrigin::None;
        }

        $model = CatalogItem::findOrNew($uuid);
        $model->id = $uuid;
        $model->display_name = $item['displayName'];
        $model->initial_quantity = $item['initialQuantity'];
        $model->consumable = $item['consumable'];
        $model->default_cost_currency_a = $cost;
        $model->default_cost_currency_b = null;
        $model->default_cost_currency_c = null;
        $model->purchasable = $item['purchasable'];
        $model->meta_min_player_level = $item['metaData']['minPlayerLevel'];
        // Not part of the OG catalog.
        $model->meta_min_character_level = 0;
        $model->meta_is_unbreakable_fullset = false;
        $model->meta_origin = $origin;
        $model->meta_quality = ItemQuality::Basic;
        $model->meta_group_type = ItemGroupType::None;
        $model->save();
    }
}
