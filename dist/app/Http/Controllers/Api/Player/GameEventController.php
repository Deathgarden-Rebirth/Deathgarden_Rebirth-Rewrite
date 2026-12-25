<?php

namespace App\Http\Controllers\Api\Player;

use App\Exceptions\GameEventException;
use App\Http\Controllers\Controller;
use App\Http\Responses\Api\Player\CurrencyResponse;
use App\Http\Responses\Api\Player\Events\GameEventEntry;
use App\Http\Responses\Api\Player\Events\GameEventLines;
use App\Models\Game\Events\GameEvent;
use App\Models\User\PlayerData;
use App\Services\Events\GameEventService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

/**
 * The Events screen of the game: which events there are, how far the player is, and claiming rewards.
 */
class GameEventController extends Controller
{
    public function __construct(private readonly GameEventService $service)
    {
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $playerData = $user->playerData();
        $language = $this->language($request);

        $events = GameEvent::visibleTo($user)
            ->load('pages.tiers', 'tiers', 'challenges')
            ->map(fn (GameEvent $event) => GameEventEntry::make($event, $playerData, $this->service, $language))
            ->all();

        if ($this->wantsLines($request))
            return $this->lines(GameEventLines::make($events, $this->wallet($playerData)));

        return response()->json(['serverTime' => now()->getTimestamp(), 'events' => $events]);
    }

    /**
     * Claims one tier, or everything that is unlocked when no tier is given. The Events screen sends its values in the
     * address (the exe's HTTP bridge sends no body) with format=lines, and a number "n" that comes back with the answer,
     * so it knows which of its claims was answered.
     */
    public function claim(Request $request)
    {
        $lines = $this->wantsLines($request);
        $user = Auth::user();
        $refuse = function (int $status, string $message, ?int $eventId = null) use ($request, $lines, $user) {
            if (! $lines)
                return response()->json(['message' => $message], $status);

            $claim = ['n' => (int) $request->input('n'), 'status' => $status, 'eventId' => $eventId ?? 0, 'tiers' => [], 'message' => $message];

            // The status is in the text: the bridge hands the game the body of an answer, not its status code
            return $this->lines(GameEventLines::make([], $this->wallet($user->playerData()), $claim));
        };

        $validator = Validator::make($request->all(), [
            'eventId' => ['required_without:tierIds', 'integer'],
            'tierId' => ['nullable', 'integer'],
            // "12,13," : several tiers at once, also of different events
            'tierIds' => ['nullable', 'string', 'max:2000', 'regex:/^[0-9,]*$/'],
            'n' => ['nullable', 'integer'],
        ]);
        if ($validator->fails())
            return $lines ? $refuse(422, $validator->errors()->first()) : response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
        $data = $validator->validated();

        if (($data['tierIds'] ?? '') !== '') {
            try {
                $result = $this->service->claimTiers($user, array_map('intval', array_filter(explode(',', $data['tierIds']), 'strlen')));
            } catch (GameEventException $e) {
                return $refuse($e->getCode(), $e->getMessage());
            }
            $playerData = $result['playerData'];
            $claimed = array_map(fn ($claim) => $claim->game_event_tier_id, $result['claims']);
            $entries = array_map(fn (GameEvent $event) => GameEventEntry::make($event, $playerData, $this->service, $this->language($request)), $result['events']);

            if (! $lines)
                return response()->json(['claimed' => $claimed, 'events' => $entries]);

            return $this->lines(GameEventLines::make($entries, $this->wallet($playerData),
                ['n' => (int) ($data['n'] ?? 0), 'status' => 200, 'eventId' => 0, 'tiers' => $claimed, 'message' => '']));
        }

        $event = GameEvent::with('pages.tiers', 'tiers', 'challenges')->find($data['eventId']);
        if ($event === null)
            return $refuse(404, 'Event not found.');

        try {
            $result = $this->service->claim($user, $event, isset($data['tierId']) ? (int) $data['tierId'] : null);
        } catch (GameEventException $e) {
            return $refuse($e->getCode(), $e->getMessage(), $event->id);
        }

        $playerData = $result['playerData'];

        if ($lines) {
            $claim = ['n' => (int) ($data['n'] ?? 0), 'status' => 200, 'eventId' => $event->id,
                'tiers' => array_map(fn ($claim) => $claim->game_event_tier_id, $result['claims']), 'message' => ''];

            return $this->lines(GameEventLines::make(
                [GameEventEntry::make($event, $playerData, $this->service, $this->language($request))], $this->wallet($playerData), $claim,
            ));
        }

        return response()->json([
            'claimed' => array_map(fn ($claim) => [
                'tierId' => $claim->game_event_tier_id,
                'reward' => GameEventEntry::reward($claim->reward_type, $claim->reward_id, $claim->amount),
                // Currency instead of an item the player already owned
                'compensated' => $claim->compensated,
            ], $result['claims']),
            'wallet' => (new CurrencyResponse($playerData->currency_a, $playerData->currency_b, $playerData->currency_c))->jsonSerialize()['list'],
            'event' => GameEventEntry::make($event, $playerData, $this->service, $this->language($request)),
        ]);
    }

    private function wantsLines(Request $request): bool
    {
        return $request->query('format') === 'lines';
    }

    private function lines(string $text)
    {
        return response($text, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /**
     * @return array{0: int, 1: int, 2: int} Iron, Blood Cells, Ink Cells
     */
    private function wallet(PlayerData $playerData): array
    {
        return [$playerData->currency_a, $playerData->currency_b, $playerData->currency_c];
    }

    /**
     * Culture of the game ("de", "pt-BR", "de-DE"), English when it is not one of the supported languages.
     */
    private function language(Request $request): string
    {
        $wanted = str_replace('_', '-', (string) $request->query('language', 'en'));
        $byLower = array_combine(array_map('strtolower', array_keys(GameEvent::LANGUAGES)), array_keys(GameEvent::LANGUAGES));

        foreach ([$wanted, explode('-', $wanted)[0]] as $candidate) {
            if (isset($byLower[strtolower($candidate)]))
                return $byLower[strtolower($candidate)];
        }

        return match (strtolower(explode('-', $wanted)[0])) {
            'zh' => 'zh-Hans',
            'pt' => 'pt-BR',
            default => 'en',
        };
    }
}
