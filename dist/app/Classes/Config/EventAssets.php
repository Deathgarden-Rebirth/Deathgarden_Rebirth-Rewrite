<?php

namespace App\Classes\Config;


/**
 * What the Events screen of the game needs to show a reward or a challenge that is not built into it: where the item's
 * asset is, which other assets must be loaded before it can be put on a character, and where its name is in the game's
 * own translations.
 *
 * Read from resources/game/event-assets.json, which is generated from the game files (items: catalog id => path, table,
 * key, name, deps; challenges: blueprint path => table, key). It is part of the code, so it is deployed with it (the
 * storage folder is not). Like the catalog it has to be generated again when items are added to the game.
 */
abstract class EventAssets
{
    private static ?array $data = null;

    /** Another file than the one of the repository, for tests */
    public static ?string $file = null;

    /**
     * @return array{path: string, table: string, key: string, name: string, deps: string[]}|null
     */
    public static function item(string $hexId): ?array
    {
        return static::data()['items'][strtoupper($hexId)] ?? null;
    }

    /**
     * @return array{table: string, key: string}|null
     */
    public static function challenge(string $blueprintPath): ?array
    {
        return static::data()['challenges'][$blueprintPath] ?? null;
    }

    public static function use(?string $file): void
    {
        static::$file = $file;
        static::$data = null;
    }

    private static function data(): array
    {
        if (static::$data === null) {
            $file = static::$file ?? resource_path('game/event-assets.json');
            $decoded = is_file($file) ? json_decode(file_get_contents($file), true) : null;
            static::$data = is_array($decoded) ? $decoded : [];
            static::$data += ['items' => [], 'challenges' => []];
        }

        return static::$data;
    }
}
