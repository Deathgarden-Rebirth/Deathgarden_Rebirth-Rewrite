<?php

use App\Http\Middleware\AdminPermissionCheck;
use App\Models\Admin\ProfanityTerm;
use App\Models\User\User;
use App\Services\Moderation\ProfanityFilter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Builds profanity_terms with the real migrations (they import the bundled lists) in SQLite.
 */
beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
    DB::purge('sqlite');

    Schema::create('users', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->unsignedBigInteger('steam_id')->default(0);
        $table->string('last_known_username')->nullable();
        $table->string('avatar_small')->nullable();
        $table->string('avatar_full')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });

    foreach ([
        '2026_12_13_120000_create_profanity_terms_table.php',
        '2026_12_13_180000_update_english_profanity_terms.php',
        '2026_12_14_120000_add_allow_collision_to_profanity_terms.php',
    ] as $migration) {
        (require database_path('migrations/'.$migration))->up();
    }

    ProfanityFilter::flushCache();
    $this->withoutVite();
    $this->withoutMiddleware([AdminPermissionCheck::class]);
    $this->admin = User::forceCreate(['id' => (string) Str::uuid(), 'steam_id' => 1, 'last_known_username' => 'Admin']);
});

test('the migrations import the lists with the collision markers and without the replaced entries', function () {
    expect(ProfanityTerm::findEntry('idiot*', 'en')->allow_collision)->toBeTrue()
        ->and(ProfanityTerm::findEntry('retard*', 'en'))->toBeNull()
        ->and(ProfanityTerm::findEntry('retarded', 'en'))->not->toBeNull()
        ->and(ProfanityTerm::findEntry('va mourir', 'fr'))->toBeNull();
});

test('a colliding entry is not saved without confirmation', function () {
    $this->actingAs($this->admin)
        ->from('/admin/profanity-terms')
        ->post('/admin/profanity-terms', ['term' => 'die', 'category' => 'insult', 'language' => 'en'])
        ->assertRedirect('/admin/profanity-terms')
        ->assertSessionHas('profanity-collision', fn (array $warning) => $warning['term'] === 'die'
            && in_array('de', array_column($warning['collision']['words'], 'language'), true)
            && in_array('go die', $warning['suggestions'], true));

    expect(ProfanityTerm::findEntry('die', 'en'))->toBeNull()
        ->and(app(ProfanityFilter::class)->check('die Blume')->blocked())->toBeFalse();

    $this->actingAs($this->admin)->get('/admin/profanity-terms')
        ->assertOk()
        ->assertSee('would also block normal chat')
        ->assertSee('die Blume ist schön')
        ->assertSee('i hope you die')
        ->assertSee('Save anyway');
});

test('a colliding entry is saved with save anyway', function () {
    $this->actingAs($this->admin)
        ->post('/admin/profanity-terms', ['term' => 'die', 'category' => 'insult', 'language' => 'en', 'allow_collision' => '1'])
        ->assertSessionMissing('profanity-collision');

    expect(ProfanityTerm::findEntry('die', 'en')->allow_collision)->toBeTrue()
        ->and(app(ProfanityFilter::class)->check('die Blume')->blocked())->toBeTrue();
});

test('a phrase is saved directly', function () {
    $this->actingAs($this->admin)
        ->post('/admin/profanity-terms', ['term' => 'die in a hole', 'category' => 'insult', 'language' => 'en'])
        ->assertSessionMissing('profanity-collision');

    expect(ProfanityTerm::findEntry('die in a hole', 'en'))->not->toBeNull();
});

test('editing an entry into a colliding word needs confirmation too', function () {
    $term = ProfanityTerm::findEntry('retarded', 'en');

    $this->actingAs($this->admin)
        ->post('/admin/profanity-terms/'.$term->id, ['term' => 'retard', 'category' => 'slur', 'language' => 'en', 'allow_collision' => '0'])
        ->assertSessionHas('profanity-collision');

    expect($term->fresh()->term)->toBe('retarded');
});

test('colliding entries are flagged in the list and in the test box', function () {
    ProfanityTerm::create(['term' => 'die', 'category' => 'insult', 'language' => 'en', 'source' => ProfanityTerm::SOURCE_ADMIN]);

    $html = $this->actingAs($this->admin)->get('/admin/profanity-terms?colliding=1&test='.urlencode('die Blume'))->assertOk()->getContent();

    expect($html)->toContain('collides: de')
        ->toContain('known collision')
        ->toContain('is a common word in German')
        ->not->toContain('>retarded<');
});
