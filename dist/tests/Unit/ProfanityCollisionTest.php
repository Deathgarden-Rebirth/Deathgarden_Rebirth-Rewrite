<?php

use App\Services\Moderation\CommonWordCorpus;
use App\Services\Moderation\ProfanityCategory;
use App\Services\Moderation\ProfanityCollisionChecker;
use App\Services\Moderation\ProfanityMatcher;
use App\Services\Moderation\ProfanityTermFiles;

function profanityData(string $folder): string
{
    return __DIR__.'/../../database/data/'.$folder;
}

function collisionChecker(): ProfanityCollisionChecker
{
    static $checker = null;

    if ($checker === null) {
        $allowed = array_filter(ProfanityTermFiles::load(profanityData('profanity')), fn (array $entry) => $entry['category'] === 'allow');
        $checker = new ProfanityCollisionChecker(
            CommonWordCorpus::fromDirectories(profanityData('common-words'), profanityData('sample-sentences')),
            ProfanityMatcher::fromEntries($allowed)->toCompiled()['allowed'],
        );
    }

    return $checker;
}

test('every supported language and swedish have common words and sample sentences', function (string $language) {
    expect(profanityData("common-words/{$language}.txt"))->toBeFile()
        ->and(profanityData("sample-sentences/{$language}.txt"))->toBeFile()
        ->and(count(file(profanityData("common-words/{$language}.txt"))))->toBeGreaterThan(300);
})->with(['en', 'de', 'fr', 'es', 'it', 'pt-BR', 'nl', 'pl', 'ru', 'ja', 'ko', 'zh-Hans', 'ar', 'sv']);

test('a single english word that is a german word collides', function () {
    $collision = collisionChecker()->check('die', ProfanityCategory::Insult, 'en');

    expect($collision->isEmpty())->toBeFalse()
        ->and($collision->wordsByLanguage())->toHaveKey('de')
        ->and($collision->languagesOfWord('die'))->toContain('de')
        ->and(array_column($collision->sentences, 'text'))->toContain('die Blume ist schön');
});

test('a phrase does not collide', function () {
    expect(collisionChecker()->check('die in a fire', ProfanityCategory::Insult, 'en')->isEmpty())->toBeTrue();
});

test('a stem collides with the words it starts', function () {
    $words = collisionChecker()->check('die*', ProfanityCategory::Insult, 'en')->wordsByLanguage();

    expect($words['de'])->toContain('dieser')->toContain('dienst');
});

test('case and accents are folded like in the filter', function () {
    expect(collisionChecker()->check('DÏE', ProfanityCategory::Insult, 'en')->wordsByLanguage())->toHaveKey('de');
});

test('chinese entries collide when they occur inside common words or sentences', function () {
    $collision = collisionChecker()->check('死', ProfanityCategory::Insult, 'zh-Hans');

    expect($collision->wordsByLanguage())->toHaveKey('zh-Hans')
        ->and(array_column($collision->sentences, 'text'))->toContain('我过去死了')
        ->and(collisionChecker()->check('去死', ProfanityCategory::Insult, 'zh-Hans')->sentences)->not->toBe([])
        ->and(collisionChecker()->check('你去死', ProfanityCategory::Insult, 'zh-Hans')->isEmpty())->toBeTrue();
});

test('entries that never block are not checked', function (ProfanityCategory $category) {
    expect(collisionChecker()->check('die', $category, 'en')->isEmpty())->toBeTrue();
})->with([ProfanityCategory::Allow, ProfanityCategory::Profanity]);

test('the shipped block lists only collide where marked with allow-collision', function () {
    $colliding = [];

    foreach (ProfanityTermFiles::load(profanityData('profanity')) as $entry) {
        $collision = collisionChecker()->check($entry['term'], ProfanityCategory::from($entry['category']), $entry['language']);
        if (! $entry['allow_collision'] && ! $collision->isEmpty()) {
            $colliding[] = $entry['language'].' '.$entry['term'];
        }
    }

    expect($colliding)->toBe([]);
});

test('the allow-collision marker is read from the list files', function () {
    $idiot = collect(ProfanityTermFiles::load(profanityData('profanity')))->firstWhere('term', 'idiot*');

    expect($idiot['allow_collision'])->toBeTrue()
        ->and(collisionChecker()->check('idiot*', ProfanityCategory::Insult, 'en')->isEmpty())->toBeFalse();
});
