<?php

namespace App\Http\Controllers\Api\Og;

use App\Http\Controllers\Controller;
use App\Models\Game\Og\OgChallengeProgress;
use App\Models\User\User;
use Illuminate\Http\Request;

/**
 * extensions/challenges/* calls that exist only in the original Deathgarden client
 * (Bloodharvest uses executeChallengeProgressionOperationBatch instead).
 * Request keys come from TheExit_BE.exe (report §2); response shapes reuse the Bloodharvest
 * progression entry and are not verified against the OG client yet.
 */
class OgChallengeController extends Controller
{
    public function getChallengeProgression(Request $request)
    {
        $data = $this->validateChallenge($request);

        return response()->json(OgChallengeProgress::for($data['userId'], $data['challengeId'])->toEntry());
    }

    public function getChallengeProgressionBatch(Request $request)
    {
        $data = $request->validate([
            'data.userId' => 'required|string|exists:users,id',
            'data.challengeIds' => 'present|array',
            'data.challengeIds.*' => 'string',
        ])['data'];

        $stored = OgChallengeProgress::where('user_id', $data['userId'])
            ->whereIn('challenge_id', $data['challengeIds'])
            ->get()
            ->keyBy('challenge_id');

        $batch = collect($data['challengeIds'])->map(
            fn (string $id) => ($stored[$id] ?? OgChallengeProgress::for($data['userId'], $id))->toEntry()
        );

        return response()->json(['progressionBatch' => $batch->values()]);
    }

    public function saveChallengeProgression(Request $request)
    {
        $data = $this->validateChallenge($request, ['data.progression' => 'required|numeric|min:0']);

        $progress = OgChallengeProgress::for($data['userId'], $data['challengeId']);
        $progress->value = (int) $data['progression'];
        $progress->save();

        return response()->json($progress->toEntry());
    }

    public function completeChallengeProgression(Request $request)
    {
        $data = $this->validateChallenge($request);

        $progress = OgChallengeProgress::for($data['userId'], $data['challengeId']);
        $progress->completed = true;
        $progress->save();

        return response()->json($progress->toEntry());
    }

    public function resetChallengeProgression(Request $request)
    {
        $data = $this->validateChallenge($request);

        $progress = OgChallengeProgress::for($data['userId'], $data['challengeId']);
        $progress->value = 0;
        $progress->completed = false;
        $progress->rewards_claimed = false;
        $progress->save();

        return response()->json($progress->toEntry());
    }

    /**
     * Marks the rewards as claimed. Granting the rewards needs the OG reward data, which is not
     * known yet (report §6), so nothing is granted and the call is logged with the request.
     */
    public function claimChallengeRewards(Request $request)
    {
        $data = $this->validateChallenge($request, ['data.challengeType' => 'nullable|string']);

        $progress = OgChallengeProgress::for($data['userId'], $data['challengeId']);
        if (!$progress->completed)
            return response('Challenge not completed.', 418);

        $progress->rewards_claimed = true;
        $progress->save();

        return response()->json(['challengeId' => $progress->challenge_id, 'rewards' => []]);
    }

    protected function validateChallenge(Request $request, array $extraRules = []): array
    {
        return $request->validate([
            'data.userId' => 'required|string|exists:'.User::class.',id',
            'data.challengeId' => 'required|string|max:128',
            ...$extraRules,
        ])['data'];
    }
}
