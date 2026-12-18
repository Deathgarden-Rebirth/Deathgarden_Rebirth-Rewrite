<?php

use App\Classes\Analytics\MatchAnalyticsParser;

/** A real match from a session log: the EndOfMatchMetric payload and a few gameDataAnalytics/batch events. */
function analyticsFixture(): array
{
    return json_decode(file_get_contents(__DIR__.'/../Fixtures/Analytics/match.json'), true);
}

test('end of match metric is parsed into the match and its players', function () {
    $parsed = MatchAnalyticsParser::parseEndOfMatch(analyticsFixture()['endOfMatch']['data']);

    expect($parsed['match'])->toMatchArray([
        'id' => 'a365b181-8b4c-44b6-b85d-cc0985857541',
        'biome' => 'Biome_Definition_ARC_Expedition',
        'round_length' => 540,
        'runner_count' => 4,
        'hunter_count' => 1,
        'exit_opened' => true,
        'exit_open_reason' => 'TimeReached',
    ]);

    expect($parsed['players'])->toHaveCount(5);

    $hunter = collect($parsed['players'])->firstWhere('faction', 'Hunter');
    expect($hunter)->toMatchArray([
        'user_id' => '9dbca46f-9081-40cc-93d0-5cec098fcb1a',
        'downs' => 7,
        'chases' => 14,
        'shots_fired' => 463,
        'ping_average' => null,
    ]);

    $runner = collect($parsed['players'])->firstWhere('user_id', 'a3646c5c-ed2f-4fd3-8f1d-15436311cde4');
    expect($runner)->toMatchArray(['faction' => 'Runner', 'state' => 'Escaped', 'blood_banked' => 32]);
});

test('weapon entries split over instance suffixes are summed', function () {
    $parsed = MatchAnalyticsParser::parseEndOfMatch(analyticsFixture()['endOfMatch']['data']);
    $hunter = collect($parsed['players'])->firstWhere('faction', 'Hunter');
    $rifle = collect($hunter['weapons'])->firstWhere('weapon', 'BP_AssaultRifle_C');

    expect($rifle)->toMatchArray(['shots' => 263, 'characterHits' => 56, 'headshots' => 4])
        ->and(collect($hunter['weapons'])->pluck('weapon')->every(fn ($w) => ! preg_match('/_C_\d+$/', $w)))->toBeTrue();
});

test('gm events become rows and old format events are skipped', function () {
    $rows = array_map(MatchAnalyticsParser::parseEvent(...), analyticsFixture()['batch']);

    expect(array_filter($rows))->toHaveCount(count($rows) - 1)
        ->and(end($rows))->toBeNull();

    $world = $rows[0];
    expect($world)->toMatchArray([
        'event_id' => '8ddf6dde-4dca-6550-a582-98bfca24ed2b',
        'analytics_match_id' => 'a365b181-8b4c-44b6-b85d-cc0985857541',
        'event_type' => 'gm_world_built',
        'event_time' => '2026-12-06 15:41:01.053',
    ])->and($world['data']['biome_name'])->toBe('Biome_Definition_ARC_Expedition');
});

test('loadouts keep the chosen perks and powers', function () {
    $event = collect(analyticsFixture()['batch'])
        ->first(fn ($e) => ($e['data']['event_type'] ?? null) === MatchAnalyticsParser::LOADOUT_EVENT);

    expect(MatchAnalyticsParser::parseLoadout($event['data']))->toMatchArray([
        'faction' => 'Hunter',
        'character' => 'Inquisitor',
        'powers' => ['Anti Personnel Turret', 'Supercharge'],
        'perks' => ['Power Booster (Turrets)', 'Speed Demon'],
    ]);
});

test('broken payloads are ignored', function (mixed $payload) {
    expect(MatchAnalyticsParser::parseEvent($payload))->toBeNull();
})->with([
    'not an array' => 'text',
    'no data' => [['eventType' => 'gm_world_built']],
    'no match id' => [['data' => ['event_id' => '8ddf6dde-4dca-6550-a582-98bfca24ed2b', 'event_type' => 'gm_world_built']]],
    'bad event id' => [['data' => ['event_id' => 'x', 'event_type' => 'gm_world_built', 'session_match_id' => 'a365b181-8b4c-44b6-b85d-cc0985857541']]],
]);

test('vambrace bolts come from the NPI resource and the applied effects', function () {
    // Deadfall with caltrops, dev match 01a26858 (2026-12-12)
    $resources = [
        ['type' => 'Resource.Ammo.ClipExpended', 'amount' => 25],
        ['type' => 'Resource.NPIEarned', 'amount' => 17],
        ['type' => 'Resource.NPIExpended', 'amount' => 12],
    ];
    $effects = [
        ['effectSource' => 'BP_Arrow_StaminaBuff_C', 'count' => 2],
        ['effectSource' => 'BP_Caltrop_Stun_T1_C', 'count' => 6],
    ];

    expect(MatchAnalyticsParser::vambraceBolts($resources, $effects))->toBe(['bolts' => 12, 'effects' => 8])
        ->and(MatchAnalyticsParser::vambraceBolts(null, 'x'))->toBe(['bolts' => 0, 'effects' => 0]);
});
