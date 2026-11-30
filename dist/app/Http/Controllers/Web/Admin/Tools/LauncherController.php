<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Classes\Launcher\LauncherReleasePublisher;
use App\Enums\Auth\Permissions;
use App\Http\Requests\Api\Admin\Tools\SaveLauncherMessageRequest;
use App\Http\Requests\Api\Admin\Tools\UploadLauncherReleaseRequest;
use App\Models\Admin\LauncherMessage;
use App\Models\Admin\LauncherRelease;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class LauncherController extends AdminToolController
{
    protected static string $name = 'Launcher';

    protected static string $description = 'Publish new updates & Set the message';

    protected static string $iconComponent = 'icons.patch-exclamation';

    protected static Permissions $neededPermission = Permissions::FILE_UPLOAD;

    public function index(): View
    {
        return view('admin.tools.launcher', [
            'launcherMessage' => LauncherMessage::getMessage(),
            'currentRelease' => LauncherRelease::current(),
            'releases' => LauncherRelease::all(),
        ]);
    }

    public function saveMessage(SaveLauncherMessageRequest $request): RedirectResponse
    {
        $success = (new LauncherMessage($request->message, $request->url))->saveMessage();

        return $success === true
            ? back()->with('alert-success', 'Message Saved')
            : back()->with('alert-error', 'Message Saving failed: '.e($success));
    }

    /**
     * Rejections are validation errors on the "release" field, so they redirect back on their own.
     */
    public function uploadRelease(UploadLauncherReleaseRequest $request, LauncherReleasePublisher $publisher): RedirectResponse
    {
        $release = $publisher->publish($request->file('release')->getRealPath());

        $successMessage = "Launcher {$release->version} published";
        if ($publisher->prunedVersions !== []) {
            $successMessage .= '. Removed old releases: '.implode(', ', $publisher->prunedVersions);
        }

        return back()->with(array_filter([
            'alert-success' => e($successMessage),
            'alert-warning' => collect($publisher->warnings)->map(fn (string $warning) => e($warning))->implode('<br>'),
        ]));
    }

    public function activateRelease(LauncherRelease $release): RedirectResponse
    {
        return $release->makeCurrent()
            ? back()->with('alert-success', e("Launcher {$release->version} is now the current release"))
            : back()->with('alert-error', 'Could not switch the current launcher release');
    }

    public function destroyRelease(LauncherRelease $release): RedirectResponse
    {
        if ($release->isCurrent()) {
            return back()->with('alert-error', 'The current release cannot be deleted. Make another release current first.');
        }

        return $release->delete()
            ? back()->with('alert-success', e("Launcher {$release->version} deleted"))
            : back()->with('alert-error', e("Could not delete launcher {$release->version}"));
    }
}
