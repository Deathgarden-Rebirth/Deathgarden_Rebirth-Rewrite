<?php

namespace App\Http\Middleware;

use App\Models\User\Ban;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Experiment: answers every game request of a banned player with 401/403, so a running game (also mid-match,
 * through the richPresence heartbeat every 30 seconds) notices the ban without waiting for the next locker room.
 * Login, the ban status and what the game needs to reach its ban screen stay reachable.
 */
class RejectBannedPlayers
{
    public const CACHE_KEY = 'banned-player-';

    public const LOG_KEY = 'banned-player-logged-';

    public const CACHE_SECONDS = 20;

    // Relative to the site root
    public const EXEMPT_PATHS = [
        'api/v1/auth/*',
        'api/v1/players/ban/status',
        'api/v1/healthcheck',
        'api/v1/config/*',
        'api/v1/utils/contentVersion/*',
        'api/v1/services/tex',
        'api/v1/consent/*',
        'metrics/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('moderation.reject_banned_players', false) || $request->is(...self::EXEMPT_PATHS)) {
            return $next($request);
        }

        $userId = Auth::id();
        if ($userId === null) {
            return $next($request);
        }

        try {
            $banned = self::isBanned($userId);
        } catch (Throwable $e) {
            // Never break the game because the ban check failed
            Log::warning('Ban check failed, letting the request through: '.$e->getMessage());
            $banned = false;
        }

        if (! $banned) {
            return $next($request);
        }

        if (Cache::add(self::LOG_KEY.$userId, true, 60)) {
            Log::info("Rejected game request of banned player {$userId}: {$request->method()} /{$request->path()}");
        }

        $status = (int) config('moderation.reject_banned_status', 451);
        if (! in_array($status, [401, 403, 451], true)) {
            $status = 451;
        }

        return response()->json(['message' => 'Unauthenticated.', 'reason' => 'banned'], $status);
    }

    /**
     * Same check as players/ban/status, cached for a few seconds per player.
     */
    public static function isBanned(string $userId): bool
    {
        return (bool) Cache::remember(self::CACHE_KEY.$userId, self::CACHE_SECONDS, function () use ($userId) {
            $now = Carbon::now()->toDateTimeString();

            return Ban::where('user_id', $userId)
                ->where('start_date', '<', $now)
                ->where('end_date', '>', $now)
                ->exists() ? 1 : 0;
        });
    }

    public static function forget(string $userId): void
    {
        Cache::forget(self::CACHE_KEY.$userId);
    }
}
