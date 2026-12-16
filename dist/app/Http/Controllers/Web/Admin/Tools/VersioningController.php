<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Enums\Auth\Permissions;
use App\Http\Requests\Api\Admin\Tools\SaveVersioningRequest;
use App\Models\Admin\Versioning\CurrentCatalogVersion;
use App\Models\Admin\Versioning\CurrentContentVersion;
use App\Models\Admin\Versioning\CurrentGameVersion;
use Illuminate\Support\Facades\Session;

/**
 * Game, content and catalog version. Not a tool of its own any more: the versions are edited on the
 * Game Updates page (FileManagerController), next to the paks they belong to.
 */
class VersioningController extends AdminToolController
{
    protected static string $name = 'Game Updates';

    protected static string $description = 'Manage the Game, Content & Catalog Versions';

    protected static string $iconComponent = 'icons.arrow-left-right';

    protected static Permissions $neededPermission = Permissions::FILE_UPLOAD;

    public function index()
    {
        return redirect(route('file-manager.index').'#versions');
    }

    public function save(SaveVersioningRequest $request)
    {
        $versions = [
            'Game version' => [CurrentGameVersion::get()?->gameVersion, $request->gameVersion, fn () => (new CurrentGameVersion($request->gameVersion))->save()],
            'Content version' => [CurrentContentVersion::get()?->contentVersion, $request->contentVersion, fn () => (new CurrentContentVersion($request->contentVersion))->save()],
            'Catalog version' => [CurrentCatalogVersion::get()?->catalogVersion, $request->catalogVersion, fn () => (new CurrentCatalogVersion($request->catalogVersion))->save()],
        ];

        $saved = [];
        $failed = [];

        foreach ($versions as $label => [$old, $new, $save]) {
            if ($old === $new) {
                continue;
            }

            $result = $save();
            if ($result === true) {
                $saved[] = e($label).': '.e($old ?? 'none').' → '.e($new);
            } else {
                $failed[] = e($label).(is_string($result) ? ': '.e($result) : '');
            }
        }

        if ($saved !== []) {
            Session::flash('alert-success', 'Saved<br>'.implode('<br>', $saved));
        }
        if ($failed !== []) {
            Session::flash('alert-error', 'Could not save<br>'.implode('<br>', $failed));
        }
        if ($saved === [] && $failed === []) {
            Session::flash('alert-success', 'Nothing changed.');
        }

        return redirect(route('file-manager.index').'#versions');
    }
}
