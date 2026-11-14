<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Admin\LauncherRelease;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the current launcher release to the launcher's updater: launcher-manifest.json, its .sig and the exes the
 * manifest lists. The bytes are served unchanged (the signature covers the exact manifest bytes) and never cached,
 * because the exe names stay the same from one version to the next.
 */
class LauncherFileController extends Controller
{
    public function show(string $fileName): BinaryFileResponse
    {
        $path = LauncherRelease::current()?->servableFilePath($fileName) ?? abort(404);

        return response()->file($path, [
            'Content-Type' => match ($fileName) {
                LauncherRelease::MANIFEST_FILE_NAME => 'application/json',
                LauncherRelease::SIGNATURE_FILE_NAME => 'text/plain; charset=utf-8',
                default => 'application/octet-stream',
            },
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }
}
