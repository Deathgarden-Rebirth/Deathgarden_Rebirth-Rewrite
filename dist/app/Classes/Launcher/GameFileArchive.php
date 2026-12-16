<?php

namespace App\Classes\Launcher;

use App\Models\GameFile;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Bundles game files into one zip with each file at its game path, so extracting the zip into the game folder puts
 * every file where it belongs.
 *
 * A zip is named after the paths and hashes of its files, so it is built once and served until a file changes.
 * Files are stored without compression: paks are compressed already, and storing keeps building close to a copy.
 */
class GameFileArchive
{
    const DIRECTORY = 'game-file-archives';

    /**
     * Returns the absolute path of a zip holding these files, building it when it doesn't exist yet.
     *
     * @param  Collection<int, GameFile>  $files
     */
    public function pathFor(Collection $files, string $name): string
    {
        $archivePath = static::DIRECTORY.'/'.$name.'-'.$this->contentKey($files).'.zip';
        $disk = $this->disk();

        if (! $disk->exists($archivePath)) {
            $this->build($files, $archivePath);
            $this->deleteOutdated($name, $archivePath);
        }

        return $disk->path($archivePath);
    }

    /**
     * The path a file gets inside the zip: its game path relative to the game folder, e.g. TheExit/Content/Paks/a.pak.
     */
    public static function entryName(GameFile $file): string
    {
        $segments = collect(explode('/', str_replace('\\', '/', $file->game_path)))
            ->reject(fn (string $segment) => $segment === '' || $segment === '.');

        // A game path climbing out of the game folder would also climb out of wherever the zip is extracted
        if ($segments->contains('..')) {
            return basename($file->filename);
        }

        // Game paths name the file itself; older ones may only name its folder
        if ($segments->last() !== $file->filename) {
            $segments->push($file->filename);
        }

        return $segments->implode('/');
    }

    /**
     * @param  Collection<int, GameFile>  $files
     */
    protected function contentKey(Collection $files): string
    {
        $entries = $files->map(fn (GameFile $file) => static::entryName($file).':'.$file->hash)->sort()->implode("\n");

        return substr(hash('sha256', $entries), 0, 16);
    }

    /**
     * Builds the zip under a temporary name and moves it into place, so a download running at the same time
     * never gets a half-written zip.
     *
     * @param  Collection<int, GameFile>  $files
     */
    protected function build(Collection $files, string $archivePath): void
    {
        $disk = $this->disk();
        $disk->makeDirectory(static::DIRECTORY);
        $temporaryPath = $disk->path(static::DIRECTORY.'/'.Str::uuid().'.tmp');

        $zip = new ZipArchive;
        if ($zip->open($temporaryPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the game file archive');
        }

        foreach ($files as $file) {
            $entryName = static::entryName($file);
            $zip->addFile(GameFile::getDisk()->path($file->getDiskPath()), $entryName);
            $zip->setCompressionName($entryName, ZipArchive::CM_STORE);
        }

        if (! $zip->close() || ! rename($temporaryPath, $disk->path($archivePath))) {
            @unlink($temporaryPath);

            throw new RuntimeException('Could not write the game file archive');
        }
    }

    protected function deleteOutdated(string $name, string $currentPath): void
    {
        $disk = $this->disk();

        collect($disk->files(static::DIRECTORY))
            ->filter(fn (string $path) => Str::startsWith(basename($path), $name.'-') && $path !== $currentPath)
            ->each(fn (string $path) => $disk->delete($path));
    }

    protected function disk(): FilesystemAdapter
    {
        return Storage::disk('local');
    }
}
