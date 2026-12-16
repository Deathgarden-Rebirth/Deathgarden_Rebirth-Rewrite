<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Classes\Moderation\MatchChatHistory;
use App\Enums\Auth\Permissions;
use App\Enums\Game\PlayerReportReason;
use App\Http\Requests\Api\Admin\Tools\HandleReportRequest;
use App\Models\Admin\ChatFilterCase;
use App\Models\Game\Moderation\ChatMute;
use App\Models\Game\Moderation\PlayerReport;
use App\Models\User\User;
use App\Services\Moderation\ChatConsequences;
use App\Services\Moderation\ModerationInbox;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Session;

class PlayerReportsController extends AdminToolController
{
    protected static string $name = 'Reports';

    protected static string $description = 'View Reported Players';

    protected static string $iconComponent = 'icons.flag';

    protected static Permissions $neededPermission = Permissions::PLAYER_REPORTS;

    public const STATUSES = ['open', 'handled', 'all'];

    public const VIEWS = ['players', 'reports'];

    public function index(Request $request)
    {
        $filter = [
            'status' => in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'open',
            'view' => in_array($request->query('view'), self::VIEWS, true) ? $request->query('view') : 'players',
            'reason' => PlayerReportReason::tryFrom((string) $request->query('reason'))?->value ?? '',
            'search' => trim((string) $request->query('search', '')),
        ];

        $data = $filter['view'] === 'players'
            ? $this->playerGroups($filter)
            : ['reports' => $this->filtered($filter)->with(['reportedUser', 'reportingUser', 'handledBy'])
                ->orderBy('handled')->latest()->latest('id')->paginate(25)->withQueryString()];

        $selected = $request->query('report') === null ? null
            : PlayerReport::with(['reportedUser', 'reportingUser', 'handledBy'])->find((int) $request->query('report'));

        return view('admin.tools.user-reports', $data + [
            'filter' => $filter,
            'stats' => $this->stats(),
            'selected' => $selected,
            'detail' => $selected === null ? null : $this->detail($selected),
        ]);
    }

    public function handleReport(HandleReportRequest $request, PlayerReport $report, ChatConsequences $consequences, ModerationInbox $inbox)
    {
        if ($report->reportedUser === null && ! in_array($request->consequence, ['none'], true)) {
            Session::flash('alert-error', 'The reported player no longer exists.');

            return Redirect::back();
        }

        $admin = Auth::user();
        $reason = PlayerReportReason::labelFor($report->reason);
        $notes = trim((string) $request->consequences);
        $label = HandleReportRequest::CONSEQUENCES[$request->consequence];
        $changes = [];

        DB::transaction(function () use ($request, $report, $consequences, $inbox, $admin, $reason, $notes, &$label, &$changes) {
            $userId = $report->reported_user_id;

            switch ($request->consequence) {
                case 'warning':
                    $message = $inbox->sendReportWarning($userId, $reason, $report->created_at);
                    $consequences->record('warning', $userId, $admin, null, ['player_report_id' => $report->id, 'inbox_message_id' => $message->id]);
                    $changes[] = 'Warning sent to the player\'s inbox.';
                    break;
                case 'chat-mute':
                    $consequences->mute($userId, $request->until, $notes === '' ? 'Player report: '.$reason : $notes, $admin);
                    $label .= ' until '.ModerationInbox::formatTime($request->until);
                    $changes[] = 'Chat muted until '.ModerationInbox::formatTime($request->until).', the player was told in the inbox.';
                    break;
                case 'temporary-ban':
                case 'permanent-ban':
                    $until = $request->consequence === 'temporary-ban' ? $request->until : null;
                    $ban = $consequences->ban($userId, $until, $request->banReason, $admin);
                    $label .= $until === null ? '' : ' until '.ModerationInbox::formatTime($until);
                    $changes[] = "Ban #{$ban->id} created.";
                    break;
                default:
                    $consequences->record('report-dismissed', $userId, $admin, null, array_filter(['player_report_id' => $report->id, 'notes' => $notes]));
            }

            $text = $notes === '' ? $label : $label.': '.$notes;
            $reports = collect([$report]);

            if ($request->closeOthers) {
                $reports = $reports->merge(PlayerReport::where('reported_user_id', $userId)
                    ->where('handled', false)->whereKeyNot($report->id)->get());
            }

            foreach ($reports as $entry) {
                $entry->consequences = $text;
                $entry->handled = true;
                $entry->handledBy()->associate($admin);
                $entry->save();
            }

            if ($reports->count() > 1) {
                $changes[] = 'Closed '.($reports->count() - 1).' more open '.str('report')->plural($reports->count() - 1).' of this player.';
            }
        });

        Session::flash('alert-success', implode(' ', ['Report handled.', ...$changes]));

        return Redirect::back();
    }

    public function reopenReport(PlayerReport $report)
    {
        $report->handled = false;
        $report->save();

        Session::flash('alert-success', 'Report reopened. Mutes and bans stay until they are lifted.');

        return Redirect::back();
    }

    public static function getNotificationText(): ?string
    {
        if (PlayerReport::where('handled', false)->exists()) {
            return 'There are open player reports';
        }

        return null;
    }

    /**
     * @param  array{status: string, view: string, reason: string, search: string}  $filter
     */
    private function filtered(array $filter): Builder
    {
        $query = PlayerReport::query();

        if ($filter['status'] !== 'all') {
            $query->where('handled', $filter['status'] === 'handled');
        }

        if ($filter['reason'] !== '') {
            $query->where('reason', $filter['reason']);
        }

        if ($filter['search'] !== '') {
            $search = $filter['search'];
            $like = '%'.addcslashes($search, '\\%_').'%';
            $matchingUsers = fn (Builder $user) => $user->where(fn (Builder $user) => $user
                ->where('last_known_username', 'like', $like)
                ->orWhere('id', $search)
                ->when(ctype_digit($search), fn (Builder $user) => $user->orWhere('steam_id', $search)));

            $query->where(fn (Builder $query) => $query
                ->where('match_id', $search)
                ->orWhere('details', 'like', $like)
                ->orWhereHas('reportedUser', $matchingUsers)
                ->orWhereHas('reportingUser', $matchingUsers));
        }

        return $query;
    }

    /**
     * One entry per reported player, the players with the most open reports first.
     *
     * @param  array{status: string, view: string, reason: string, search: string}  $filter
     */
    private function playerGroups(array $filter): array
    {
        $groups = $this->filtered($filter)
            ->select('reported_user_id')
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when handled = 0 then 1 else 0 end) as open_total')
            ->selectRaw('count(distinct reporting_user_id) as reporters')
            ->selectRaw('max(created_at) as last_at')
            ->groupBy('reported_user_id')
            ->orderByDesc('open_total')
            ->orderByDesc('total')
            ->orderByDesc('last_at')
            ->paginate(15)
            ->withQueryString();

        $userIds = $groups->pluck('reported_user_id');

        $reports = $this->filtered($filter)
            ->whereIn('reported_user_id', $userIds)
            ->with(['reportingUser', 'handledBy'])
            ->orderBy('handled')
            ->latest()
            ->latest('id')
            ->get()
            ->groupBy('reported_user_id');

        return [
            'groups' => $groups,
            'groupReports' => $reports,
            'users' => User::whereIn('id', $userIds)->get()->keyBy('id'),
            'mutes' => ChatMute::active()->whereIn('user_id', $userIds)->get()->keyBy('user_id'),
            'bannedIds' => DB::table('bans')->whereIn('user_id', $userIds)
                ->where('start_date', '<=', Carbon::now())->where('end_date', '>', Carbon::now())
                ->pluck('user_id')->unique()->flip(),
        ];
    }

    /**
     * Everything the side panel shows about one report.
     */
    private function detail(PlayerReport $report): array
    {
        $userId = $report->reported_user_id;
        $now = Carbon::now();

        $players = $report->playerInfos();
        $names = User::whereIn('id', $players->pluck('playerId'))->get()->keyBy('id');

        return [
            'players' => $players,
            'names' => $names,
            'chat' => MatchChatHistory::forMatch($report->match_id),
            'otherReports' => PlayerReport::with('reportingUser')->where('reported_user_id', $userId)
                ->whereKeyNot($report->id)->latest()->limit(8)->get(),
            'otherOpen' => PlayerReport::where('reported_user_id', $userId)->where('handled', false)->whereKeyNot($report->id)->count(),
            'reportsMade' => PlayerReport::where('reporting_user_id', $report->reporting_user_id)->count(),
            'activeBan' => DB::table('bans')->where('user_id', $userId)
                ->where('start_date', '<=', $now)->where('end_date', '>', $now)->orderByDesc('end_date')->first(),
            'banCount' => DB::table('bans')->where('user_id', $userId)->count(),
            'activeMute' => ChatMute::active()->where('user_id', $userId)->orderByDesc('muted_until')->first(),
            'chatCases' => ChatFilterCase::where('user_id', $userId)->count(),
        ];
    }

    /**
     * @return array{open: int, players: int, lastDay: int, lastWeek: int}
     */
    private function stats(): array
    {
        $now = Carbon::now();

        return [
            'open' => PlayerReport::where('handled', false)->count(),
            'players' => PlayerReport::where('handled', false)->distinct()->count('reported_user_id'),
            'lastDay' => PlayerReport::where('created_at', '>=', $now->copy()->subDay())->count(),
            'lastWeek' => PlayerReport::where('created_at', '>=', $now->copy()->subWeek())->count(),
        ];
    }
}
