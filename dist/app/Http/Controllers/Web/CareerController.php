<?php

namespace App\Http\Controllers\Web;

use App\Classes\Career\CareerProfile;
use App\Http\Controllers\Controller;
use App\Models\User\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View as CompView;

/**
 * Public career profiles on the website. A profile is private until its owner agrees that others may view it;
 * the owner always sees their own profile.
 */
class CareerController extends Controller
{
    const SEARCH_MIN_LENGTH = 2;

    const SEARCH_LIMIT = 25;

    /**
     * Player lookup. Only public profiles are found, so a private player can't be looked up at all.
     */
    public function index(Request $request): View
    {
        $query = trim((string) $request->input('q', ''));
        $results = collect();

        if (mb_strlen($query) >= static::SEARCH_MIN_LENGTH) {
            $search = User::query()->where('career_profile_public', true);

            if (preg_match('/^\d{17}$/', $query)) {
                // SteamID64
                $search->where('steam_id', $query);
            } else {
                $like = '%'.addcslashes($query, '\\%_').'%';
                $search->where('last_known_username', 'like', $like);
            }

            $results = $search->orderBy('last_known_username')
                ->limit(static::SEARCH_LIMIT)
                ->get(['id', 'last_known_username', 'avatar_medium', 'steam_id']);
        }

        static::setTitle('Deathgarden: Rebirth | Players');
        CompView::share('metaDescription', 'Look up Deathgarden: Rebirth players and their career profiles, and see how many players are online right now.');

        return view('web.players.index', [
            'query' => $query,
            'results' => $results,
            'minLength' => static::SEARCH_MIN_LENGTH,
        ]);
    }

    public function show(User $user): View
    {
        $isOwner = Auth::id() === $user->id;

        if (! $user->hasPublicCareerProfile() && ! $isOwner) {
            static::setTitle('Deathgarden: Rebirth | Private profile');

            return view('web.players.private', ['user' => $user]);
        }

        static::setTitle('Deathgarden: Rebirth | '.($user->last_known_username ?? 'Player').' | Career');

        return view('web.players.show', [
            'user' => $user,
            'isOwner' => $isOwner,
            'profile' => CareerProfile::build($user),
        ]);
    }

    /** "My career": the logged-in player's own profile (the auth middleware sends guests to the Steam login first). */
    public function mine(): RedirectResponse
    {
        return redirect()->route('players.show', Auth::user());
    }

    /**
     * Makes the logged-in player's profile public (only with the consent box ticked) or private again.
     */
    public function updateVisibility(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $public = $request->boolean('public');

        if ($public) {
            $request->validate(['consent' => ['accepted']], [
                'consent.accepted' => 'Please confirm that other players may view your career profile.',
            ]);
        }

        $user->career_profile_public = $public;
        $user->career_profile_consented_at = $public ? Carbon::now() : null;
        $user->save();
        CareerProfile::forget($user);

        Log::stack(['stack', 'login'])->info('User with SteamID "{id}" set their career profile to {visibility}.', [
            'id' => $user->steam_id,
            'visibility' => $public ? 'public' : 'private',
        ]);

        return redirect()->route('players.show', $user)
            ->with('career-status', $public ? 'Your career profile is now public.' : 'Your career profile is now private.');
    }

    protected static function setTitle(string $title): void
    {
        CompView::share('title', $title);
    }
}
