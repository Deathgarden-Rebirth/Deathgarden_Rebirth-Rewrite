<?php

namespace App\Http\Controllers\Api\Messages;

use App\Enums\Game\Faction;
use App\Enums\Game\Message\MessageType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Messages\GameNewsMessagesRequest;
use App\Http\Responses\Api\Messages\News\GameNews;
use App\Http\Responses\Api\Messages\News\GameNewsResponse;
use App\Http\Responses\Api\Messages\News\GameNewsTranslation;
use App\Models\Game\Messages\News;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Builder;

class NewsController extends Controller
{
    /**
     * Cache key (plus the user id) with the ids of the pop-up news the player has received since the last login.
     * The Steam login clears it, so every login gets all active pop-ups again.
     * Kept in the cache and not in the session: the game sends several requests at the same time and
     * file sessions are written back by every one of them, so a value put there gets overwritten.
     */
    public const SHOWN_POPUP_NEWS_CACHE_KEY = 'shown_popup_news:';

    public static function forgetShownPopUpNews(string $userId): void
    {
        Cache::forget(self::SHOWN_POPUP_NEWS_CACHE_KEY . $userId);
    }

    public function getGameNews(GameNewsMessagesRequest $request)
    {
        $now = Carbon::now();
        $factions = [Faction::None->value];

        if($request->faction !== Faction::None)
            $factions[] = $request->faction->value;

        $query =News::where('message_type', '=', $request->messageType->value)
            ->where('enabled', '=', true)
            ->where(function (Builder $query) use ($request) {
                $query->where('max_player_level', '>=', $request->playerLevel)
                    ->orWhereNull('max_player_level');
            })
            ->whereIn('faction', $factions)
            ->whereDate('from_date', '<=', $now)
            ->whereDate('to_date', '>=', $now)
            ->orderBy('created_at', $request->sortDescending ? 'desc' : 'asc');

        $newsCollection = $query->get();

        // The client asks for pop-up news after the login and every time it gets back to the locker room.
        // Only the first request of a game session gets all active pop-ups; later ones only get pop-ups
        // that were created (or became active) since, so the same pop-up is not shown after every match.
        $userId = Auth::id();
        if ($request->messageType === MessageType::PopUpNews && $userId !== null) {
            $cacheKey = self::SHOWN_POPUP_NEWS_CACHE_KEY . $userId;
            $shown = Cache::get($cacheKey, []);
            $newsCollection = $newsCollection->reject(fn (News $news) => in_array($news->uuid, $shown, true));
            Cache::forever(
                $cacheKey,
                array_values(array_unique([...$shown, ...$newsCollection->pluck('uuid')->all()])),
            );
        }

        $response = new GameNewsResponse();

        foreach ($newsCollection as $news) {
            $newsResponse = new GameNews(
                $news->uuid,
                $news->message_type
            );

            $newsResponse->isOneTimeGameNews = $news->one_time_news;
            $newsResponse->shouldQuitTheGame = $news->should_quit_game;
            $newsResponse->onlyForPlayersThatCompletedAtLeastOneMatch = $news->one_match;
            $newsResponse->redirectMode = $news->redirect_mode;
            $newsResponse->redirectItem = $news->redirect_item;
            $newsResponse->redirectUrl = $news->redirect_url;
            $newsResponse->embeddedBackgroundImage = $news->background_image ?? 'null';
            $newsResponse->embeddedInGameNewsBackgroundImage = $news->in_game_news_background_image ?? 'null';
            $newsResponse->embeddedInGameNewsThumbnailImage = $news->in_game_news_thumbnail ?? 'null';
            $newsResponse->fromDate = $news->from_date;
            $newsResponse->toDate = $news->to_date;
            $newsResponse->displayXTimes = $news->display_x_times;
            $newsResponse->maxPlayerLevel = $news->max_player_level;

            $newsResponse->translations[] = new GameNewsTranslation(
                'EN',
                $news->title,
                $news->body,
            );

            $response->messages[] = $newsResponse;
        }

        return json_encode($response);
    }
}
