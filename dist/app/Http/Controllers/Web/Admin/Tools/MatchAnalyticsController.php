<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Classes\Analytics\MatchAnalyticsFilter;
use App\Classes\Analytics\MatchAnalyticsQueries;
use App\Enums\Auth\Permissions;
use Illuminate\Http\Request;

class MatchAnalyticsController extends AdminToolController
{
    protected static string $name = 'Match Analytics';

    protected static string $description = 'Win Rates, Perks & Powers';

    protected static string $iconComponent = 'icons.chart';

    protected static Permissions $neededPermission = Permissions::MATCH_ANALYTICS;

    public function index(Request $request)
    {
        $filter = MatchAnalyticsFilter::fromInput($request->query());

        return view('admin.tools.match-analytics', [
            'filter' => $filter,
            'options' => MatchAnalyticsQueries::filterOptions(),
            'summary' => MatchAnalyticsQueries::summary($filter),
        ]);
    }
}
