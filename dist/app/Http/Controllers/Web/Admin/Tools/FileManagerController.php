<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Enums\Auth\Permissions;
use App\Enums\Launcher\Patchline;
use App\Models\GameFile;
use App\Models\GameFileUpload;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class FileManagerController extends AdminToolController
{
    protected static string $name = 'Game Updates';

    protected static string $description = 'Versions, Paks & Mods for the Launcher';

    protected static string $iconComponent = 'icons.file-manager';

    protected static Permissions $neededPermission = Permissions::FILE_UPLOAD;

    /**
     * Starts the upload of one file, or picks up an unfinished upload of the same file
     * (same name, size, modification time and patchline) where it stopped.
     */
    public function startUpload(Request $request): JsonResponse
    {
        $validated = $request->validate([
            // The name ends up in a disk path, so it must be a bare file name
            'filename' => ['required', 'string', 'max:255', 'regex:/^[^\\\\\/:*?"<>|\x00-\x1F]+$/', 'not_in:.,..'],
            'size' => ['required', 'integer', 'min:1'],
            'last_modified' => ['required', 'integer'],
            'patchline' => ['required', Rule::enum(Patchline::class)],
        ]);

        $fingerprint = hash('sha256', implode('|', [$validated['patchline'], $validated['filename'], $validated['size'], $validated['last_modified']]));

        $upload = GameFileUpload::firstOrCreate(
            ['user_id' => Auth::id(), 'fingerprint' => $fingerprint],
            ['patchline' => $validated['patchline'], 'filename' => $validated['filename'], 'size' => $validated['size']],
        );

        // The partial file went missing or is shorter than recorded, or its running hash can't be continued:
        // start this file over
        $disk = GameFileUpload::getDisk();
        $partSize = $disk->exists($upload->getPartPath()) ? $disk->size($upload->getPartPath()) : 0;
        if ($partSize < $upload->received || ! $upload->hasUsableHashState()) {
            $upload->received = 0;
            $upload->hash_state = null;
            $upload->save();
        }

        return response()->json($this->uploadState($upload));
    }

    /**
     * Appends one chunk, sent as the raw request body. The chunk must start exactly where the
     * upload currently ends; otherwise 409 tells the client where to continue from.
     */
    public function uploadChunk(Request $request, string $upload): JsonResponse
    {
        $offset = $request->query('offset');
        $data = $request->getContent();
        $checksum = $request->header('X-Chunk-Sha256');

        if (! is_numeric($offset) || $data === '') {
            return response()->json(['message' => 'Missing offset or chunk data'], 422);
        }

        return DB::transaction(function () use ($upload, $offset, $data, $checksum) {
            $upload = GameFileUpload::whereKey($upload)->where('user_id', Auth::id())->lockForUpdate()->firstOrFail();

            if ((int) $offset !== $upload->received) {
                return response()->json(['message' => 'Offset does not match the upload', ...$this->uploadState($upload)], 409);
            }

            if (strlen($data) > GameFileUpload::CHUNK_SIZE || $upload->received + strlen($data) > $upload->size) {
                return response()->json(['message' => 'Chunk is too large', ...$this->uploadState($upload)], 422);
            }

            if ($checksum !== null && ! hash_equals(strtolower($checksum), hash('sha256', $data))) {
                return response()->json(['message' => 'Chunk was damaged in transit', 'damaged' => true, ...$this->uploadState($upload)], 422);
            }

            $upload->appendChunk($data);

            return response()->json($this->uploadState($upload));
        });
    }

    /**
     * Publishes completely uploaded files to the launcher, keeping the hash history of files they replace.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $rowCount = count((array) $request->input('uploads'));

        $validated = $request->validate([
            'patchline' => ['required', Rule::enum(Patchline::class)],
            'is_additional' => ['required', 'boolean'],
            'uploads' => ['required', 'array', 'min:1'],
            'uploads.*' => ['required', 'uuid', 'distinct'],
            'game_path' => ['required', 'array', "size:$rowCount"],
            'game_path.*' => ['required', 'string', 'max:255'],
            'file_action' => ['required', 'array', "size:$rowCount"],
            'file_action.*' => ['required', 'integer', 'in:0,1'],
            'game_mod_name' => ['nullable', 'array'],
            'game_mod_name.*' => ['nullable', 'string', 'max:128'],
            'game_mod_description' => ['nullable', 'array'],
            'game_mod_description.*' => ['nullable', 'string', 'max:255'],
        ]);

        $patchline = Patchline::from($validated['patchline']);
        $uploads = GameFileUpload::whereKey($validated['uploads'])->where('user_id', Auth::id())->get()->keyBy('id');

        foreach ($validated['uploads'] as $i => $uploadId) {
            $upload = $uploads->get($uploadId);

            // The size on disk is checked too: the partial file may have been lost since its chunks arrived.
            // A long-lived worker may still have that file's size from an earlier request in PHP's stat cache.
            if ($upload !== null) {
                clearstatcache(true, $upload->getLocalPath());
            }
            if ($upload === null || ! $upload->isComplete() || $upload->patchline !== $patchline
                || ! is_file($upload->getLocalPath()) || filesize($upload->getLocalPath()) !== $upload->size) {
                throw ValidationException::withMessages(["uploads.$i" => 'This file has not been uploaded completely. Select it again to resume the upload.']);
            }
        }

        $duplicateFiles = [];
        $overwrittenFiles = [];
        $uploadedFiles = [];

        foreach ($validated['uploads'] as $i => $uploadId) {
            $upload = $uploads->get($uploadId);

            $result = $this->publishUpload($upload, $patchline, [
                'game_path' => $validated['game_path'][$i],
                'action' => (int) $validated['file_action'][$i],
                'is_additional' => (bool) $validated['is_additional'],
                'name' => $validated['game_mod_name'][$i] ?? null,
                'description' => $validated['game_mod_description'][$i] ?? null,
            ]);

            match ($result) {
                'duplicate' => $duplicateFiles[] = e($upload->filename),
                'overwritten' => $overwrittenFiles[] = $uploadedFiles[] = e($upload->filename),
                'uploaded' => $uploadedFiles[] = e($upload->filename),
            };
        }

        if (count($uploadedFiles) === 0) {
            Session::flash('alert-error', 'No files were uploaded');
        }

        if (count($overwrittenFiles) > 0) {
            Session::flash('alert-warning', 'Files uploaded successfully. The following files was overwritten: <br>'.implode('<br>', $overwrittenFiles));
        }

        if (count($duplicateFiles) > 0) {
            Session::flash('alert-warning', 'The following files with the same hash already exist: <br>'.implode('<br>', $duplicateFiles));
        }

        if (count($uploadedFiles) > 0) {
            Session::flash('alert-success', 'Files uploaded successfully <br>'.implode('<br>', $uploadedFiles));
        }

        // The page reloads itself after a script upload, so the flashed alerts show there
        if ($request->expectsJson()) {
            return response()->json(['redirect' => url()->previous()]);
        }

        return redirect()->back();
    }

    /**
     * Moves a complete upload into the launcher's file storage and records it. A file that already
     * exists under this name becomes the history of the new one, so launchers can still recognise
     * and remove its outdated versions.
     *
     * @param  array{game_path: string, action: int, is_additional: bool, name: ?string, description: ?string}  $attributes
     * @return 'duplicate'|'overwritten'|'uploaded'
     */
    protected function publishUpload(GameFileUpload $upload, Patchline $patchline, array $attributes): string
    {
        $filehash = $upload->finalHash();

        $gameFile = GameFile::where('filename', $upload->filename)->where('patchline', $patchline)->latest()->first() ?? new GameFile;

        if ($gameFile->hash === $filehash) {
            $upload->delete();

            return 'duplicate';
        }

        $previousFile = null;
        if (isset($gameFile->id)) {
            $previousFile = $gameFile;
            $gameFile = $previousFile->replicate();
            $gameFile->child_id = $previousFile->id;
        }

        $gameFile->filename = $upload->filename;
        $gameFile->hash = $filehash;
        $gameFile->patchline = $patchline;

        if (filled($attributes['name'])) {
            $gameFile->name = $attributes['name'];
        }

        if (filled($attributes['description'])) {
            $gameFile->description = $attributes['description'];
        }

        $gameFile->is_additional = $attributes['is_additional'];
        $gameFile->game_path = $attributes['game_path'];
        $gameFile->action = $attributes['action'];

        $disk = GameFile::getDisk();
        $disk->makeDirectory(strtolower($patchline->name));
        if (! rename($upload->getLocalPath(), $disk->path($gameFile->getDiskPath()))) {
            throw new RuntimeException("Could not move the upload of {$upload->filename} into place");
        }

        DB::transaction(function () use ($previousFile, $gameFile) {
            if ($previousFile !== null) {
                $previousFile->action = 0;
                $previousFile->save();
            }

            $gameFile->save();
        });

        // The saved hooks clear the launchers' cached mod list before the commit, so a launcher polling in
        // between could cache the old list again for good. Clear it once more now that the rows are committed.
        GameFile::forgetModListCache();

        $upload->delete();

        return $previousFile !== null ? 'overwritten' : 'uploaded';
    }

    /**
     * @return array{id: string, received: int, size: int, chunk_size: int}
     */
    protected function uploadState(GameFileUpload $upload): array
    {
        return [
            'id' => $upload->id,
            'received' => $upload->received,
            'size' => $upload->size,
            'chunk_size' => GameFileUpload::CHUNK_SIZE,
        ];
    }

    public function index(Request $request): View
    {
        $patchline = Patchline::tryFrom($request->input('patchline')) ?? Patchline::LIVE;

        $allFiles = GameFile::where('patchline', $patchline)
            ->where('is_additional', (bool) $request->input('additional_files'))
            ->withFileHistory();

        return view('admin.tools.file-manager', [
            'patchline' => $patchline,
            'showAdditionalFiles' => (bool) $request->input('additional_files'),
            'files' => $allFiles,
        ]);
    }

    public function update(GameFile $file_manager): RedirectResponse
    {
        $file_manager->action = (int) ! $file_manager->action->value;

        if ($file_manager->save()) {
            Session::flash('alert-success', 'File '.$file_manager->filename.' was successfully marked for '.($file_manager->action->value ? 'add' : 'delete'));
        } else {
            Session::flash('alert-error', 'Failed to mark file '.$file_manager->filename.' for '.($file_manager->action->value ? 'add' : 'delete'));
        }

        return redirect()->back();
    }

    public function destroy(GameFile $file_manager): RedirectResponse
    {
        $file_manager->delete();

        Session::flash('alert-success', 'File '.$file_manager->filename.' was successfully deleted');

        return redirect()->back();
    }
}
