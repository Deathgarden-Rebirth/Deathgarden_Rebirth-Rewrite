<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\APIClients\HttpMethod;
use App\Enums\Auth\Permissions;
use App\Enums\Game\Faction;
use App\Enums\Game\Message\GameNewsRedirectMode;
use App\Enums\Game\Message\MessageType;
use App\Http\Requests\Api\Admin\Tools\SubmitGameNewsRequest;
use App\Models\Game\Messages\News;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;

class GameNewsController extends AdminToolController
{
    protected static string $name = 'Game News';

    protected static string $description = 'Create & Edit Game News';

    protected static string $iconComponent = 'icons.gamenews';

    protected static Permissions $neededPermission = Permissions::GAME_NEWS;

    /** Folders in the public disk the game loads the news images from, by form field */
    public const IMAGE_FOLDERS = [
        SubmitGameNewsRequest::POP_UP_BACKGROUND => 'news/banners/popup',
        SubmitGameNewsRequest::IN_GAME_BACKGROUND => 'news/banners/inGame_large',
        SubmitGameNewsRequest::IN_GAME_THUMBNAIL => 'news/banners/inGame_small',
    ];

    public const FILTERS = ['all', News::STATUS_LIVE, News::STATUS_SCHEDULED, News::STATUS_ENDED, News::STATUS_DISABLED];

    public function index(Request $request)
    {
        $filter = in_array($request->query('status'), self::FILTERS, true) ? $request->query('status') : 'all';
        $now = Carbon::now();

        $all = News::orderByDesc('from_date')->orderByDesc('created_at')->get();
        $counts = $all->countBy(fn (News $news) => $news->adminStatus($now));

        // Live news first, then the ones that start next, then the rest from newest to oldest
        $order = [News::STATUS_LIVE => 0, News::STATUS_SCHEDULED => 1, News::STATUS_ENDED => 2, News::STATUS_DISABLED => 3];
        $newsList = $all
            ->filter(fn (News $news) => $filter === 'all' || $news->adminStatus($now) === $filter)
            ->sortBy(fn (News $news) => $order[$news->adminStatus($now)])
            ->values();

        return view('admin.tools.game-news', [
            'newsList' => $newsList,
            'filter' => $filter,
            'counts' => $counts,
            'total' => $all->count(),
            'images' => $this->images(),
            'editing' => (string) $request->query('edit', ''),
            'now' => $now,
        ]);
    }

    public function create()
    {
        $news = new News;
        $news->from_date = Carbon::today();
        $news->to_date = Carbon::today()->addWeek();
        $news->message_type = MessageType::InGameNews;
        $news->faction = Faction::None;
        $news->save();

        Session::flash('alert-success', 'Draft created. It stays hidden from players until you enable it.');

        return Redirect::route(self::class, ['edit' => $news->uuid]);
    }

    public function duplicate(News $news)
    {
        $copy = $news->replicate();
        $copy->enabled = false;
        $copy->title = mb_substr('Copy of '.$news->title, 0, 255);
        $copy->save();

        Session::flash('alert-success', 'Copied "'.e($news->title).'" as a disabled draft.');

        return Redirect::route(self::class, ['edit' => $copy->uuid]);
    }

    public function submit(News $news, SubmitGameNewsRequest $request)
    {
        switch (HttpMethod::tryFrom($request->input(SubmitGameNewsRequest::SUBMIT_METHOD))) {
            case HttpMethod::PUT:
                $this->updateNews($news, $request);

                return Redirect::route(self::class, array_filter([
                    'status' => $request->query('status'),
                    'edit' => $news->uuid,
                ]));
            case HttpMethod::DELETE:
                $title = $news->title;
                $news->delete();
                Session::flash('alert-success', 'Deleted the news "'.e($title).'".');
                break;
            default:
        }

        return Redirect::route(self::class, array_filter(['status' => $request->query('status')]));
    }

    protected function updateNews(News $news, SubmitGameNewsRequest $request): void
    {
        $news->enabled = $request->input(SubmitGameNewsRequest::ENABLED) !== null;
        $news->title = $request->input(SubmitGameNewsRequest::TITLE);
        $news->body = $request->input(SubmitGameNewsRequest::DESCRIPTION);

        $news->message_type = MessageType::tryFrom($request->input(SubmitGameNewsRequest::MESSSAGE_TYPE));
        $news->faction = Faction::tryFrom($request->input(SubmitGameNewsRequest::FACTION, Faction::None->value)) ?? Faction::None;
        $news->one_time_news = $request->input(SubmitGameNewsRequest::ONE_TIME_NEWS) !== null;
        $news->should_quit_game = $request->input(SubmitGameNewsRequest::QUIT_GAME) !== null;
        $news->one_match = $request->input(SubmitGameNewsRequest::COMPLETE_ONE_MATCH) !== null;

        $news->redirect_mode = GameNewsRedirectMode::tryFrom($request->input(SubmitGameNewsRequest::REDIRECT_MODE, GameNewsRedirectMode::None->value)) ?? GameNewsRedirectMode::None;
        $news->redirect_item = $request->input(SubmitGameNewsRequest::REDIRECT_ITEM);
        $news->redirect_url = $request->input(SubmitGameNewsRequest::REDIRECT_URL);

        $news->background_image = $request->input(SubmitGameNewsRequest::POP_UP_BACKGROUND);
        $news->in_game_news_background_image = $request->input(SubmitGameNewsRequest::IN_GAME_BACKGROUND);
        $news->in_game_news_thumbnail = $request->input(SubmitGameNewsRequest::IN_GAME_THUMBNAIL);

        $news->from_date = $request->input(SubmitGameNewsRequest::FROM_DATE);
        $news->to_date = $request->input(SubmitGameNewsRequest::TO_DATE);
        $news->display_x_times = $request->input(SubmitGameNewsRequest::DISPLAY_X_TIMES);
        $news->max_player_level = $request->input(SubmitGameNewsRequest::MAX_PLAYER_LEVEL);

        if ($news->save()) {
            Session::flash('alert-success', 'Saved the news "'.e($news->title).'".');
        } else {
            Session::flash('alert-error', 'The news "'.e($news->title).'" could not be saved.');
        }
    }

    /**
     * Image names the game knows (file name without extension) with their URL for the previews, per form field.
     *
     * @return array<string, array<string, string>>
     */
    protected function images(): array
    {
        $disk = Storage::disk('public');
        $images = [];

        foreach (self::IMAGE_FOLDERS as $field => $folder) {
            $images[$field] = [];
            foreach ($disk->files($folder) as $file) {
                $images[$field][pathinfo($file, PATHINFO_FILENAME)] = $disk->url($file);
            }
            ksort($images[$field], SORT_NATURAL | SORT_FLAG_CASE);
        }

        return $images;
    }
}
