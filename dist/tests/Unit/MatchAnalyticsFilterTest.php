<?php

use App\Classes\Analytics\MatchAnalyticsFilter;
use App\Enums\Game\Faction;
use Illuminate\Support\Carbon;

$now = fn () => Carbon::create(2026, 12, 12, 15, 30);

test('the period presets set the range', function (string $period, ?string $from, ?string $until) use ($now) {
    $filter = MatchAnalyticsFilter::fromInput(['period' => $period], $now());

    expect($filter->from?->toDateTimeString())->toBe($from)
        ->and($filter->until?->toDateTimeString())->toBe($until);
})->with([
    ['today', '2026-12-12 00:00:00', null],
    ['yesterday', '2026-12-11 00:00:00', '2026-12-12 00:00:00'],
    ['7', '2026-12-05 15:30:00', null],
    ['all', null, null],
]);

test('a custom range includes the whole last day', function () use ($now) {
    $filter = MatchAnalyticsFilter::fromInput(['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-03'], $now());

    expect($filter->from->toDateTimeString())->toBe('2026-12-01 00:00:00')
        ->and($filter->until->toDateTimeString())->toBe('2026-12-04 00:00:00');
});

test('unknown values fall back to no filter', function () use ($now) {
    $filter = MatchAnalyticsFilter::fromInput(['period' => 'x', 'character' => 'Nobody', 'map' => 'a b', 'mode' => ''], $now());

    expect($filter->period)->toBe(MatchAnalyticsFilter::DEFAULT_PERIOD)
        ->and($filter->character)->toBeNull()
        ->and($filter->map)->toBeNull()
        ->and($filter->mode)->toBeNull()
        ->and($filter->hasMatchFilter())->toBeFalse();
});

test('a character knows its faction', function () use ($now) {
    expect(MatchAnalyticsFilter::fromInput(['character' => 'Inquisitor'], $now())->characterFaction())->toBe(Faction::Hunter)
        ->and(MatchAnalyticsFilter::fromInput(['character' => 'Runner'], $now())->characterFaction())->toBe(Faction::Runner);
});
