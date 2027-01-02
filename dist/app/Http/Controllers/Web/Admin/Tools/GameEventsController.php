<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Classes\Character\HunterItemConfig\HunterEmblems;
use App\Classes\Config\EventChallengeConfig;
use App\Enums\Auth\Permissions;
use App\Enums\Game\GameEventStatus;
use App\Enums\Game\GameEventType;
use App\Enums\Game\RewardType;
use App\Enums\Game\SeasonalEvent;
use App\Exceptions\GameEventException;
use App\Http\Requests\Api\Admin\Tools\SaveGameEventRequest;
use App\Models\Game\CatalogItem;
use App\Models\Game\Events\GameEvent;
use App\Models\Game\Events\GameEventPage;
use App\Services\Events\GameEventEditor;
use App\Services\Events\GameEventService;
use App\Services\Events\GameEventValidator;
use App\Services\Events\MatchExperienceEstimate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Ramsey\Uuid\Uuid;

class GameEventsController extends AdminToolController
{
    protected static string $name = 'Events';

    protected static string $description = 'Event passes & challenge tracks';

    protected static string $iconComponent = 'icons.flag';

    protected static Permissions $neededPermission = Permissions::GAME_EVENTS;

    // The names players know, the game's own ids differ for some
    const CHARACTER_NAMES = [
        'Stalker' => 'Stalker',
        'Inquisitor' => 'Inquisitor',
        'Poacher' => 'Poacher',
        'Mass' => 'Veteran',
        'BountyHunter' => 'Bounty Hunter',
        'Ink' => 'Inked',
        'Ghost' => 'Ghost',
        'Sawbones' => 'Sawbones',
        'Dash' => 'Dash',
        'Switch' => 'Switch',
        'Smoke' => 'Fog',
        'Runner' => 'Deadfall',
        'Skandi' => 'Skandi',
    ];

    public function __construct(private readonly GameEventEditor $editor)
    {
        parent::__construct();
    }

    public function index()
    {
        $order = array_flip(['live', 'playtest', 'scheduled', 'claiming', 'draft', 'ended']);

        return view('admin.tools.game-events', [
            'events' => GameEvent::withCount(['pages', 'tiers', 'challenges', 'progress', 'claims'])
                ->orderByDesc('starts_at')
                ->orderByDesc('id')
                ->get()
                ->sortBy(fn (GameEvent $event) => $order[$event->phase()])
                ->values(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'type' => ['required', Rule::enum(GameEventType::class)],
        ]);

        $event = $this->editor->create($data['name'], GameEventType::from($data['type']));
        $this->log($event, 'created');

        return redirect()->route('game-events.edit', $event);
    }

    public function edit(GameEvent $event, GameEventValidator $validator, GameEventService $service)
    {
        $check = $validator->check($event);
        $names = CatalogItem::findMany($event->tiers->where('reward_type', RewardType::Inventory)->pluck('reward_id')->unique(), ['id', 'display_name', 'meta_quality'])->keyBy('id');
        $characters = GameEventPage::charactersOf($names->modelKeys());
        $claims = $event->claims()->selectRaw('game_event_tier_id, count(*) as total')->groupBy('game_event_tier_id')->pluck('total', 'game_event_tier_id');
        $date = fn ($value) => $value?->timezone(config('app.timezone'))->format('Y-m-d\TH:i') ?? '';

        return view('admin.tools.game-event-edit', [
            'event' => $event,
            'check' => $check,
            // Only once players can be in it
            'statistics' => $event->status === GameEventStatus::Draft || $event->phase() === 'scheduled' ? null : $service->statistics($event),
            'state' => [
                'version' => $event->updated_at->getTimestamp(),
                'type' => $event->type->value,
                'name' => (object) $event->name,
                'description' => (object) $event->description,
                'theme' => ['accent' => $event->theme['accent'] ?? '#28e6d2'],
                'characters' => $event->characters,
                'decoration' => $event->decoration,
                'compensation' => (object) ($event->compensation ?: GameEvent::DEFAULT_COMPENSATION),
                'starts_at' => $date($event->starts_at),
                'ends_at' => $date($event->ends_at),
                'claim_days' => $event->claim_days,
                'pages' => $event->pages->map(fn (GameEventPage $page) => [
                    'id' => $page->id,
                    'set_item_id' => $page->set_item_id,
                    'character' => $page->character,
                    'title' => (object) $page->title,
                    'tiers' => $page->tiers->map(fn ($tier) => [
                        'id' => $tier->id,
                        'reward_type' => $tier->reward_type->value,
                        'reward_id' => $tier->reward_id,
                        'amount' => $tier->amount,
                        'required_xp' => $tier->required_xp,
                        'name' => $tier->reward_type === RewardType::Inventory && $names->has($tier->reward_id)
                            ? GameEventPage::readableItemName($names[$tier->reward_id]->display_name) : null,
                        'quality' => $names->get($tier->reward_id)?->meta_quality?->value,
                        'slot' => $names->has($tier->reward_id) ? GameEventPage::slotOf($names[$tier->reward_id]->display_name) : null,
                        'character' => $characters[$tier->reward_id] ?? null,
                        'claims' => (int) ($claims[$tier->id] ?? 0),
                    ])->all(),
                ])->all(),
                'challenges' => $event->challenges->map->only(['id', 'blueprint_path', 'faction', 'completion_value'])->all(),
            ],
            'options' => [
                'languages' => GameEvent::LANGUAGES,
                'currencies' => GameEventValidator::CURRENCIES,
                'characters' => static::CHARACTER_NAMES,
                'sets' => $this->sets(),
                'emblems' => $this->emblems(),
                'emblemCharacter' => GameEventPage::EMBLEM_CHARACTER,
                'challenges' => EventChallengeConfig::forEditor(),
                'limits' => [
                    'pages' => GameEventValidator::MAX_PAGES,
                    'xp' => GameEventValidator::MAX_TIERS_PER_PASS_PAGE,
                    'challenges' => GameEventValidator::MAX_TIERS_PER_CHALLENGE_PAGE,
                ],
                'estimate' => MatchExperienceEstimate::get(),
                'live' => $event->isPublic(),
                'saveUrl' => route('game-events.update', $event),
                'itemsUrl' => route('game-events.items'),
            ],
            'decorations' => SeasonalEvent::cases(),
            'timezone' => config('app.timezone'),
        ]);
    }

    public function update(SaveGameEventRequest $request, GameEvent $event)
    {
        try {
            $event = $this->editor->save($event, $request->validated());
        } catch (GameEventException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getCode());
        }

        $this->log($event, 'saved');
        Session::flash('alert-success', 'Saved.');

        return response()->json(['reload' => route('game-events.edit', $event)]);
    }

    /**
     * Item search of the editor.
     */
    public function items(Request $request)
    {
        $term = trim((string) $request->query('term', ''));
        if (mb_strlen($term) < 2)
            return [];

        // The catalog has underscores where the names have spaces. "_" matches any single character in LIKE, so also those
        // The names of emblems do not say what they are: "emblem" or "charm" finds all of them
        $search = preg_match('/^(?:weapon )?(?:emblem|charm)s?$/i', $term) === 1 ? '_Logo' : str_replace(['%', ' '], ['', '_'], $term);
        $items = CatalogItem::query()
            ->where('display_name', 'like', '%'.$search.'%')
            ->where('meta_has_bundle_items', false)
            ->orderBy('display_name')
            ->limit(40)
            ->get(['id', 'display_name', 'meta_quality']);
        $characters = GameEventPage::charactersOf($items->modelKeys());

        return $items
            ->map(fn (CatalogItem $item) => [
                'id' => $item->id,
                'name' => GameEventPage::readableItemName($item->display_name),
                'asset' => $item->display_name,
                'slot' => GameEventPage::slotOf($item->display_name),
                'character' => $characters[$item->id] ?? null,
                'quality' => $item->meta_quality?->value,
            ]);
    }

    public function duplicate(GameEvent $event)
    {
        return $this->action($event, 'copied', function () use ($event) {
            $copy = $this->editor->duplicate($event);

            return [$copy, 'This is the copy. Set its name and dates.'];
        });
    }

    public function playtest(GameEvent $event)
    {
        return $this->action($event, 'playtest started', fn () => [
            $this->editor->startPlaytest($event), 'Playtesters and admins see the event now.',
        ]);
    }

    public function release(GameEvent $event)
    {
        return $this->action($event, 'released', fn () => [
            $event = $this->editor->release($event),
            $event->hasStarted() ? 'The event is live for everybody.' : 'The event starts for everybody on '.$event->starts_at->format('D j M, H:i').'.',
        ]);
    }

    public function withdraw(GameEvent $event)
    {
        return $this->action($event, 'back to draft', fn () => [
            $this->editor->withdraw($event), 'The event is a draft again, nobody sees it.',
        ]);
    }

    public function end(GameEvent $event)
    {
        return $this->action($event, 'ended', fn () => [
            $this->editor->end($event), 'The event has ended. Players can still claim what they unlocked.',
        ]);
    }

    public function destroy(GameEvent $event)
    {
        try {
            $this->editor->delete($event);
            $this->log($event, 'deleted');
            Session::flash('alert-success', 'The draft is deleted.');
        } catch (GameEventException $e) {
            Session::flash('alert-error', e($e->getMessage()));

            return back();
        }

        return redirect()->route(static::class);
    }

    private function action(GameEvent $event, string $what, callable $callback): RedirectResponse
    {
        try {
            [$result, $message] = $callback();
            $this->log($result, $what);
            Session::flash('alert-success', e($message));

            return redirect()->route('game-events.edit', $result);
        } catch (GameEventException $e) {
            Session::flash('alert-error', nl2br(e($e->getMessage())));

            return redirect()->route('game-events.edit', $event);
        }
    }

    private function log(GameEvent $event, string $what): void
    {
        Log::info('Event '.$what, ['by' => Auth::user()?->last_known_username, 'event' => $event->key, 'id' => $event->id]);
    }

    /**
     * The emblems of the catalog that are a reward, not the ones every player has: best rarity first.
     */
    private function emblems(): array
    {
        $ids = array_map(fn (string $id) => Uuid::fromString($id)->toString(), array_diff(HunterEmblems::WEAPON_CHARMS, HunterEmblems::STAFF));
        $ranks = array_flip(['Ultra', 'Legendary', 'Legacy', 'Epic', 'Superior']);

        return CatalogItem::findMany($ids, ['id', 'display_name', 'meta_quality'])
            ->map(fn (CatalogItem $item) => [
                'id' => $item->id,
                'name' => GameEventPage::readableItemName($item->display_name),
                'slot' => GameEventPage::EMBLEM,
                'quality' => $item->meta_quality?->value,
                'character' => null,
            ])
            ->sortBy([fn (array $a, array $b) => ($ranks[$a['quality']] ?? 9) <=> ($ranks[$b['quality']] ?? 9), ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * All outfits of the catalog with their pieces.
     */
    private function sets(): array
    {
        $defaults = GameEventService::defaultItemIds();

        $sets = CatalogItem::where('display_name', 'like', '%fullset%')
            ->with('bundleItems:id,display_name,meta_quality')
            ->orderBy('display_name')
            ->get(['id', 'display_name'])
            ->filter(fn (CatalogItem $set) => $set->bundleItems->isNotEmpty());
        $characters = GameEventPage::charactersOf($sets->modelKeys());

        return $sets
            ->map(fn (CatalogItem $set) => [
                'id' => $set->id,
                'name' => GameEventPage::readableItemName($set->display_name),
                'character' => $characters[$set->id] ?? null,
                'default' => $set->bundleItems->every(fn (CatalogItem $piece) => in_array($piece->id, $defaults, true)),
                'pieces' => $set->bundleItems->map(fn (CatalogItem $piece) => [
                    'id' => $piece->id,
                    'name' => GameEventPage::readableItemName($piece->display_name),
                    'quality' => $piece->meta_quality?->value,
                    'slot' => GameEventPage::slotOf($piece->display_name),
                    'character' => $characters[$set->id] ?? null,
                    // The head is the piece players want most, it comes last
                ])->sortBy(fn (array $piece) => ['Weapon' => 0, 'Lower body' => 1, 'Vambrace' => 2, 'Upper body' => 3, 'Head' => 4][$piece['slot']] ?? 2)->values()->all(),
            ])
            ->values()
            ->all();
    }
}
