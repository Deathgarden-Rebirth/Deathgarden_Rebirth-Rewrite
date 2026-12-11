<?php

namespace App\Http\Controllers\Api;

use App\Classes\Analytics\MatchAnalyticsRecorder;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * gameDataAnalytics endpoints. The game ignores the answer, so these always return 200;
 * what is stored is decided in MatchAnalyticsRecorder.
 */
class AnalyticsController extends Controller
{
    public function batch(Request $request)
    {
        $user = Auth::user();
        $events = $request->input('body');

        if ($user !== null && is_array($events)) {
            MatchAnalyticsRecorder::recordBatch($user, $events);
        }

        return response('', 200);
    }

    public function single(Request $request)
    {
        $user = Auth::user();
        $data = $request->input('data');

        if ($user !== null && $request->input('eventType') === 'EndOfMatchMetric' && is_array($data)) {
            MatchAnalyticsRecorder::recordEndOfMatch($user, $data);
        }

        return response('', 200);
    }
}
