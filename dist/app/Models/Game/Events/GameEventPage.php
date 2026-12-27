<?php

namespace App\Models\Game\Events;

use App\Enums\Game\Characters;
use App\Models\Game\CatalogItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One page of a track, usually an outfit with its pieces.
 *
 * @property int $id
 * @property int $position
 * @property string|null $set_item_id
 * @property string|null $character
 * @property array<string, string> $title
 */
class GameEventPage extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['title' => '{}'];

    protected $casts = ['title' => 'array', 'position' => 'integer'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(GameEvent::class, 'game_event_id');
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(GameEventTier::class)->orderBy('position');
    }

    public function setItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class, 'set_item_id');
    }

    /**
     * The part players know of names like "RN_SUBAI_Fullset_STR001_Desert_Item_Life_in_the_Ruins" or
     * "HT_POACHER_ARH_STR001_Desert01_Relentless_Heat" (weapons).
     */
    public static function readableItemName(string $displayName): string
    {
        $name = preg_replace(['/^.*?_Item_/', '/^(?:HT|RN)_.*?_(?:STR|OR|Prog)\d+_[A-Za-z]+\d*_(?=.)/'], '', $displayName, 1);

        return trim(str_replace('_', ' ', stripslashes($name)));
    }

    /**
     * Which piece an item is, read from its catalog name ("RN_SUBAI_Head_STR001_...", "HT_POACHER_ARH_STR001_...").
     * Null for everything that is neither a piece of clothing nor a weapon skin.
     */
    public static function slotOf(string $displayName): ?string
    {
        if (preg_match('/_(Head|Mask|UpperBody|LowerBody|Vambrace)_/i', $displayName, $match) === 1) {
            return match (strtolower($match[1])) {
                'head', 'mask' => 'Head',
                'upperbody' => 'Upper body',
                'lowerbody' => 'Lower body',
                'vambrace' => 'Vambrace',
            };
        }

        // Hunter weapons: an abbreviation of the weapon right after the character
        return preg_match('/^HT_[A-Za-z]+_(?:'.static::WEAPONS.')_/', $displayName) === 1 ? 'Weapon' : null;
    }

    /** The abbreviations the catalog uses for the weapons of the Hunters. */
    const WEAPONS = 'ARB|ARD|ARH|SHA|SHD|SHH|SRA|SRB|SRD|GL|CARB|AC|SDG';

    /**
     * The weapon each Hunter stands with in the menus. The figures of the Events screen are posed for this weapon, so
     * they only hold a skin of it. The card of a weapon skin has a picture for every weapon.
     */
    const SIGNATURE_WEAPONS = ['Poacher' => 'ARH', 'Mass' => 'GL', 'Inquisitor' => 'ARD', 'Stalker' => 'SRD', 'BountyHunter' => 'SRA'];

    /**
     * The abbreviation of the weapon a weapon skin is for ("HT_VETERAN_SHA_STR005_Winter_..." => "SHA"), null for
     * everything else.
     */
    public static function weaponOf(string $displayName): ?string
    {
        return static::slotOf($displayName) === 'Weapon' && preg_match('/^HT_[A-Za-z]+_([A-Z]{2,4})_/', $displayName, $match) === 1 ? $match[1] : null;
    }

    /**
     * The character each item is made for, by the catalog's "Runner.Smoke" / "Hunter.Poacher" tags. Items without such a
     * tag (weapon skins are shared by a weapon, not a character) and items for several characters (emblems) are left out.
     *
     * @param iterable<string> $itemIds
     * @return array<string, string> item id => Characters value
     */
    public static function charactersOf(iterable $itemIds): array
    {
        $ids = collect($itemIds)->unique()->values();
        if ($ids->isEmpty())
            return [];

        return DB::table('catalog_item_meta_gameplay_tags')
            ->whereIn('catalog_item_id', $ids)
            ->where(fn ($query) => $query->where('gameplay_tag', 'like', 'Runner.%')->orWhere('gameplay_tag', 'like', 'Hunter.%'))
            ->get()
            ->groupBy('catalog_item_id')
            ->map(function ($rows) {
                $characters = $rows->map(fn ($row) => Characters::tryFrom(Str::after($row->gameplay_tag, '.'))?->value)->filter()->unique();

                return $characters->count() === 1 ? $characters->first() : null;
            })
            ->filter()
            ->all();
    }
}
