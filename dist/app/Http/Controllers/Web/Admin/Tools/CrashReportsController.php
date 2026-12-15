<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Enums\Auth\Permissions;
use App\Models\Admin\CrashReport;
use Illuminate\Http\Request;

class CrashReportsController extends AdminToolController
{
    protected static string $name = 'Crash Reports';

    protected static string $description = 'Game crashes with BugSplat links';

    protected static string $iconComponent = 'icons.patch-exclamation';

    protected static Permissions $neededPermission = Permissions::CRASH_REPORTS;

    public function index(Request $request)
    {
        $filter = [
            'version' => (string)$request->query('version', ''),
            'signature' => (string)$request->query('signature', ''),
            'search' => trim((string)$request->query('search', '')),
            'platform' => (string)$request->query('platform', ''),
            'days' => max(1, min(180, (int)$request->query('days', 30))),
        ];

        $base = CrashReport::query()->where('created_at', '>=', now()->subDays($filter['days']));
        if ($filter['version'] !== '')
            $base->where('game_version', $filter['version']);
        if ($filter['platform'] === 'wine')
            $base->whereNotNull('wine_version');
        elseif ($filter['platform'] === 'windows')
            $base->whereNull('wine_version');

        // Most frequent crashes in the period (before the signature/search filter, so the list stays useful)
        $top = (clone $base)
            ->selectRaw('signature, crash_module, count(*) as total, count(distinct coalesce(steam_id, crash_guid)) as players, max(created_at) as last_seen')
            ->whereNotNull('signature')
            ->groupBy('signature', 'crash_module')
            ->orderByDesc('total')
            ->limit(15)
            ->get();

        $list = clone $base;
        if ($filter['signature'] !== '')
            $list->where('signature', $filter['signature']);
        if ($filter['search'] !== '') {
            $search = $filter['search'];
            $list->where(fn ($q) => $q->where('steam_id', $search)
                ->orWhere('crash_guid', 'like', '%'.$search.'%')
                ->orWhere('bugsplat_crash_id', $search)
                ->orWhere('comment', 'like', '%'.$search.'%')
                ->orWhere('gpu', 'like', '%'.$search.'%'));
        }

        return view('admin.tools.crash-reports', [
            'filter' => $filter,
            'top' => $top,
            'total' => (clone $base)->count(),
            'wineCount' => (clone $base)->whereNotNull('wine_version')->count(),
            'versions' => CrashReport::query()->distinct()->orderByDesc('game_version')->pluck('game_version'),
            'reports' => $list->with('user')->orderByDesc('created_at')->paginate(50)->withQueryString(),
        ]);
    }

    public static function getNotificationText(): ?string
    {
        // Only crashes we haven't seen before: signatures whose first report is from the last 24 hours
        $new = CrashReport::query()
            ->whereNotNull('signature')
            ->groupBy('signature')
            ->havingRaw('min(created_at) >= ?', [now()->subDay()])
            ->pluck('signature')
            ->count();

        return $new > 0 ? $new.' new crash'.($new === 1 ? '' : 'es').' in the last 24 hours' : null;
    }
}
