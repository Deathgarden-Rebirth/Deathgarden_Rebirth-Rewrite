<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Relay for Discord party invites (steam_api64.dll proxy, DeathgardenRP).
 *
 * The party lobby in the Scavenger locker room is a friends-only Steam lobby. A Discord invite carries the
 * lobby id and a random token that only the host's proxy knows (Discord keeps join secrets private). When a
 * player joins through Discord, their proxy posts its Steam id here; the host's proxy polls the list and
 * sends a Steam lobby invite, which lets the joiner into the friends-only lobby. Without the token nobody
 * can queue a request for a lobby.
 *
 * Nothing is stored in the database: requests live in the cache for two minutes.
 */
class DiscordJoinController extends Controller
{
    const TTL_SECONDS = 120;
    const MAX_PENDING = 10;
    const STEAM_ID_BASE = 76561197960265728;

    private static function rules(): array
    {
        return [
            'lobby' => ['required', 'string', 'regex:/^[0-9]{1,20}$/'],
            'token' => ['required', 'string', 'regex:/^[0-9a-f]{32}$/'],
        ];
    }

    private static function key(string $lobby, string $token): string
    {
        return 'discord-join:' . hash('sha256', $lobby . '|' . $token);
    }

    /** Joiner: "let me into this lobby". */
    public function request(Request $request)
    {
        $data = $request->validate(self::rules() + [
            'steamId' => ['required', 'string', 'regex:/^[0-9]{17}$/', function ($attribute, $value, $fail) {
                // individual Steam accounts only: 76561197960265728 + account id (32 bit)
                $id = (int)$value;
                if ($id <= self::STEAM_ID_BASE || $id > self::STEAM_ID_BASE + 0xFFFFFFFF)
                    $fail('Invalid Steam id.');
            }],
        ]);

        $key = self::key($data['lobby'], $data['token']);
        $pending = Cache::get($key, []);
        if (!in_array($data['steamId'], $pending, true) && count($pending) < self::MAX_PENDING)
            $pending[] = $data['steamId'];
        Cache::put($key, $pending, self::TTL_SECONDS);

        return response()->json(['queued' => true]);
    }

    /** Host: Steam ids waiting for a lobby invite (the list is cleared on read). */
    public function pending(Request $request)
    {
        $data = $request->validate(self::rules());

        return response()->json(['steamIds' => array_values(Cache::pull(self::key($data['lobby'], $data['token']), []))]);
    }
}
