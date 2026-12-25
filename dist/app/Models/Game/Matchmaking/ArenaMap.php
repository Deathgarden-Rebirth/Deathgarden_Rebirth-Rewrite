<?php

namespace App\Models\Game\Matchmaking;

use App\Enums\Game\Matchmaking\MapTag;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A map players know by name. The tag and the currency bonus are shown on its card in the map vote.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $biome biome configuration asset of the game, "Biome_DES_City_SandStorm"
 * @property string $map_group weather variants of one map share it and are never offered together
 * @property ?MapTag $tag
 * @property ?string $bonus_currency CurrencyA (Iron), CurrencyB (Blood Cells) or CurrencyC (Ink Cells)
 * @property int $bonus_amount
 */
class ArenaMap extends Model
{
    public const CURRENCIES = [
        'CurrencyA' => 'Iron',
        'CurrencyB' => 'Blood Cells',
        'CurrencyC' => 'Ink Cells',
    ];

    protected $fillable = ['key', 'name', 'biome', 'map_group', 'tag', 'bonus_currency', 'bonus_amount'];

    protected $casts = [
        'tag' => MapTag::class,
        'bonus_amount' => 'integer',
    ];

    public function pools(): HasMany
    {
        return $this->hasMany(MatchConfigurationMap::class);
    }

    /**
     * A tagged map always has a bonus on its card; without a tag nothing is shown and nothing is paid.
     */
    public function hasBonus(): bool
    {
        return $this->tag !== null && $this->bonus_amount > 0 && isset(self::CURRENCIES[$this->bonus_currency]);
    }
}
