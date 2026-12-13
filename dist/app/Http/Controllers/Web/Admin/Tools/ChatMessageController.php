<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Classes\Moderation\MatchChatHistory;
use App\Enums\Auth\Permissions;
use App\Http\Requests\Api\Admin\Tools\HandleChatMessageRequest;
use App\Models\Admin\Archive\ArchivedGame;
use App\Models\Admin\BadChatMessage;
use App\Models\Admin\ProfanityTerm;
use App\Models\Game\Moderation\ChatModerationAction;
use App\Models\Game\Moderation\ChatMute;
use App\Services\Moderation\ChatConsequences;
use App\Services\Moderation\ModerationInbox;
use App\Models\User\User;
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
        'unhandled' => 'Unhandled',
        'handled' => 'Handled',
        'all' => 'All',
    ];

    public const TYPES = [
        BadChatMessage::TYPE_CHAT => 'Chat messages',
        BadChatMessage::TYPE_USERNAME => 'Player names',
    ];

    protected static string $name = 'Chat Profanity Alarm';

    protected static string $description = 'View Triggered Chat Messages';

    protected static string $iconComponent = 'icons.chat';

    protected static Permissions $neededPermission = Permissions::CHAT_REPORTS;

    public function index(Request $request)
    {
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'unhandled';
        $search = trim((string) $request->query('search', ''));
        $category = ProfanityCategory::tryFrom((string) $request->query('category', ''));
        $type = array_key_exists($request->query('type'), self::TYPES) ? $request->query('type') : null;

        $query = BadChatMessage::query()->with(['user', 'hostUser', 'handledBy']);

        if ($tab !== 'all') {
            $query->where('handled', $tab === 'handled');
        }

        if ($category !== null) {
            $query->where('category', $category->value);
        }

        if ($type !== null) {
            $query->where('type', $type);
        }

        if ($search !== '') {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $query->where(function (Builder $query) use ($search, $like) {
                $query->where('message', 'like', $like)
                    ->orWhere('user_id', $search)
                    ->orWhereHas('user', fn (Builder $user) => $user->where('last_known_username', 'like', $like));
            });
        }

        $messages = $query->latest()->latest('id')->paginate(20)->withQueryString();

        $userIds = $messages->pluck('user_id')->unique()->values();
        $offenses = self::countableOffenses(BadChatMessage::query())
            ->whereIn('user_id', $userIds)
            ->groupBy('user_id')
            ->select('user_id', DB::raw('count(*) as total'))
            ->pluck('total', 'user_id');

        $matches = ArchivedGame::whereIn('id', $messages->pluck('match_id')->filter()->unique()->values())
            ->get()
            ->keyBy('id');

        $chats = MatchChatHistory::forMatches($messages->pluck('match_id'), $matches);

        $actions = ChatModerationAction::with('admin')
            ->whereIn('bad_chat_message_id', $messages->pluck('id'))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy('bad_chat_message_id');

        $mutes = ChatMute::active()->whereIn('user_id', $userIds)->orderByDesc('muted_until')->get()->unique('user_id')->keyBy('user_id');

        return view('admin.tools.chat-messages', [
            'messages' => $messages,
            'offenses' => $offenses,
            'matches' => $matches,
            'chats' => $chats,
            'actions' => $actions,
            'mutes' => $mutes,
            'stats' => $this->stats(),
            'tab' => $tab,
            'search' => $search,
            'category' => $category,
            'type' => $type,
        ]);
    }

    public function handleMessage(HandleChatMessageRequest $request, BadChatMessage $message, ChatConsequences $consequences)
    {
        $admin = \Auth::user();
        $label = BadChatMessage::CONSEQUENCES[$request->consequence];
        $notes = trim((string) $request->consequences);
        $changes = [];

        if ($message->user === null && in_array($request->consequence, ['warning', 'chat-mute', ...HandleChatMessageRequest::BAN_CONSEQUENCES], true)) {
            Session::flash('alert-error', 'The player of this entry no longer exists.');

            return Redirect::back();
        }

        switch ($request->consequence) {
            case 'warning':
                $consequences->warn($message, $admin);
                $changes[] = 'Warning sent to the player\'s inbox.';
                break;
            case 'chat-mute':
                $consequences->mute($message->user_id, $request->until, $notes === '' ? null : $notes, $admin, $message);
                $label .= ' until '.ModerationInbox::formatTime($request->until);
                $changes[] = 'Chat muted until '.ModerationInbox::formatTime($request->until).', the player was told in the inbox.';
                break;
            case 'temporary-ban':
            case 'permanent-ban':
                $until = $request->consequence === 'temporary-ban' ? $request->until : null;
                $ban = $consequences->ban($message, $until, $request->banReason, $admin);
                $label .= $until === null ? '' : ' until '.ModerationInbox::formatTime($until);
                $changes[] = "Ban #{$ban->id} created.";
                break;
            default:
                $consequences->record($request->consequence, $message->user_id, $admin, $message, $notes === '' ? [] : ['notes' => $notes]);
        }

        $message->consequence = $request->consequence;
        $message->consequences = $notes === '' ? $label : $label.': '.$notes;
        $message->handled = true;
        $message->handledBy()->associate($admin);
        $message->save();

        if ($request->consequence === BadChatMessage::CONSEQUENCE_FALSE_POSITIVE) {
            $changes = $this->applyFalsePositive($request, $message);
        }

        Session::flash('alert-success', implode(' ', ['Handled message saved successfully.', ...$changes]));

        return Redirect::back();
    }

    public function reopenMessage(BadChatMessage $message, ChatConsequences $consequences)
    {
        $message->handled = false;
        $message->save();

        $consequences->record('reopen', $message->user_id, \Auth::user(), $message);

        Session::flash('alert-success', 'Message moved back to unhandled. Mutes and bans stay until they are lifted.');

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

    public static function getNotificationText(): ?string
    {
        $unhandledCount = BadChatMessage::where('handled', '=', false)->count();

        if($unhandledCount > 0)
            return 'There are Unhandled Chat Messages';
        return null;
    }

    /**
     * False positives don't count as offenses.
     */
    private static function countableOffenses(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereNull('consequence')
            ->orWhere('consequence', '!=', BadChatMessage::CONSEQUENCE_FALSE_POSITIVE));
    }

    /**
     * @return array{unhandled: int, lastDay: int, lastWeek: int, topOffenders: list<array{user: ?User, userId: string, total: int}>}
     */
    private function stats(): array
    {
        $now = Carbon::now();

        $top = self::countableOffenses(BadChatMessage::query())
            ->where('created_at', '>=', $now->copy()->subDays(30))
            ->groupBy('user_id')
            ->select('user_id', DB::raw('count(*) as total'))
            ->orderByDesc('total')
            ->limit(5)
            ->get();

        $users = User::whereIn('id', $top->pluck('user_id'))->get()->keyBy('id');

        return [
            'unhandled' => BadChatMessage::where('handled', false)->count(),
            'lastDay' => BadChatMessage::where('created_at', '>=', $now->copy()->subDay())->count(),
            'lastWeek' => BadChatMessage::where('created_at', '>=', $now->copy()->subWeek())->count(),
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
    private function applyFalsePositive(HandleChatMessageRequest $request, BadChatMessage $message): array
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
                'notes' => $term->notes ?? "False positive in flagged message #{$message->id}",
            ])->save();

            $changes[] = "Added \"".e($word)."\" to the allowlist.";
        }

        foreach ($request->disable as [$language, $entry]) {
            $term = ProfanityTerm::findEntry($entry, $language);
            if ($term === null || ! $term->is_active) {
                continue;
            }

            $term->is_active = false;
            $term->save();

            $changes[] = "Disabled \"".e($entry)."\".";
        }

        return $changes;
    }
}
