<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Classes\Analytics\MatchAnalyticsQueries;
use App\Classes\Moderation\MatchChatHistory;
use App\Enums\Auth\Permissions;
use App\Http\Requests\Api\Admin\Tools\HandleChatMessageRequest;
use App\Models\Admin\Analytics\AnalyticsMatch;
use App\Models\Admin\Archive\ArchivedGame;
use App\Models\Admin\BadChatMessage;
use App\Models\Admin\ChatFilterCase;
use App\Models\Admin\ProfanityTerm;
use App\Models\Game\Moderation\ChatModerationAction;
use App\Models\Game\Moderation\ChatMute;
use App\Models\User\User;
use App\Services\Moderation\ChatConsequences;
use App\Services\Moderation\ModerationInbox;
use App\Services\Moderation\ProfanityCategory;
use App\Services\Moderation\ProfanityMatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Redirect;
use Session;

class ChatMessageController extends AdminToolController
{
    public const TABS = [
        'open' => 'Open',
        'handled' => 'Handled',
        'all' => 'All',
        'names' => 'Player names',
        'mutes' => 'Mutes',
    ];

    protected static string $name = 'Chat Profanity Alarm';

    protected static string $description = 'View Triggered Chat Messages';

    protected static string $iconComponent = 'icons.chat';

    protected static Permissions $neededPermission = Permissions::CHAT_REPORTS;

    public function index(Request $request)
    {
        $tab = (string) $request->query('tab', 'open');
        $tab = $tab === 'unhandled' ? 'open' : $tab;
        $tab = array_key_exists($tab, self::TABS) ? $tab : 'open';
        $search = trim((string) $request->query('search', ''));
        $category = ProfanityCategory::tryFrom((string) $request->query('category', ''));
        $like = '%'.addcslashes($search, '\\%_').'%';

        $data = match ($tab) {
            'names' => $this->nameEntries($search, $like),
            'mutes' => $this->muteEntries($search, $like),
            default => $this->cases($tab, $search, $like, $category),
        };

        return view('admin.tools.chat-messages', $data + [
            'stats' => $this->stats(),
            'tab' => $tab,
            'search' => $search,
            'category' => $category,
        ]);
    }

    public function handleCase(HandleChatMessageRequest $request, ChatFilterCase $case, ChatConsequences $consequences)
    {
        if ($case->user === null && $request->consequence !== BadChatMessage::CONSEQUENCE_FALSE_POSITIVE && $request->consequence !== 'none') {
            Session::flash('alert-error', 'The player of this case no longer exists.');

            return Redirect::back();
        }

        [$consequence, $consequenceText, $changes] = $this->applyConsequence($request, $consequences, $case->user_id, $case, null);
        $case->markHandled($consequence, $consequenceText, \Auth::user());

        if ($request->consequence === BadChatMessage::CONSEQUENCE_FALSE_POSITIVE) {
            $changes = $this->applyFalsePositive($request, "case #{$case->id}");
        }

        Session::flash('alert-success', implode(' ', ['Case handled.', ...$changes]));

        return Redirect::back();
    }

    public function reopenCase(ChatFilterCase $case, ChatConsequences $consequences)
    {
        $case->reopen();
        $consequences->record('reopen', $case->user_id, \Auth::user(), null, [], $case);

        Session::flash('alert-success', 'Case reopened. Mutes and bans stay until they are lifted.');

        return Redirect::back();
    }

    /**
     * Single entries: flagged player names.
     */
    public function handleMessage(HandleChatMessageRequest $request, BadChatMessage $message, ChatConsequences $consequences)
    {
        if ($message->user === null && $request->consequence !== BadChatMessage::CONSEQUENCE_FALSE_POSITIVE && $request->consequence !== 'none') {
            Session::flash('alert-error', 'The player of this entry no longer exists.');

            return Redirect::back();
        }

        [$consequence, $consequenceText, $changes] = $this->applyConsequence($request, $consequences, $message->user_id, null, $message);

        $message->consequence = $consequence;
        $message->consequences = $consequenceText;
        $message->handled = true;
        $message->handledBy()->associate(\Auth::user());
        $message->save();

        if ($request->consequence === BadChatMessage::CONSEQUENCE_FALSE_POSITIVE) {
            $changes = $this->applyFalsePositive($request, "flagged entry #{$message->id}");
        }

        Session::flash('alert-success', implode(' ', ['Handled entry saved successfully.', ...$changes]));

        return Redirect::back();
    }

    public function reopenMessage(BadChatMessage $message, ChatConsequences $consequences)
    {
        $message->handled = false;
        $message->save();

        $consequences->record('reopen', $message->user_id, \Auth::user(), $message);

        Session::flash('alert-success', 'Entry moved back to unhandled. Mutes and bans stay until they are lifted.');

        return Redirect::back();
    }

    public function unmute(ChatMute $chatMute, ChatConsequences $consequences)
    {
        if ($chatMute->isActive()) {
            $consequences->unmute($chatMute, \Auth::user());
            Session::flash('alert-success', 'Chat mute lifted, the player was told in the inbox.');
        }

        return Redirect::back();
    }

    /**
     * Cases only exist once their match is over, so running matches don't show up here.
     */
    public static function getNotificationText(): ?string
    {
        $open = ChatFilterCase::open()->count()
            + BadChatMessage::where('type', BadChatMessage::TYPE_USERNAME)->where('handled', false)->count();

        if ($open > 0) {
            return 'There are Unhandled Chat Messages';
        }

        return null;
    }

    /**
     * Runs the preset (one inbox message at most) and records it in the history.
     *
     * @return array{0: string, 1: string, 2: list<string>} consequence, consequence text, messages for the admin
     */
    private function applyConsequence(HandleChatMessageRequest $request, ChatConsequences $consequences, string $userId, ?ChatFilterCase $case, ?BadChatMessage $message): array
    {
        $admin = \Auth::user();
        $label = BadChatMessage::CONSEQUENCES[$request->consequence];
        $notes = trim((string) $request->consequences);
        $changes = [];

        switch ($request->consequence) {
            case 'warning':
                $case !== null ? $consequences->warnCase($case, $admin) : $consequences->warn($message, $admin);
                $changes[] = 'Warning sent to the player\'s inbox.';
                break;
            case 'chat-mute':
                $consequences->mute($userId, $request->until, $notes === '' ? null : $notes, $admin, $message, $case);
                $label .= ' until '.ModerationInbox::formatTime($request->until);
                $changes[] = 'Chat muted until '.ModerationInbox::formatTime($request->until).', the player was told in the inbox.';
                break;
            case 'temporary-ban':
            case 'permanent-ban':
                $until = $request->consequence === 'temporary-ban' ? $request->until : null;
                $ban = $consequences->ban($userId, $until, $request->banReason, $admin, $message, $case);
                $label .= $until === null ? '' : ' until '.ModerationInbox::formatTime($until);
                $changes[] = "Ban #{$ban->id} created.";
                break;
            default:
                $consequences->record($request->consequence, $userId, $admin, $message, $notes === '' ? [] : ['notes' => $notes], $case);
        }

        return [$request->consequence, $notes === '' ? $label : $label.': '.$notes, $changes];
    }

    private function cases(string $tab, string $search, string $like, ?ProfanityCategory $category): array
    {
        $query = ChatFilterCase::query()->with(['user', 'hostUser', 'handledBy', 'messages', 'actions.admin']);

        if ($tab !== 'all') {
            $query->where('handled', $tab === 'handled');
        }

        if ($category !== null) {
            $query->where('categories', 'like', '%"'.$category->value.'"%');
        }

        if ($search !== '') {
            $query->where(function (Builder $query) use ($search, $like) {
                $query->where('user_id', $search)
                    ->orWhere('match_id', $search)
                    ->orWhere('terms', 'like', $like)
                    ->orWhereHas('user', fn (Builder $user) => $user->where('last_known_username', 'like', $like))
                    ->orWhereHas('messages', fn (Builder $message) => $message->where('message', 'like', $like));
            });
        }

        $cases = $query
            ->orderBy('handled')
            ->orderByDesc('severity')
            ->orderByDesc('hit_count')
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $userIds = $cases->pluck('user_id')->unique()->values();
        $matchIds = $cases->pluck('match_id')->filter()->unique()->values();

        $archived = ArchivedGame::whereIn('id', $matchIds)->get()->keyBy('id');
        $maps = AnalyticsMatch::whereIn('id', $matchIds)->pluck('biome', 'id')
            ->map(fn (?string $biome) => $biome === null ? null : MatchAnalyticsQueries::biomeName($biome));

        return [
            'cases' => $cases,
            'previousCases' => ChatFilterCase::countable()->whereIn('user_id', $userIds)
                ->groupBy('user_id')->select('user_id', DB::raw('count(*) as total'))->pluck('total', 'user_id'),
            'matches' => $archived,
            'maps' => $maps,
            'chats' => MatchChatHistory::forMatches($matchIds, $archived),
            'mutes' => $this->activeMutes($userIds),
        ];
    }

    private function nameEntries(string $search, string $like): array
    {
        $query = BadChatMessage::query()
            ->with(['user', 'hostUser', 'handledBy'])
            ->where('type', BadChatMessage::TYPE_USERNAME);

        if ($search !== '') {
            $query->where(fn (Builder $query) => $query->where('message', 'like', $like)
                ->orWhere('user_id', $search)
                ->orWhereHas('user', fn (Builder $user) => $user->where('last_known_username', 'like', $like)));
        }

        $messages = $query->orderBy('handled')->latest()->latest('id')->paginate(20)->withQueryString();
        $userIds = $messages->pluck('user_id')->unique()->values();

        return [
            'messages' => $messages,
            'offenses' => ChatFilterCase::countable()->whereIn('user_id', $userIds)
                ->groupBy('user_id')->select('user_id', DB::raw('count(*) as total'))->pluck('total', 'user_id'),
            'actions' => ChatModerationAction::with('admin')->whereIn('bad_chat_message_id', $messages->pluck('id'))
                ->orderBy('created_at')->orderBy('id')->get()->groupBy('bad_chat_message_id'),
            'mutes' => $this->activeMutes($userIds),
        ];
    }

    /**
     * All active chat mutes, soonest end first.
     */
    private function muteEntries(string $search, string $like): array
    {
        $query = ChatMute::active()->with(['user', 'creator']);

        if ($search !== '') {
            $query->where(fn (Builder $query) => $query->where('user_id', $search)
                ->orWhere('reason', 'like', $like)
                ->orWhereHas('user', fn (Builder $user) => $user->where('last_known_username', 'like', $like)));
        }

        return ['activeMutes' => $query->orderBy('muted_until')->orderBy('id')->paginate(20)->withQueryString()];
    }

    private function activeMutes($userIds)
    {
        return ChatMute::active()->whereIn('user_id', $userIds)->orderByDesc('muted_until')->get()->unique('user_id')->keyBy('user_id');
    }

    /**
     * @return array{open: int, names: int, lastDay: int, lastWeek: int, topOffenders: list<array{user: ?User, userId: string, total: int}>}
     */
    private function stats(): array
    {
        $now = Carbon::now();

        $top = ChatFilterCase::countable()
            ->where('opened_at', '>=', $now->copy()->subDays(30))
            ->groupBy('user_id')
            ->select('user_id', DB::raw('count(*) as total'))
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $users = User::whereIn('id', $top->pluck('user_id'))->get()->keyBy('id');

        return [
            'open' => ChatFilterCase::open()->count(),
            'names' => BadChatMessage::where('type', BadChatMessage::TYPE_USERNAME)->where('handled', false)->count(),
            'lastDay' => ChatFilterCase::where('opened_at', '>=', $now->copy()->subDay())->count(),
            'lastWeek' => ChatFilterCase::where('opened_at', '>=', $now->copy()->subWeek())->count(),
            'topOffenders' => $top->map(fn ($row) => [
                'user' => $users->get($row->user_id),
                'userId' => $row->user_id,
                'total' => (int) $row->total,
            ])->all(),
        ];
    }

    /**
     * @return list<string> Messages for the admin.
     */
    private function applyFalsePositive(HandleChatMessageRequest $request, string $source): array
    {
        $changes = [];

        foreach ($request->allow as [$language, $word]) {
            $word = mb_strtolower(trim($word), 'UTF-8');
            if (! array_key_exists($language, ProfanityTerm::LANGUAGES) || ProfanityMatcher::validateTerm($word) !== null) {
                continue;
            }

            $term = ProfanityTerm::findEntry($word, $language) ?? new ProfanityTerm(['term' => $word, 'language' => $language]);
            $term->fill([
                'category' => ProfanityCategory::Allow,
                'is_active' => true,
                'source' => $term->exists ? $term->source : ProfanityTerm::SOURCE_ADMIN,
                'notes' => $term->notes ?? "False positive in {$source}",
            ])->save();

            $changes[] = 'Added "'.e($word).'" to the allowlist.';
        }

        foreach ($request->disable as [$language, $entry]) {
            $term = ProfanityTerm::findEntry($entry, $language);
            if ($term === null || ! $term->is_active) {
                continue;
            }

            $term->is_active = false;
            $term->save();

            $changes[] = 'Disabled "'.e($entry).'".';
        }

        return $changes;
    }
}
