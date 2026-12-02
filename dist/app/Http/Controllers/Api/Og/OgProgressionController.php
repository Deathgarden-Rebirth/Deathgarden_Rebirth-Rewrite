<?php

namespace App\Http\Controllers\Api\Og;

use App\Enums\Game\Og\OgGroupType;
use App\Http\Controllers\Controller;
use App\Models\Game\Og\OgProgressionGroup;
use App\Models\User\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * extensions/progression/* for the original Deathgarden client.
 *
 * Differences to Bloodharvest (docs/og-compat-report.md §2, §3):
 *  - OG group ids (TheHartHunterGroup, ..., HunterMetadata) instead of RunnerGroupA-F / HunterGroupA-D
 *  - OG keeps its loadout in HunterMetadata / RunnerMetadata (FactionMetadataGroupData)
 *  - updateMetadataGroup is sent without "reason" and "playerId"
 *  - getMetadataGroup exists only in OG
 * Metadata is stored as sent by the client, since its shape is client-owned.
 */
class OgProgressionController extends Controller
{
    public function initOrGetGroups(Request $request)
    {
        $data = $request->validate([
            'data.skipProgressionGroups' => 'required|boolean',
            'data.skipMetadataGroups' => 'required|boolean',
            'data.playerId' => 'nullable|string',
        ])['data'];

        $user = $this->resolveUser($data['playerId'] ?? null);
        $groups = OgProgressionGroup::allForUser($user);

        $progression = [];
        $metadata = [];
        foreach ($groups as $group) {
            if (!$data['skipProgressionGroups'] && $group->object_id->hasProgression())
                $progression[] = $group->toProgressionGroup();
            if (!$data['skipMetadataGroups'] && $group->object_id->hasMetadata())
                $metadata[] = $group->toMetadataGroup();
        }

        return response()->json([
            'progressionGroups' => $progression,
            'metadataGroups' => $metadata,
        ]);
    }

    public function updateMetadataGroup(Request $request)
    {
        $data = $request->validate([
            'data.objectId' => ['required', Rule::enum(OgGroupType::class)],
            'data.version' => 'required|integer',
            'data.metadata' => 'present|array',
            // Sent by Bloodharvest only, accepted but not required.
            'data.reason' => 'nullable',
            'data.playerId' => 'nullable|string',
        ])['data'];

        $user = $this->resolveUser($data['playerId'] ?? null);
        $group = OgProgressionGroup::forUser($user, OgGroupType::from($data['objectId']));
        $group->metadata = $data['metadata'];
        ++$group->version;
        $group->save();

        return response()->json([
            'userId' => $user->id,
            'objectId' => $group->object_id->value,
            'version' => $group->version,
            'stateName' => 'MetadataGroups',
            'schemaVersion' => 1,
            'data' => $group->toMetadataGroup()['data'],
        ]);
    }

    public function getMetadataGroup(Request $request)
    {
        $data = $request->validate([
            'data.objectId' => ['required', Rule::enum(OgGroupType::class)],
            'data.tokenId' => 'nullable|string',
        ])['data'];

        $group = OgProgressionGroup::forUser(Auth::user(), OgGroupType::from($data['objectId']));

        return response()->json($group->toMetadataGroup());
    }

    /**
     * The match host requests groups of other players, like on Bloodharvest.
     */
    protected function resolveUser(?string $playerId): User
    {
        if ($playerId === null)
            return Auth::user();

        return User::findOrFail($playerId);
    }
}
