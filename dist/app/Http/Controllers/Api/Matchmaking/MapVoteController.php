<?php

namespace App\Http\Controllers\Api\Matchmaking;

use App\Http\Controllers\Controller;
use App\Http\Responses\Api\Matchmaking\MapVoteLines;
use App\Services\Matchmaking\MapVoteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The map vote screen of the game: what the vote of the player's match looks like right now, and voting.
 */
class MapVoteController extends Controller
{
    public function __construct(private readonly MapVoteService $service)
    {
    }

    public function index(Request $request)
    {
        return $this->answer($request);
    }

    /**
     * Votes and/or readies up. The vote screen sends its values in the address (the exe's HTTP bridge sends no body):
     * choice = 0 to 2 for a card or 3 for the random map, ready = 1 when the player is done, leave = 1 to leave the match.
     * The answer is always the vote as it is now, so a refused vote simply does not show.
     */
    public function vote(Request $request)
    {
        $user = Auth::user();
        if ($request->boolean('leave')) {
            $this->service->leave($user);

            return $this->answer($request);
        }

        $game = $this->service->gameFor($user);

        if ($game !== null) {
            $choice = $request->input('choice');
            if (is_numeric($choice) && (int) $choice == $choice)
                $this->service->vote($game, $user, (int) $choice);

            if ($request->boolean('ready'))
                $this->service->ready($game, $user);
        }

        return $this->answer($request);
    }

    private function answer(Request $request)
    {
        $user = Auth::user();
        $game = $this->service->gameFor($user);
        $state = $game === null ? null : $this->service->state($game, $user);

        if ($request->query('format') === 'lines')
            return response(MapVoteLines::make($state), 200, ['Content-Type' => 'text/plain; charset=utf-8']);

        return response()->json(['serverTime' => now()->getTimestamp(), 'vote' => $state]);
    }
}
