<?php

use App\Enums\Launcher\FileAction;
use App\Enums\Launcher\Patchline;
use App\Http\Middleware\AdminPermissionCheck;
use App\Models\GameFile;
use App\Models\GameFileUpload;
use App\Models\User\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Runs on its own in-memory SQLite database with just the tables these tests touch: the app's
 * migrations are MySQL-only, and the default test connection points at a real server.
 */
function useFileManagerTestDatabase(): void
{
    config([
        'database.connections.file_manager_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
        'database.default' => 'file_manager_test',
    ]);
    DB::purge('file_manager_test');

    Schema::create('users', function (Blueprint $table) {
        $table->uuid('id')->primary();
    });

    // Same shape as game_files after all of its migrations
    Schema::create('game_files', function (Blueprint $table) {
        $table->id();
        $table->foreignId('child_id')->nullable()->constrained('game_files')->cascadeOnDelete();
        $table->string('filename');
        $table->string('name', 128)->nullable();
        $table->string('description', 255)->nullable();
        $table->string('game_path');
        $table->string('hash', 64);
        $table->integer('patchline')->default(0);
        $table->tinyInteger('action')->default(1);
        $table->boolean('is_additional')->default(false);
        $table->timestamps();
        $table->unique(['filename', 'hash', 'patchline', 'child_id']);
    });

    (require database_path('migrations/2026_12_14_120000_create_game_file_uploads_table.php'))->up();
}

function actingAsNewUser(): User
{
    $id = (string) Str::uuid();
    DB::table('users')->insert(['id' => $id]);

    $user = (new User)->forceFill(['id' => $id]);
    $user->exists = true;
    test()->actingAs($user);

    return $user;
}

beforeEach(function () {
    useFileManagerTestDatabase();
    Storage::fake('patches');
    Storage::fake('patch-uploads');

    // The tool's permission is checked by this middleware, not by the code under test
    $this->withoutMiddleware(AdminPermissionCheck::class);
    actingAsNewUser();
});

function startUpload(string $filename, string $contents, int $lastModified = 1700000000): TestResponse
{
    return test()->postJson(route('file-manager.uploads.start'), [
        'filename' => $filename,
        'size' => strlen($contents),
        'last_modified' => $lastModified,
        'patchline' => Patchline::LIVE->value,
    ]);
}

function sendChunk(string $uploadId, int $offset, string $data, ?string $checksum = null): TestResponse
{
    $headers = ['Content-Type' => 'application/octet-stream', 'Accept' => 'application/json'];
    if ($checksum !== null) {
        $headers['X-Chunk-Sha256'] = $checksum;
    }

    return test()->call('PUT', route('file-manager.uploads.chunk', ['upload' => $uploadId, 'offset' => $offset]), [], [], [], test()->transformHeadersToServerVars($headers), $data);
}

/** Uploads a whole file in chunks of $chunkSize bytes and returns its upload id. */
function uploadWhole(string $filename, string $contents, int $chunkSize = 4): string
{
    $id = startUpload($filename, $contents)->assertOk()->json('id');

    foreach (str_split($contents, $chunkSize) as $i => $chunk) {
        sendChunk($id, $i * $chunkSize, $chunk, hash('sha256', $chunk))->assertOk();
    }

    return $id;
}

function publish(array $uploadIds, array $overrides = []): TestResponse
{
    return test()->postJson(route('file-manager.store'), array_merge([
        'patchline' => Patchline::LIVE->value,
        'is_additional' => 0,
        'uploads' => $uploadIds,
        'game_path' => array_map(fn () => './TheExit/Content/Paks/x.pak', $uploadIds),
        'file_action' => array_map(fn () => 1, $uploadIds),
    ], $overrides));
}

test('a file uploaded in chunks is published with its uppercase hash and served from the patches disk', function () {
    $id = uploadWhole('pakchunk99-WindowsNoEditor.pak', 'hello pak contents');

    publish([$id])->assertOk()->assertJsonStructure(['redirect']);

    $file = GameFile::sole();
    expect($file->hash)->toBe(strtoupper(hash('sha256', 'hello pak contents')))
        ->and($file->action)->toBe(FileAction::ADD)
        ->and(Storage::disk('patches')->get('live/pakchunk99-WindowsNoEditor.pak'))->toBe('hello pak contents')
        ->and(GameFileUpload::count())->toBe(0)
        ->and(Storage::disk('patch-uploads')->allFiles())->toBe([]);
});

test('uploading a new version keeps the old hash in the history chain', function () {
    publish([uploadWhole('a.pak', 'version one')])->assertOk();
    $old = GameFile::sole();

    publish([uploadWhole('a.pak', 'version two')])->assertOk();

    $new = GameFile::whereKeyNot($old->id)->sole();
    expect($new->child_id)->toBe($old->id)
        ->and($new->hash)->toBe(strtoupper(hash('sha256', 'version two')))
        ->and($old->fresh()->action)->toBe(FileAction::DELETE)
        ->and(Storage::disk('patches')->get('live/a.pak'))->toBe('version two');

    // The launcher sees the new hash, plus the old one so it can recognise and replace an outdated copy
    $this->getJson('/api/v1/patch/files')->assertOk()->assertJsonFragment([
        'filename' => 'a.pak',
        'hash' => $new->hash,
        'history' => [['hash' => $old->hash]],
    ]);
});

test('the same file again is reported as a duplicate and creates no new row', function () {
    publish([uploadWhole('a.pak', 'same')])->assertOk();
    publish([uploadWhole('a.pak', 'same', chunkSize: 2)])->assertOk();

    expect(GameFile::count())->toBe(1)
        ->and(session('alert-warning'))->toContain('same hash')
        ->and(session('alert-error'))->toBe('No files were uploaded')
        ->and(Storage::disk('patch-uploads')->allFiles())->toBe([]);
});

test('a new upload starts at offset 0', function () {
    // The browser sends this value back as the first chunk's offset
    expect(startUpload('new.pak', 'abcd')->assertOk()->json('received'))->toBe(0);
});

test('an interrupted upload resumes from where it stopped', function () {
    $id = startUpload('big.pak', 'abcdefghij')->json('id');
    sendChunk($id, 0, 'abcd')->assertOk()->assertJson(['received' => 4]);

    // Same file selected again later
    startUpload('big.pak', 'abcdefghij')->assertOk()->assertJson(['id' => $id, 'received' => 4]);

    sendChunk($id, 4, 'efghij')->assertOk()->assertJson(['received' => 10]);
    publish([$id])->assertOk();

    expect(GameFile::sole()->hash)->toBe(strtoupper(hash('sha256', 'abcdefghij')));
});

test('a chunk at the wrong offset is refused with the current position', function () {
    $id = startUpload('a.pak', 'abcdefgh')->json('id');
    sendChunk($id, 0, 'abcd')->assertOk();

    sendChunk($id, 0, 'abcd')->assertStatus(409)->assertJson(['received' => 4]);
    sendChunk($id, 6, 'gh')->assertStatus(409)->assertJson(['received' => 4]);
});

test('a damaged chunk is rejected and not stored', function () {
    $id = startUpload('a.pak', 'abcdefgh')->json('id');

    sendChunk($id, 0, 'abcd', hash('sha256', 'abce'))->assertStatus(422)->assertJson(['received' => 0, 'damaged' => true]);
    expect(GameFileUpload::find($id)->received)->toBe(0);
});

test('bytes written by a request that never saved its progress are discarded', function () {
    $id = startUpload('a.pak', 'abcdefgh')->json('id');
    sendChunk($id, 0, 'abcd')->assertOk();

    // A request that died after writing but before recording its progress
    Storage::disk('patch-uploads')->append($id.'.part', 'XX', '');

    sendChunk($id, 4, 'efgh')->assertOk();
    publish([$id])->assertOk();

    expect(Storage::disk('patches')->get('live/a.pak'))->toBe('abcdefgh')
        ->and(GameFile::sole()->hash)->toBe(strtoupper(hash('sha256', 'abcdefgh')));
});

test('an incomplete upload cannot be published', function () {
    $id = startUpload('a.pak', 'abcdefgh')->json('id');
    sendChunk($id, 0, 'abcd')->assertOk();

    publish([$id])->assertStatus(422)->assertJsonValidationErrors('uploads.0');
    expect(GameFile::count())->toBe(0);
});

test('an upload whose partial file was lost cannot be published and starts over when selected again', function () {
    $id = uploadWhole('a.pak', 'abcdefgh');
    Storage::disk('patch-uploads')->delete($id.'.part');

    publish([$id])->assertStatus(422)->assertJsonValidationErrors('uploads.0');
    expect(GameFile::count())->toBe(0);

    startUpload('a.pak', 'abcdefgh')->assertOk()->assertJson(['id' => $id, 'received' => 0]);
});

test('a chunk going past the declared size is rejected', function () {
    $id = startUpload('a.pak', 'abcd')->json('id');

    sendChunk($id, 0, 'abcdef')->assertStatus(422);
});

test('file names with path parts are refused', function (string $filename) {
    startUpload($filename, 'abcd')->assertStatus(422)->assertJsonValidationErrors('filename');
})->with(['../evil.pak', 'sub/evil.pak', 'sub\\evil.pak', '..']);

test('another user cannot continue or publish someone else\'s upload', function () {
    $id = uploadWhole('a.pak', 'abcd');

    actingAsNewUser();

    sendChunk($id, 4, 'more')->assertNotFound();
    publish([$id])->assertStatus(422);
});

test('the publish request validates game_path for every file', function () {
    $id = uploadWhole('a.pak', 'abcd');

    publish([$id], ['game_path' => ['']])->assertStatus(422)->assertJsonValidationErrors('game_path.0');
});

test('abandoned uploads are pruned with their partial files', function () {
    $id = startUpload('a.pak', 'abcdefgh')->json('id');
    sendChunk($id, 0, 'abcd')->assertOk();

    GameFileUpload::whereKey($id)->update(['updated_at' => now()->subDays(GameFileUpload::KEEP_DAYS + 1)]);
    $this->artisan('model:prune', ['--model' => [GameFileUpload::class]])->assertSuccessful();

    expect(GameFileUpload::count())->toBe(0)
        ->and(Storage::disk('patch-uploads')->exists($id.'.part'))->toBeFalse();
});

test('the pak manager page lists files with their history', function () {
    publish([uploadWhole('pakchunk1.pak', 'version one')])->assertOk();
    publish([uploadWhole('pakchunk1.pak', 'version two')])->assertOk();
    publish([uploadWhole('old.sig', 'gone')], ['file_action' => [0]])->assertOk();

    $response = $this->get(route('file-manager.index'))->assertOk();

    $response->assertSee('pakchunk1.pak')
        ->assertSee('1 earlier version')
        ->assertSee(strtoupper(hash('sha256', 'version one')))
        ->assertSee('Mark for install: launchers download it again')
        ->assertSee(route('file-manager.uploads.chunk', ['upload' => '__UPLOAD__']), false);
});

test('an upload whose hash state can no longer be read starts over', function () {
    $id = startUpload('a.pak', 'abcdefgh')->json('id');
    sendChunk($id, 0, 'abcd')->assertOk();
    GameFileUpload::whereKey($id)->update(['hash_state' => base64_encode('not a hash context')]);

    expect(startUpload('a.pak', 'abcdefgh')->assertOk()->json('received'))->toBe(0);

    uploadWhole('a.pak', 'abcdefgh');
    publish([$id])->assertOk();
    expect(GameFile::sole()->hash)->toBe(strtoupper(hash('sha256', 'abcdefgh')));
});

test('the delete confirmation uses real line breaks', function () {
    publish([uploadWhole('a.pak', 'abcd')])->assertOk();

    $this->get(route('file-manager.index'))->assertOk()->assertDontSee('?\\\\n', false);
});
