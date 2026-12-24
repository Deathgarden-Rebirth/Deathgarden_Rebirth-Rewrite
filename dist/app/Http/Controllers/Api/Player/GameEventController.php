<?php

namespace App\Http\Controllers\Api\Player;

use App\Exceptions\GameEventException;
use App\Http\Controllers\Controller;
use App\Http\Responses\Api\Player\CurrencyResponse;
use App\Http\Responses\Api\Player\Events\GameEventEntry;
use App\Models\Game\Events\GameEvent;
use App\Services\Events\GameEventService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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

        return response()->json([
            'serverTime' => now()->getTimestamp(),
            'events' => GameEvent::visibleTo($user)
                ->load('pages.tiers', 'pages.setItem', 'tiers', 'challenges')
                ->map(fn (GameEvent $event) => GameEventEntry::make($event, $playerData, $this->service, $language))
                ->all(),
        ]);
    }

    /**
     * Claims one tier, or everything that is unlocked when no tier is given.
     */
    public function claim(Request $request)
    {
        $data = $request->validate([
            'eventId' => ['required', 'integer'],
            'tierId' => ['nullable', 'integer'],
        ]);

        $user = Auth::user();
        $event = GameEvent::with('pages.tiers', 'pages.setItem', 'tiers', 'challenges')->find($data['eventId']);
        if ($event === null)
            return response()->json(['message' => 'Event not found.'], 404);

        try {
            $result = $this->service->claim($user, $event, $data['tierId'] ?? null);
        } catch (GameEventException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getCode());
        }

        $playerData = $result['playerData'];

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
