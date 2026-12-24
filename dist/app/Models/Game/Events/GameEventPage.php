<?php

namespace App\Models\Game\Events;

use App\Models\Game\CatalogItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
}
