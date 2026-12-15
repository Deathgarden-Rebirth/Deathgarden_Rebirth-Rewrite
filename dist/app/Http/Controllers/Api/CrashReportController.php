<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin\CrashReport;
use App\Models\User\User;
use Illuminate\Http\Request;

/**
 * Receives the summary of a game crash from our crash reporter (CrashReportClient.exe, which TheExit_BE.exe starts
 * with -ServiceApi=<backend URL>). There is no game session at that point, so the request is anonymous; the Steam
 * id comes from the Steam client's registry key and is only used to link the report to a player.
 * Sending the same crash again (the reporter retries) updates the existing row.
 */
class CrashReportController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'crashGuid' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'steamId' => ['nullable', 'string', 'regex:/^[0-9]{17}$/'],
            'gameVersion' => ['nullable', 'string', 'max:64'],
            'engineVersion' => ['nullable', 'string', 'max:64'],
            'buildConfiguration' => ['nullable', 'string', 'max:32'],
            'crashType' => ['nullable', 'string', 'max:32'],
            'secondsSinceStart' => ['nullable', 'numeric', 'min:0'],
            'os' => ['nullable', 'string', 'max:128'],
            'cpu' => ['nullable', 'string', 'max:128'],
            'gpu' => ['nullable', 'string', 'max:128'],
            'ramGb' => ['nullable', 'numeric', 'min:0', 'max:65535'],
            'wineVersion' => ['nullable', 'string', 'max:32'],
            'wineHost' => ['nullable', 'string', 'max:128'],
            'language' => ['nullable', 'string', 'max:16'],
            'unattended' => ['nullable', 'boolean'],
            'errorMessage' => ['nullable', 'string', 'max:4000'],
            'callstack' => ['nullable', 'string', 'max:16000'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'bugsplatCrashId' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]*$/'],
            'bugsplatUrl' => ['nullable', 'string', 'max:255', 'url:https'],
            'reporterVersion' => ['nullable', 'string', 'max:16'],
        ]);

        $steamId = $data['steamId'] ?? null;
        [$module, $signature] = CrashReport::classify($data['callstack'] ?? null);
        $bugsplatUrl = $data['bugsplatUrl'] ?? null;
        if ($bugsplatUrl && !str_ends_with(parse_url($bugsplatUrl, PHP_URL_HOST) ?? '', '.bugsplat.com'))
            $bugsplatUrl = null;

        $report = CrashReport::updateOrCreate(
            ['crash_guid' => $data['crashGuid']],
            [
                'steam_id' => $steamId,
                'user_id' => $steamId ? User::findBySteamID((int)$steamId)?->id : null,
                'game_version' => ($data['gameVersion'] ?? null) ?: 'unknown',
                'engine_version' => $data['engineVersion'] ?? null,
                'build_configuration' => $data['buildConfiguration'] ?? null,
                'crash_type' => $data['crashType'] ?? null,
                'seconds_since_start' => isset($data['secondsSinceStart']) ? (int)$data['secondsSinceStart'] : null,
                'os' => $data['os'] ?? null,
                'cpu' => $data['cpu'] ?? null,
                'gpu' => $data['gpu'] ?? null,
                'ram_gb' => isset($data['ramGb']) ? (int)$data['ramGb'] : null,
                'wine_version' => ($data['wineVersion'] ?? null) ?: null,
                'wine_host' => ($data['wineHost'] ?? null) ?: null,
                'language' => $data['language'] ?? null,
                'unattended' => (bool)($data['unattended'] ?? false),
                'crash_module' => $module,
                'signature' => $signature,
                'error_message' => ($data['errorMessage'] ?? null) ?: null,
                'callstack' => $data['callstack'] ?? null,
                'comment' => isset($data['comment']) && trim($data['comment']) !== '' ? trim($data['comment']) : null,
                'bugsplat_crash_id' => ($data['bugsplatCrashId'] ?? null) ?: null,
                'bugsplat_url' => $bugsplatUrl,
                'reporter_version' => $data['reporterVersion'] ?? null,
            ],
        );

        return response()->json(['id' => $report->id]);
    }
}
