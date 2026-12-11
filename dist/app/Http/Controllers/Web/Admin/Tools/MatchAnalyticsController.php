<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Classes\Analytics\MatchAnalyticsQueries;
use App\Enums\Auth\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class MatchAnalyticsController extends AdminToolController
{
    protected static string $name = 'Match Analytics';

    protected static string $description = 'Win Rates, Perks & Heatmaps';

    protected static string $iconComponent = 'icons.chart';

    protected static Permissions $neededPermission = Permissions::MATCH_ANALYTICS;

    public function index(Request $request)
    {
        $days = (int) $request->query('days', 30);

        return view('admin.tools.match-analytics', [
            'days' => $days,
            'summary' => MatchAnalyticsQueries::summary($days),
            'biomes' => MatchAnalyticsQueries::heatmapBiomes(),
        ]);
    }

    public function heatmap(Request $request)
    {
        $validated = $request->validate([
            'biome' => 'required|string|max:128',
            'layer' => 'required|string|in:'.implode(',', array_keys(MatchAnalyticsQueries::HEATMAP_LAYERS)),
        ]);

        return Response::json([
            'points' => MatchAnalyticsQueries::heatmapPoints($validated['biome'], $validated['layer']),
        ]);
    }
}
