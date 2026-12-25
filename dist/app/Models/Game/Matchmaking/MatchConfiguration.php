<?php

namespace App\Models\Game\Matchmaking;

use App\Models\Admin\SeasonalEventSettings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @mixin IdeHelperMatchConfiguration
 */
class MatchConfiguration extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'enabled',
        'hunters',
        'runners',
        'weight',
        'asset_path',
        'seasonal_event',
    ];

    protected $attributes = [
        'enabled' => true,
        'weight' => 100,
        'hunters' => 1,
        'runners' => 5,
    ];

    public function maps(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MatchConfigurationMap::class);
    }

    /**
     * return the Available match configs for the given player counts.
     * Configs of a seasonal event are only available while that event runs.
     *
     * @param int $runnerCount
     * @param int $hunterCount
     * @return Collection<MatchConfiguration>
     */
    public static function getAvailableMatchConfigs(int $runnerCount, int $hunterCount): Collection
    {
        return MatchConfiguration::where('runners', '<=', $runnerCount)
            ->where('hunters', '<=', $hunterCount)
            ->where('enabled', '=', true)
            ->where(fn ($query) => $query
                ->whereNull('seasonal_event')
                ->orWhere('seasonal_event', '=', SeasonalEventSettings::current()?->value ?? ''))
            ->get();
    }

    public static function selectMatchConfig(Collection &$collection, int $runnerCount, int $hunterCount): MatchConfiguration|null
    {
        $filteredConfigs = new Collection();

        if ($hunterCount === 1 && $runnerCount >= 6){
            $filteredConfigs = $collection->filter(function (MatchConfiguration $config) use ($runnerCount, $hunterCount) {
                return $config->runners >= 6 && $config->hunters === $hunterCount;
            });
        }
        else if ($hunterCount === 1 && $runnerCount >= 4){
            $filteredConfigs = $collection->filter(function (MatchConfiguration $config) use ($runnerCount, $hunterCount) {
                return $config->runners === $runnerCount && $config->hunters === $hunterCount;
            });
        }

        if ($filteredConfigs->isNotEmpty())
            $collection = $filteredConfigs;

        $collection = static::rollSeasonalMap($collection);

        $weightSum = $collection->sum('weight');
        $random = random_int(1, $weightSum);
        $selectWalk = 0;

        foreach ($collection as $config) {
            /** @var MatchConfiguration $config */
            if(($selectWalk + $config->weight) >= $random)
                return $config;
            else
                $selectWalk += $config->weight;
        }

        return null;
    }

    /**
     * Decides whether the match is played on the map of the running seasonal event (its share is set in the admin area).
     * Without a config of the event for this lobby, or without any other config, there is nothing to decide.
     */
    protected static function rollSeasonalMap(Collection $collection): Collection
    {
        [$seasonal, $regular] = $collection->partition(fn (MatchConfiguration $config) => $config->seasonal_event !== null);

        if ($seasonal->isEmpty() || $regular->isEmpty())
            return $collection;

        return random_int(1, 100) <= SeasonalEventSettings::get()->mapShare ? $seasonal : $regular;
    }
}
