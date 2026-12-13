<?php

namespace App\Http\Controllers\Api;

use App\Classes\Frontend\ChatMessage;
use App\Enums\Game\Matchmaking\MatchStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Moderation\CheckChatMessageRequest;
use App\Http\Requests\Api\Moderation\ReportPlayerRequest;
use App\Http\Requests\Api\Player\CheckUsernameRequest;
use App\Http\Responses\Api\Player\CheckUsernameResponse;
use App\Models\Admin\BadChatMessage;
use App\Models\Game\Matchmaking\Game;
use App\Models\Game\Moderation\ChatMute;
use App\Models\Game\Moderation\MatchChatMessage;
use App\Models\Game\Moderation\PlayerReport;
use App\Models\User\User;
use App\Services\Moderation\ProfanityFilter;
use App\Services\Moderation\ProfanityResult;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ModerationController extends Controller
{
    const CHAT_CACHE_KEY = 'chat-messages-';

    public function checkUsername(CheckUsernameRequest $request, ProfanityFilter $filter): mixed
    {
        $playerName = $request->username;

        try {
            $result = $filter->check($request->username);

            if ($result->blocked()) {
                $playerName = $filter->sanitizeName($request->username, $result);
                $this->logBadUsername(Auth::user(), User::find($request->userId) ?? Auth::user(), $request->username, $result);
            }
        } catch (Throwable $e) {
            Log::error('Username check failed, sending the name back unchanged: '.$e->getMessage(), ['exception' => $e]);
        }

        return json_encode(new CheckUsernameResponse($request->userId, $playerName));
    }

    /**
     * The game compares the response body with "false" (case insensitive): "false" blocks the message,
     * anything else (including errors) delivers it. So this answers "true"/"false" as plain text
     * and lets every message through when something goes wrong.
     */
    public function checkChatMessage(CheckChatMessageRequest $request, ProfanityFilter $filter): Response
    {
        try {
            // Lobby Host that send the request to check the message. We log him too since only the lobby host checks the messages in teh backend.
            $hostUser = Auth::user();

            $activeGame = $hostUser->games()->whereNotIn('status', [MatchStatus::Killed])->first();

            // Muted players can't chat anywhere. Their match messages are kept for moderation but don't raise an alarm.
            if ($this->isMuted($request->userId)) {
                if ($activeGame !== null) {
                    $this->storeMatchChatMessage($activeGame, $request->userId, $request->message, true, MatchChatMessage::BLOCKED_MUTED);
                }

                // The patched client blocks "muted" and tells the sender; an unpatched host only blocks "false"
                return $this->chatBody((string) config('moderation.muted_response', 'muted'));
            }

            if ($activeGame === null) {
                // Don't log and check anything if the user is not in a game, we don't care about chatting in the locker room.
                return $this->chatVerdict(true);
            }

            $gameMessages = Cache::get(static::CHAT_CACHE_KEY.$activeGame->id, []);
            $gameMessages[] = new ChatMessage(
                $activeGame->id,
                $request->userId,
                Carbon::now(),
                $request->message,
            );
            Cache::put(static::CHAT_CACHE_KEY.$activeGame->id, $gameMessages, 1800 /** 30 Minutes */);

            $result = $filter->check($request->message);
            $this->storeMatchChatMessage($activeGame, $request->userId, $request->message, $result->blocked(), $result->blocked() ? MatchChatMessage::BLOCKED_FILTER : null);

            if (! $result->blocked()) {
                return $this->chatVerdict(true);
            }

            // User that send the chat message
            $messageUser = User::find($request->userId);
            if ($messageUser !== null) {
                $this->logBadMessage($hostUser, $messageUser, $request->message, $activeGame, $result, $request->language);
            } else {
                Log::warning("Blocked a chat message of unknown user {$request->userId}.");
            }

            return $this->chatVerdict(false);
        } catch (Throwable $e) {
            Log::error('Chat message check failed, letting the message through: '.$e->getMessage(), ['exception' => $e]);

            return $this->chatVerdict(true);
        }
    }

    public function logBadMessage(User $hostUser, User $messageUser, string $message, Game $match, ?ProfanityResult $result = null, ?string $language = null): void
    {
        $badMessage = new BadChatMessage();
        $badMessage->hostUser()->associate($hostUser);
        $badMessage->user()->associate($messageUser);
        $badMessage->type = BadChatMessage::TYPE_CHAT;
        $badMessage->message = $message;
        $badMessage->match_id = $match->id;
        $badMessage->category = $result?->category()?->value;
        $badMessage->matches = $result?->toArray();
        $badMessage->language = $language;
        $badMessage->save();
    }

    private function logBadUsername(User $requestingUser, User $nameUser, string $username, ProfanityResult $result): void
    {
        // The game checks names often, keep one open entry per name.
        $alreadyLogged = BadChatMessage::where('type', BadChatMessage::TYPE_USERNAME)
            ->where('user_id', $nameUser->id)
            ->where('message', $username)
            ->where('handled', false)
            ->exists();

        if ($alreadyLogged) {
            return;
        }

        $badName = new BadChatMessage();
        $badName->hostUser()->associate($requestingUser);
        $badName->user()->associate($nameUser);
        $badName->type = BadChatMessage::TYPE_USERNAME;
        $badName->message = $username;
        $badName->category = $result->category()?->value;
        $badName->matches = $result->toArray();
        $badName->save();
    }

    private function isMuted(string $userId): bool
    {
        try {
            return ChatMute::activeFor($userId) !== null;
        } catch (Throwable $e) {
            Log::error('Could not check the chat mute of '.$userId.': '.$e->getMessage(), ['exception' => $e]);

            return false;
        }
    }

    /**
     * Keeps the full match chat for moderation. A failure here must not change the verdict.
     */
    private function storeMatchChatMessage(Game $match, string $userId, string $message, bool $blocked, ?string $blockReason = null): void
    {
        try {
            MatchChatMessage::create([
                'match_id' => $match->id,
                'user_id' => Str::isUuid($userId) ? $userId : null,
                'message' => $message,
                'blocked' => $blocked,
                'block_reason' => $blockReason,
            ]);
        } catch (Throwable $e) {
            Log::error('Could not store a match chat message: '.$e->getMessage(), ['exception' => $e]);
        }
    }

    private function chatVerdict(bool $deliver): Response
    {
        return $this->chatBody($deliver ? 'true' : 'false');
    }

    private function chatBody(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function playerReport(ReportPlayerRequest $request) {
        $reportingUser = Auth::user();

        $report = new PlayerReport();

        $report->reason = $request->reason;
        $report->details = $request->details;
        $report->match_id = $request->matchId;
        $report->player_infos = $request->playerInfos->toArray();

        $report->reportingUser()->associate($reportingUser);
        $report->reportedUser()->associate($request->reportedPlayer);
        $report->save();

        return 'OK';
    }
}
