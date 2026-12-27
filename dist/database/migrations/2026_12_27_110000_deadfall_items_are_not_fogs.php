<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Deadfall's cosmetics were made as Fog's and got his tag later. The catalog import only ever added tags, so the items
 * still had Fog's as well, and everything that asks whose they are answered Fog. The pages of events remember the
 * character of their outfit, so they are set right too.
 */
return new class extends Migration
{
    const OLD = 'Runner.Smoke';
    const NEW = 'Runner.Runner';

    public function up(): void
    {
        $items = DB::table('catalog_items')->where('display_name', 'like', 'RN%')->get(['id', 'display_name'])
            // Named after him, or one of the outfits from the first Deathgarden from before they were renamed
            ->filter(fn ($item) => preg_match('/^RN_RUNNER_|^RN_FOG_SMOKE_[A-Za-z]+_(OGP|OGRookie)_/i', $item->display_name) === 1)
            ->pluck('id');

        foreach ($items->chunk(200) as $ids) {
            $tagged = DB::table('catalog_item_meta_gameplay_tags')->whereIn('catalog_item_id', $ids)->where('gameplay_tag', self::OLD)->distinct()->pluck('catalog_item_id');
            $done = DB::table('catalog_item_meta_gameplay_tags')->whereIn('catalog_item_id', $ids)->where('gameplay_tag', self::NEW)->pluck('catalog_item_id');
            DB::table('catalog_item_meta_gameplay_tags')->insert($tagged->diff($done)->map(fn ($id) => ['catalog_item_id' => $id, 'gameplay_tag' => self::NEW])->values()->all());
            DB::table('catalog_item_meta_gameplay_tags')->whereIn('catalog_item_id', $tagged)->where('gameplay_tag', self::OLD)->delete();
        }

        // A page of "Fog" on which nothing is for him, but something is for Deadfall
        $rewards = fn (int $page, string $tag) => DB::table('game_event_tiers')
            ->join('catalog_item_meta_gameplay_tags', 'catalog_item_meta_gameplay_tags.catalog_item_id', '=', 'game_event_tiers.reward_id')
            ->where('game_event_page_id', $page)->where('gameplay_tag', $tag)->exists();
        $events = collect();
        foreach (DB::table('game_event_pages')->where('character', 'Smoke')->get(['id', 'game_event_id']) as $page) {
            if ($rewards($page->id, self::OLD) || ! $rewards($page->id, self::NEW))
                continue;
            DB::table('game_event_pages')->where('id', $page->id)->update(['character' => 'Runner']);
            $events->push($page->game_event_id);
        }

        // Fog was ticked for the picture of the event, but only Deadfall was ever in it
        foreach (DB::table('game_events')->whereIn('id', $events->unique())->get(['id', 'characters']) as $event) {
            $characters = json_decode($event->characters, true) ?: [];
            if (! in_array('Smoke', $characters, true) || DB::table('game_event_pages')->where('game_event_id', $event->id)->where('character', 'Smoke')->exists())
                continue;
            $characters = array_values(array_unique(array_map(fn ($character) => $character === 'Smoke' ? 'Runner' : $character, $characters)));
            DB::table('game_events')->where('id', $event->id)->update(['characters' => json_encode($characters)]);
        }
    }

    public function down(): void
    {
        // Nothing to go back to: the old tags were wrong
    }
};
