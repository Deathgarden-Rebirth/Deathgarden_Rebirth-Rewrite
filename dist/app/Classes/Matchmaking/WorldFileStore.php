<?php

namespace App\Classes\Matchmaking;

use Illuminate\Support\Facades\Storage;

/**
 * The generated world of a match, shared by the host through the game's file service.
 *
 * After building the procedural world, the host serializes it (AWorldBuilderInstanceDataProvider_Writer) and uploads
 * it to {FileServiceApi}/file/{gameVersion}/{seed}/{GameMode-Biome}. When the upload succeeds (HTTP 200-206) the other
 * players download the same URL and load the world from it (AWorldBuilderInstanceDataProvider_Deserializer) instead of
 * generating it themselves; when it fails, or the download answers 404, they generate it from the seed.
 *
 * Files are stored per match and deleted when the match is archived or deleted, or by world-files:prune.
 */
class WorldFileStore
{
    public const DIRECTORY = 'world-files';

    /** Bigger uploads are refused (the serialized worlds are about 230 KB). */
    public const MAX_BYTES = 20 * 1024 * 1024;

    public static function validKey(string $gameVersion, string $seed, string $mapName): bool
    {
        return preg_match('/^[A-Za-z0-9._-]{1,64}$/', $gameVersion) === 1
            && preg_match('/^-?\d{1,20}$/', $seed) === 1
            && preg_match('/^[A-Za-z0-9_-]{1,128}$/', $mapName) === 1;
    }

    public static function put(string $matchId, string $gameVersion, string $seed, string $mapName, string $contents): void
    {
        Storage::disk('local')->put(static::path($matchId, $gameVersion, $seed, $mapName), $contents);
    }

    /**
     * The file of the given key, from whichever match uploaded it last. Null when there is none.
     */
    public static function get(string $gameVersion, string $seed, string $mapName): ?string
    {
        if (! static::validKey($gameVersion, $seed, $mapName)) {
            return null;
        }
        // Only validated characters reach the pattern, so it cannot leave the directory
        $files = glob(Storage::disk('local')->path(static::DIRECTORY.'/*/'.$gameVersion.'/'.$seed.'/'.$mapName.'.bin')) ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));

        foreach ($files as $file) {
            $contents = @file_get_contents($file);
            if ($contents !== false && $contents !== '') {
                return $contents;
            }
        }

        return null;
    }

    public static function deleteForMatch(string $matchId): void
    {
        if (preg_match('/^[0-9a-f-]{36}$/i', $matchId) === 1) {
            Storage::disk('local')->deleteDirectory(static::DIRECTORY.'/'.strtolower($matchId));
        }
    }

    /**
     * Deletes the files of matches whose folder is older than $hours, for matches that never got archived.
     *
     * @return int number of match folders deleted
     */
    public static function prune(int $hours): int
    {
        $disk = Storage::disk('local');
        $limit = time() - $hours * 3600;
        $deleted = 0;
        foreach ($disk->directories(static::DIRECTORY) as $directory) {
            if (@filemtime($disk->path($directory)) < $limit) {
                $disk->deleteDirectory($directory);
                $deleted++;
            }
        }

        return $deleted;
    }

    private static function path(string $matchId, string $gameVersion, string $seed, string $mapName): string
    {
        return static::DIRECTORY.'/'.strtolower($matchId).'/'.$gameVersion.'/'.$seed.'/'.$mapName.'.bin';
    }
}
