<?php

namespace App\Http\Controllers\Api;

use App\Classes\Launcher\LauncherReleasePublisher;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Tools\UploadLauncherReleaseRequest;
use Illuminate\Http\JsonResponse;

/**
 * Publishes launcher release zips uploaded by the launcher CI. Rejections are returned as 422 validation errors on "release".
 */
class LauncherReleaseController extends Controller
{
    public function store(UploadLauncherReleaseRequest $request, LauncherReleasePublisher $publisher): JsonResponse
    {
        $release = $publisher->publish($request->file('release')->getRealPath());

        return response()->json([
            'version' => $release->version,
            'channel' => $release->channel,
            'warnings' => $publisher->warnings,
            'pruned_versions' => $publisher->prunedVersions,
        ], 201);
    }
}
