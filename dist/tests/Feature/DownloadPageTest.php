<?php

use App\Classes\Launcher\GameFileArchive;
use App\Enums\Launcher\FileAction;
use App\Enums\Launcher\Patchline;
use App\Models\GameFile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Runs on its own in-memory SQLite database with just the game_files table: the app's migrations
 * are MySQL-only, and the default test connection points at a real server.
 */
beforeEach(function () {
    config([
        'database.connections.download_page_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'database.default' => 'download_page_test',
    ]);
    DB::purge('download_page_test');

    Schema::create('game_files', function (Blueprint $table) {
        $table->id();
        $table->foreignId('child_id')->nullable();
        $table->string('filename');
        $table->string('name', 128)->nullable();
        $table->string('description', 255)->nullable();
        $table->string('game_path');
        $table->string('hash', 64);
        $table->integer('patchline')->default(0);
        $table->tinyInteger('action')->default(1);
        $table->boolean('is_additional')->default(false);
        $table->timestamps();
    });

    Storage::fake('patches');
    Storage::fake('local');
    $this->withoutVite();
});

/**
 * Records a live game file and, unless told otherwise, stores its contents on the patches disk.
 *
 * @param  array<string, mixed>  $attributes
 */
function createLiveGameFile(array $attributes, bool $storeOnDisk = true): void
{
    $gameFile = (new GameFile)->forceFill([
        'game_path' => '/TheExit/Content/Paks/',
        'hash' => hash('sha256', $attributes['filename']),
        'patchline' => Patchline::LIVE,
        'action' => FileAction::ADD,
        ...$attributes,
    ]);
    $gameFile->saveQuietly();

    if ($storeOnDisk) {
        Storage::disk('patches')->put($gameFile->getDiskPath(), 'contents');
    }
}

it('lists required files and optional mods in separate tables', function () {
    createLiveGameFile(['filename' => 'TheExit-Required.pak']);
    createLiveGameFile([
        'filename' => 'TheExit-Mod.pak',
        'name' => 'Better Crosshair',
        'description' => 'A cleaner crosshair',
        'is_additional' => true,
    ]);

    $this->get(route('download'))
        ->assertOk()
        ->assertSeeInOrder(['Required Files', 'TheExit-Required.pak', 'Mods', '(Optional)', 'Better Crosshair', 'A cleaner crosshair']);
});

it('shows a mod and its signature file as one mod', function () {
    createLiveGameFile(['filename' => 'TheExit-Required.pak']);
    createLiveGameFile([
        'filename' => 'Crosshair.pak',
        'game_path' => './TheExit/Content/Paks/Crosshair.pak',
        'name' => 'Better Crosshair',
        'description' => 'A cleaner crosshair',
        'is_additional' => true,
    ]);
    createLiveGameFile([
        'filename' => 'Crosshair.sig',
        'game_path' => './TheExit/Content/Paks/Crosshair.sig',
        'name' => 'Better Crosshair Sig',
        'description' => 'Sig File to use the Better Crosshair',
        'is_additional' => true,
    ]);

    $this->get(route('download'))
        ->assertOk()
        ->assertSeeInOrder(['Better Crosshair', 'A cleaner crosshair', '.pak', '.sig'])
        ->assertDontSee('Better Crosshair Sig');
});

it('hides the mods table when there are no mods', function () {
    createLiveGameFile(['filename' => 'TheExit-Required.pak']);

    $this->get(route('download'))
        ->assertOk()
        ->assertSee('TheExit-Required.pak')
        ->assertDontSee('(Optional)');
});

it('leaves out replaced versions of a file', function () {
    createLiveGameFile(['filename' => 'TheExit-Old.pak', 'action' => FileAction::DELETE]);
    createLiveGameFile(['filename' => 'TheExit-Required.pak']);

    $this->get(route('download'))
        ->assertOk()
        ->assertDontSee('TheExit-Old.pak');
});

it('does not offer files that are missing from the disk', function () {
    createLiveGameFile(['filename' => 'TheExit-Required.pak']);
    createLiveGameFile(['filename' => 'TheExit-Missing.pak'], storeOnDisk: false);
    createLiveGameFile(['filename' => 'MissingMod.pak', 'name' => 'Missing Mod', 'is_additional' => true], storeOnDisk: false);

    $this->get(route('download'))
        ->assertOk()
        ->assertSee('TheExit-Required.pak')
        ->assertDontSee('TheExit-Missing.pak')
        ->assertDontSee('Missing Mod');
});

it('zips the required files laid out like the game folder', function () {
    createLiveGameFile(['filename' => 'Rebirth.pak', 'game_path' => './TheExit/Content/Paks/Rebirth.pak']);
    createLiveGameFile(['filename' => 'steam_api64.dll', 'game_path' => './Engine/Binaries/ThirdParty/steam_api64.dll']);
    createLiveGameFile(['filename' => 'Mod.pak', 'game_path' => './TheExit/Content/Paks/Mod.pak', 'is_additional' => true]);
    createLiveGameFile(['filename' => 'Missing.pak', 'game_path' => './TheExit/Content/Paks/Missing.pak'], storeOnDisk: false);

    $response = $this->get(route('download.required-files'))->assertOk();

    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());
    $entries = collect(range(0, $zip->numFiles - 1))->map(fn (int $index) => $zip->getNameIndex($index))->sort()->values()->all();

    expect($entries)->toBe(['Engine/Binaries/ThirdParty/steam_api64.dll', 'TheExit/Content/Paks/Rebirth.pak'])
        ->and($zip->getFromName('TheExit/Content/Paks/Rebirth.pak'))->toBe('contents');
});

it('builds a new zip once a required file changes and removes the old one', function () {
    createLiveGameFile(['filename' => 'Rebirth.pak', 'game_path' => './TheExit/Content/Paks/Rebirth.pak']);
    $this->get(route('download.required-files'))->assertOk();
    $firstArchives = Storage::disk('local')->files(GameFileArchive::DIRECTORY);

    GameFile::query()->update(['hash' => hash('sha256', 'version two')]);
    $this->get(route('download.required-files'))->assertOk();
    $secondArchives = Storage::disk('local')->files(GameFileArchive::DIRECTORY);

    expect($firstArchives)->toHaveCount(1)
        ->and($secondArchives)->toHaveCount(1)
        ->and($secondArchives)->not->toBe($firstArchives);
});

it('keeps zip entries inside the extraction folder', function () {
    $file = (new GameFile)->forceFill(['filename' => 'evil.dll', 'game_path' => '../../Windows/System32/evil.dll']);

    expect(GameFileArchive::entryName($file))->toBe('evil.dll');
});

it('has no zip to offer when there are no required files', function () {
    $this->get(route('download.required-files'))->assertNotFound();
});
