<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\APIClients\HttpMethod;
use App\Attributes\IgnorePermissionCheck;
use App\Enums\Auth\Permissions;
use App\Enums\Auth\Roles;
use App\Enums\Game\Characters;
use App\Enums\Game\Runner;
use App\Http\Requests\Api\Admin\Tools\BanPostRequest;
use App\Http\Requests\Api\Admin\Tools\InboxMessagePostRequest;
use App\Http\Requests\Api\Admin\UserDetails\EditUserRequest;
use App\Models\Game\Inbox\InboxMessage;
use App\Http\Controllers\Api\Player\PresenceController;
use App\Models\Admin\ChatFilterCase;
use App\Models\Game\Moderation\ChatMute;
use App\Models\Game\Moderation\PlayerReport;
use App\Models\User\Ban;
use App\Models\User\PlayerData;
use App\Models\User\User;
use Auth;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\View;

class UsersController extends AdminToolController
{
    protected static string $name = 'Users';

    protected static string $description = 'View & Manage Users';

    protected static string $iconComponent = 'icons.users';

    protected static Permissions $neededPermission = Permissions::VIEW_USERS;

    const PER_PAGE = 25;

    const USER_DROPDOWN_PER_PAGE = 20;

    public const FILTERS = ['all', 'staff', 'banned', 'muted', 'reported'];

    public const SORTS = ['name', 'newest', 'active'];

    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : 'all';
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : ($search === '' ? 'newest' : 'name');
        $now = Carbon::now();

        $query = User::query()->with('roles');

        if ($search !== '') {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $query->where(fn (Builder $query) => $query
                ->where('id', $search)
                ->orWhere('last_known_username', 'like', $like)
                ->when(ctype_digit($search), fn (Builder $query) => $query->orWhere('steam_id', 'like', $search.'%'))
                ->when(strlen($search) >= 8 && ! ctype_digit($search), fn (Builder $query) => $query->orWhere('id', 'like', $like)));

            // Exact hits (ID, Steam ID, name) first
            $query->orderByRaw('case when id = ? or steam_id = ? or last_known_username = ? then 0 else 1 end', [
                $search, ctype_digit($search) ? $search : '-1', $search,
            ]);
        }

        match ($filter) {
            'banned' => $query->whereIn('id', DB::table('bans')->select('user_id')
                ->where('start_date', '<=', $now)->where('end_date', '>', $now)),
            'muted' => $query->whereIn('id', ChatMute::active()->select('user_id')),
            'reported' => $query->whereIn('id', PlayerReport::where('handled', false)->select('reported_user_id')),
            'staff' => $query->whereHas('roles'),
            default => null,
        };

        match ($sort) {
            'name' => $query->orderBy('last_known_username'),
            'active' => $query->orderByDesc(DB::table('game_user')->selectRaw('max(created_at)')->whereColumn('game_user.user_id', 'users.id')),
            default => $query->orderByDesc('created_at'),
        };

        $users = $query->orderBy('id')->paginate(static::PER_PAGE)->withQueryString();
        $ids = $users->pluck('id');

        $selected = $request->query('user') === null ? null : User::find((string) $request->query('user'));

        return view('admin.tools.user-list', [
            'userList' => $users,
            'searchString' => $search,
            'filter' => $filter,
            'sort' => $sort,
            'counts' => [
                'all' => User::count(),
                'staff' => User::whereHas('roles')->count(),
                'banned' => DB::table('bans')->where('start_date', '<=', $now)->where('end_date', '>', $now)->distinct()->count('user_id'),
                'muted' => ChatMute::active()->distinct()->count('user_id'),
                'reported' => PlayerReport::where('handled', false)->distinct()->count('reported_user_id'),
            ],
            'bannedIds' => DB::table('bans')->whereIn('user_id', $ids)
                ->where('start_date', '<=', $now)->where('end_date', '>', $now)->pluck('user_id')->unique()->flip(),
            'mutedIds' => ChatMute::active()->whereIn('user_id', $ids)->pluck('user_id')->unique()->flip(),
            'openReports' => PlayerReport::where('handled', false)->whereIn('reported_user_id', $ids)
                ->groupBy('reported_user_id')->selectRaw('reported_user_id, count(*) as total')->pluck('total', 'reported_user_id'),
            'lastMatches' => DB::table('game_user')->whereIn('user_id', $ids)
                ->groupBy('user_id')->selectRaw('user_id, max(created_at) as last_at')->pluck('last_at', 'user_id'),
            'selected' => $selected,
            'summary' => $selected === null ? null : $this->summary($selected),
        ]);
    }

    /**
     * What the side panel of the user list shows. Reads the player data without creating it.
     */
    private function summary(User $user): array
    {
        $now = Carbon::now();

        return [
            'playerData' => PlayerData::where('user_id', $user->id)->first(),
            'matches' => DB::table('game_user')->where('user_id', $user->id)->count(),
            'lastMatch' => DB::table('game_user')->where('user_id', $user->id)->max('created_at'),
            'online' => DB::table('player_presences')->where('user_id', $user->id)
                ->where('last_seen_at', '>=', $now->copy()->subSeconds(PresenceController::ONLINE_SECONDS))->first(),
            'activeBan' => $user->bans()->where('start_date', '<=', $now)->where('end_date', '>', $now)->orderByDesc('end_date')->first(),
            'bans' => $user->bans()->count(),
            'activeMute' => ChatMute::active()->where('user_id', $user->id)->orderByDesc('muted_until')->first(),
            'reportsAgainst' => PlayerReport::where('reported_user_id', $user->id)->count(),
            'openReports' => PlayerReport::where('reported_user_id', $user->id)->where('handled', false)->count(),
            'reportsMade' => PlayerReport::where('reporting_user_id', $user->id)->count(),
            'chatCases' => ChatFilterCase::where('user_id', $user->id)->count(),
            'inbox' => $user->inboxMessages()->count(),
        ];
    }

    public function details(User $user)
    {
        if(!Auth::user()->can(Permissions::VIEW_USERS->value))
            abort(403, 'No Permission to view this Page');

        $this->overrideTitle('User Details: '.$user->last_known_username);

        return view('admin.tools.user-details', [
            'user' => $user,
        ]);
    }

    public function edit(User $user, EditUserRequest $request)
    {
        if(!Auth::user()->can(Permissions::EDIT_USERS->value))
            abort(403);

        $playerData = $user->playerData();

        $playerData->currency_a = $request->currencyA;
        $playerData->currency_b = $request->currencyB;
        $playerData->currency_c = $request->currencyC;

        $playerData->last_faction = $request->lastFaction;
        $playerData->last_runner = $request->lastRunner;
        $playerData->last_hunter = $request->lastHunter;

        $playerData->has_played_dg_1 = $request->hasPlayedDG1;
        $playerData->hunter_faction_level = $request->hunterFactionLevel;
        $playerData->runner_faction_level = $request->runnerFactionLevel;

        $playerData->save();

        foreach (Characters::cases() as $character) {
            $characterData = $playerData->characterDataForCharacter($character);
            $characterData->level = $request->{'level'.$character->value};
            $characterData->save();
        }

        Session::flash('alert-success', 'Edits Saved Successfully!');

        return redirect()->back();
    }

    #[IgnorePermissionCheck]
    public function getUsersForDropdown(Request $request)
    {
        // only allow the retrieval of the dropdown if we have the view users permission or inbox mailer because there we need it.
        if(!Auth::check() || !(Auth::user()->can(Permissions::VIEW_USERS->value) || Auth::user()->can(Permissions::INBOX_MAILER->value)))
            abort(403);

        $searchTerm = $request->input('term');

        if($searchTerm === null)
            abort(400, 'Search term must be provided.');

        $query = User::orderBy('last_known_username')
            ->orWhere('id', 'LIKE', '%'.$searchTerm.'%')
            ->orWhere('steam_id', 'LIKE', '%'.$searchTerm.'%')
            ->orWhere('last_known_username', 'LIKE', '%'.$searchTerm.'%')
            ->select(['id', 'last_known_username']);

        /** @var Collection|LengthAwarePaginator $users */
        $users = $query->paginate(static::USER_DROPDOWN_PER_PAGE);

        $result = [];
        $users->each(function ($user) use (&$result) {
            $result[] = [
                'id' => $user->id,
                'text' => $user->last_known_username.' ('.$user->id.')',
            ];
        });

        return [
            'results' => $result,
            'pagination' => [
                'more' => $users->currentPage() < $users->lastPage(),
            ],
        ];
    }

    /**
     * Gives the user one role (or none). The role's permissions come with it, so admin area access
     * and patchlines follow right away. Only admins may do this, and not for themselves.
     */
    public function setRole(User $user, Request $request)
    {
        $admin = Auth::user();
        if (! $admin->hasRole(Roles::Admin->value)) {
            abort(403, 'Only admins can change roles.');
        }

        $validated = $request->validate([
            'role' => ['required', 'string', 'in:none,'.implode(',', array_column(Roles::cases(), 'value'))],
        ]);

        if ($user->id === $admin->id) {
            Session::flash('alert-error', 'You can\'t change your own role. Ask another admin.');

            return back();
        }

        $before = $user->staffRole();
        $after = Roles::tryFrom($validated['role']);

        if ($before === $after && $user->roles()->count() <= 1) {
            Session::flash('alert-success', 'Nothing changed.');

            return back();
        }

        // One role per user: the higher roles already include what the lower ones may do
        $user->syncRoles($after === null ? [] : [$after->value]);

        Log::channel('daily')->info('Role changed', [
            'user' => $user->last_known_username.' ('.$user->id.')',
            'from' => $before?->value,
            'to' => $after?->value,
            'by' => $admin->last_known_username.' ('.$admin->id.')',
        ]);

        Session::flash('alert-success', e($user->last_known_username ?? $user->id).' is now '
            .($after === null ? 'a normal player without staff access.' : ($after === Roles::Admin ? 'an ' : 'a ').$after->label().'.'));

        return back();
    }

    public function reset(User $user)
    {
        if(!Auth::user()->can(Permissions::EDIT_USERS->value))
            abort(403);

        $user->playerData()->delete();
        return redirect()->back();
    }

    public function bans(User $user)
    {
        if(!Auth::user()->can(Permissions::USER_BANS->value))
            abort(403);

        $bans = $user->bans;
        $this->overrideTitle('Bans for User: '.$user->id.'('.$user->last_known_username.')');

        return view('admin.tools.user-bans', [
            'user' => $user,
            'bans' => $bans,
        ]);
    }

    public function banPost(User $user, Ban $ban, BanPostRequest $request) {
        if($request->editMethod === HttpMethod::DELETE) {
            $ban->delete();
            Session::flash('alert-success', 'Ban Deleted Successfully!');
            return back();
        }

        $ban->ban_reason = $request->reason;
        $ban->start_date = Carbon::parse($request->startDate, 'Europe/Berlin');
        $ban->end_date = Carbon::parse($request->endDate, 'Europe/Berlin');
        $ban->save();

        Session::flash('alert-success', 'Ban Edited Successfully!');

        return back();
    }

    public function createBan(User $user) {
        if(!Auth::user()->can(Permissions::USER_BANS->value))
            abort(403);

        $newBan = new Ban();
        $newBan->ban_reason = 'Placeholder';
        $newBan->start_date = Carbon::now()->addWeek();
        $newBan->end_date = Carbon::now()->addWeeks(2);
        $newBan->user()->associate($user);

        $newBan->save();

        Session::flash('alert-success', 'Ban Created Successfully!');

        return back();
    }

    public function inbox(User $user)
    {
        if(!Auth::user()->can(Permissions::VIEW_USERS->value))
            abort(403, 'You are not allowed to view the inbox of users.');

        $allowEdit = Auth::user()->can(Permissions::EDIT_USERS->value);

        /** @var InboxMessage[]|Collection $messages */
        $messages = $user->inboxMessages()->withTrashed()->get();

        $this->overrideTitle('Inbox for User: '.$user->last_known_username);
        return view('admin.tools.user-inbox', [
            'messages' => $messages,
            'allowEdit' => $allowEdit,
            'user' => $user,
        ]);
    }

    public function inboxMessagePost(InboxMessagePostRequest $request, User $user, InboxMessage $message)
    {
        switch ($request->submitAction) {
            case HttpMethod::DELETE:
                $message->delete();
                Session::flash('alert-success', 'Message Deleted Successfully!');
                break;
            case HttpMethod::PUT:
                $message->title = $request->title;
                $message->body = $request->body;
                $message->flag = $request->flag;
                $message->tag = $request->tag;
                $message->expire_at = $request->expireAt;
                $message->setClaimables($request->rewards);
                $message->save();
                Session::flash('alert-success', 'Message successfully saved!');
                break;
        }

        return back();
    }
}
