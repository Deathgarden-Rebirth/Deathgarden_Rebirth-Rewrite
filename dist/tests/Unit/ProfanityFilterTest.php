<?php

use App\Services\Moderation\ProfanityCategory;
use App\Services\Moderation\ProfanityMatcher;
use App\Services\Moderation\ProfanityTermFiles;

function profanityMatcher(): ProfanityMatcher
{
    static $matcher = null;

    return $matcher ??= ProfanityMatcher::fromEntries(ProfanityTermFiles::load(__DIR__.'/../../database/data/profanity'));
}

test('slurs and insults are blocked', function (string $message) {
    expect(profanityMatcher()->check($message)->blocked())->toBeTrue();
})->with([
    'slur' => 'you nigger',
    'plural slur' => 'faggots',
    'insult' => 'shut up cunt',
    'kys' => 'just kys',
    'kill yourself' => 'go kill yourself',
    'go die' => 'go die',
    'uninstall and die' => 'uninstall and die noob',
    'retard' => 'you are retarded',
    'german' => 'du hurensohn',
    'german umlaut' => 'Hurensöhne',
    'french' => 'fils de pute',
    'french accent' => 'sale pédé',
    'spanish' => 'maricón',
    'russian' => 'пидор',
    'russian self harm' => 'сдохни',
    'polish' => 'pedał',
    'portuguese' => 'viado',
    'dutch' => 'kankerhoer',
    'turkish' => 'orospu çocuğu',
]);

test('obfuscated variants are blocked', function (string $message) {
    expect(profanityMatcher()->check($message)->blocked())->toBeTrue();
})->with([
    'leetspeak' => 'N1GG3R',
    'leet symbols' => 'n!gger',
    'leet phrase' => 'k1ll y0urs3lf',
    'spaced letters' => 'n i g g e r',
    'dotted letters' => 'f.a.g',
    'spaced kys' => 'k y s',
    'repeated letters' => 'niiiiigger',
    'tripled consonant' => 'fagggot',
    'doubled everything' => 'ffaaggoott',
    'cyrillic look-alike' => 'nіgger',
    'latin look-alike in cyrillic' => 'пидoр',
    'zero width space' => "nig\u{200B}ger",
    'fullwidth' => 'ｎｉｇｇｅｒ',
    'prefix' => 'sandnigger',
    'suffix digits' => 'nigger123',
    'zero for o' => 'c00n',
    'shouting' => 'KYS!!!',
]);

test('ordinary swearing and harmless words are delivered', function (string $message) {
    expect(profanityMatcher()->check($message)->blocked())->toBeFalse();
})->with([
    'shit', 'fuck this map', 'damn', 'merde', 'scheiße', 'puta madre', 'kurwa', 'cyka blyat',
    'assassin', 'classic', 'Scunthorpe', 'therapist', 'cocktail', 'skyscraper',
    'niger', 'Niger is a country', 'Nigeria', 'nigerian food', 'snigger', 'niggardly', 'Nigel',
    'raccoon', 'pro and con', 'spice', 'Japan', 'Pakistan', 'pedal', 'kyss',
    'je suis en retard', 'désolé du retard', 'plus tard', 'nicht', 'negro', 'gg wp',
    'gg 2 ez', '1v1 me', 'I died to the hunter lol', 'kill the hunter', 'ich gehe sterben',
]);

test('directed english insults, harassment and threats are blocked', function (string $message) {
    expect(profanityMatcher()->check($message)->blocked())->toBeTrue();
})->with([
    'fuck you' => 'fuck you',
    'fuck u' => 'FUCK U hunter',
    'f u' => 'f u',
    'fuck off' => 'just fuck off',
    'stfu' => 'stfu',
    'bitch' => 'shut up bitch',
    'bitches' => 'bitches',
    'idiot' => 'you idiot',
    'moron' => 'what a moron',
    'loser' => 'loser',
    'dumbass' => 'dumbass',
    'ez noob' => 'ez noob',
    'trash player' => 'trash player',
    'you are trash' => "you're trash",
    'your mom' => 'ur mom gay',
    'cuck' => 'cuck',
    'autist' => 'youre autistic',
    'slut phrase' => 'you slut',
    'rape' => 'we got raped',
    'sexual' => 'suck my dick',
    'nudes' => 'send nudes',
    'threat' => 'i know where you live',
    'dox' => 'gonna doxx you',
    'kill irl' => 'i will kill you irl',
    'slur misspelling' => 'niqqa',
    'slur misspelling 2' => 'fagget',
]);

test('ordinary english swearing and harmless words still pass', function (string $message) {
    expect(profanityMatcher()->check($message)->blocked())->toBeFalse();
})->with([
    'fuck', 'fucking hunter', 'fuck this map', 'wtf', 'oh shit', 'damn it', 'i fucked up',
    'slut', 'sluta', 'det är slut', 'prick', 'noob', 'this perk is trash', 'worthless perk', 'pathetic aim lol',
    'if you go left', 'grapes', 'rapeseed', 'the rapero', 'autism awareness', 'thank you',
]);

test('chinese entries match inside text', function () {
    $result = profanityMatcher()->check('你个傻逼');

    expect($result->blocked())->toBeTrue()
        ->and($result->matches[0]->language)->toBe('zh-Hans')
        ->and($result->matches[0]->text)->toBe('傻逼')
        ->and(profanityMatcher()->check('傻 逼')->blocked())->toBeTrue()
        ->and(profanityMatcher()->check('我过去死了')->blocked())->toBeFalse();
});

test('matches point at the original text', function () {
    $result = profanityMatcher()->check('ok K Y S now');

    expect($result->matches)->toHaveCount(1)
        ->and($result->matches[0]->term)->toBe('kys')
        ->and($result->matches[0]->category)->toBe(ProfanityCategory::Insult)
        ->and($result->matches[0]->start)->toBe(3)
        ->and($result->matches[0]->text)->toBe('K Y S');
});

test('allowlist entries and profanity entries do not block', function () {
    $matcher = ProfanityMatcher::fromEntries([
        ['term' => 'damn', 'category' => 'profanity', 'language' => 'en'],
        ['term' => 'cheat*', 'category' => 'insult', 'language' => 'en'],
        ['term' => 'cheatsheet', 'category' => 'allow', 'language' => 'en'],
    ]);

    expect($matcher->check('damn')->blocked())->toBeFalse()
        ->and($matcher->check('damn')->matches)->toHaveCount(1)
        ->and($matcher->check('cheater')->blocked())->toBeTrue()
        ->and($matcher->check('my cheatsheet')->blocked())->toBeFalse();
});

test('player names get the blocked part masked', function (string $name, string $expected) {
    expect(profanityMatcher()->sanitizeName($name))->toBe($expected);
})->with([
    ['xX_nigger_Xx', 'xX_******_Xx'],
    ['Karim', 'Karim'],
    ['Scunthorpe', 'Scunthorpe'],
    ['n1gg3r', ProfanityMatcher::FALLBACK_NAME],
    ['kys kys', ProfanityMatcher::FALLBACK_NAME],
]);

test('invalid entries are rejected', function (string $term) {
    expect(ProfanityMatcher::validateTerm($term))->not->toBeNull();
})->with(['', '*', 'f*ck', '1488']);

test('the bundled lists only contain valid entries', function () {
    $invalid = collect(ProfanityTermFiles::load(__DIR__.'/../../database/data/profanity'))
        ->filter(fn (array $entry) => ProfanityMatcher::validateTerm($entry['term']) !== null)
        ->pluck('term');

    expect($invalid->all())->toBe([]);
});
