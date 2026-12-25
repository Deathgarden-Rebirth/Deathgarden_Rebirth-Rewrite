@php
    use App\Http\Requests\Api\Admin\Tools\SaveMatchEventRequest as R;
    use Illuminate\Support\Carbon;

    /** @var array<string, float> $experience */
    /** @var array<string, float> $currency */
    /** @var \App\Models\Admin\MatchBonusSchedule $schedule */
    /** @var \App\Models\Admin\MatchmakingSettings $matchmaking */
    /** @var \App\Models\Admin\SeasonalEventSettings $seasonal */

    $tz = config('app.timezone');
    $now = Carbon::now($tz);
    $isBonus = fn (float $value) => abs($value - 1.0) > 0.0001;
    $running = collect([...$experience, ...$currency])->contains($isBonus);
    $endsAt = $schedule->endsAt === null ? null : Carbon::createFromTimestamp($schedule->endsAt, $tz);
    $lastEnd = $schedule->expiredEndsAt === null ? null : Carbon::createFromTimestamp($schedule->expiredEndsAt, $tz);
    $seasonalEvent = $seasonal->isOver() ? null : $seasonal->selected();
    $seasonalStart = $seasonal->startsAt === null ? null : Carbon::createFromTimestamp($seasonal->startsAt, $tz);
    $seasonalEnd = $seasonal->endsAt === null ? null : Carbon::createFromTimestamp($seasonal->endsAt, $tz);
    $format = fn (float $value) => '×'.rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');

    // Duration shortcuts, worked out in the app's time zone like the form field
    $nextHour = $now->copy()->addHour()->startOfHour();
    $durations = [
        '24 hours' => $nextHour->copy()->addDay(),
        'Weekend (until Monday 10:00)' => $now->copy()->next(Carbon::MONDAY)->setTime(10, 0),
        '3 days' => $nextHour->copy()->addDays(3),
        '7 days' => $nextHour->copy()->addWeek(),
    ];

    $sameXp = count(array_unique(array_map(fn ($v) => round($v, 2), $experience))) === 1;
    $presets = [
        'Double XP' => ['xp' => 2, 'currency' => 1],
        'Double currencies' => ['xp' => 1, 'currency' => 2],
        'Double everything' => ['xp' => 2, 'currency' => 2],
        'Triple Iron' => ['xp' => 1, 'currency' => ['currencyA' => 3, 'currencyB' => 1, 'currencyC' => 1]],
        'Everything ×1' => ['xp' => 1, 'currency' => 1],
    ];
@endphp

<x-layouts.admin>
    <div class="container mx-auto px-2 pb-16">
        <x-admin.ui.page-header title="Match configuration"
                                subtitle="Events multiply the experience and currencies players earn in matches. The matchmaking screen shows them as active bonuses with a countdown."/>

        {{-- What runs now --}}
        <x-admin.ui.section class="mb-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    @if($running)
                        <div class="flex flex-wrap items-center gap-2">
                            <x-admin.ui.pill tone="green">Event live</x-admin.ui.pill>
                            <span class="text-xl font-semibold text-white">{{ $schedule->eventName ?? 'Unnamed event' }}</span>
                        </div>
                        <p class="mt-1 text-slate-400">
                            @if($endsAt)
                                Ends {{ $endsAt->format('D j M, H:i') }} {{ $tz }} ({{ $endsAt->diffForHumans() }}).
                            @else
                                No end time: it runs until you end it.
                            @endif
                        </p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if($sameXp && $isBonus(reset($experience)))
                                <x-admin.ui.pill tone="indigo" :dot="false">XP {{ $format(reset($experience)) }}</x-admin.ui.pill>
                            @else
                                @foreach($experience as $type => $value)
                                    @if($isBonus($value))
                                        <x-admin.ui.pill tone="indigo" :dot="false">{{ R::EXPERIENCE_TYPES[$type] }} XP {{ $format($value) }}</x-admin.ui.pill>
                                    @endif
                                @endforeach
                            @endif
                            @foreach($currency as $field => $value)
                                @if($isBonus($value))
                                    <x-admin.ui.pill tone="amber" :dot="false">{{ R::CURRENCIES[$field] }} {{ $format($value) }}</x-admin.ui.pill>
                                @endif
                            @endforeach
                        </div>
                    @else
                        <div class="flex flex-wrap items-center gap-2">
                            <x-admin.ui.pill>No event</x-admin.ui.pill>
                            <span class="text-xl font-semibold text-white">Everything earns ×1</span>
                        </div>
                        @if($lastEnd)
                            <p class="mt-1 text-slate-400">
                                The last event{{ $schedule->expiredEventName ? ', "'.$schedule->expiredEventName.'",' : '' }} ended {{ $lastEnd->format('D j M, H:i') }} ({{ $lastEnd->diffForHumans() }}).
                            </p>
                        @endif
                    @endif
                </div>

                @if($running)
                    <form method="post" action="{{ route('match-configuration.end.event') }}"
                          onsubmit="return confirm('End the event now? Every multiplier goes back to 1. Matches that already started keep the bonus.')">
                        @csrf
                        <x-admin.ui.button variant="danger">End event now</x-admin.ui.button>
                    </form>
                @endif
            </div>
        </x-admin.ui.section>

        {{-- Event form and preview --}}
        <form method="post" action="{{ route('match-configuration.save.event') }}"
              x-data="{
                  name: @js(old('event_name', $running ? (string) $schedule->eventName : '')),
                  perSource: @js(! $sameXp),
                  xpAll: @js(old('xp.Downing', reset($experience))),
                  xp: @js(old('xp', $experience)),
                  currency: @js(old('currency', $currency)),
                  noEnd: @js((bool) old('no_end', $running && $endsAt === null)),
                  endsAt: @js(old('ends_at', $endsAt?->format('Y-m-d\TH:i') ?? '')),
                  labels: @js(R::EXPERIENCE_TYPES),
                  currencyLabels: @js(R::CURRENCIES),
                  now: Date.now(),
                  init() {
                      this.$watch('xpAll', (value) => { if (!this.perSource) Object.keys(this.xp).forEach((type) => this.xp[type] = value) });
                      setInterval(() => this.now = Date.now(), 30000);
                  },
                  preset(name, xp, currency) {
                      this.perSource = false;
                      this.xpAll = xp;
                      Object.keys(this.xp).forEach((type) => this.xp[type] = xp);
                      Object.keys(this.currency).forEach((field) => this.currency[field] = typeof currency === 'object' ? currency[field] : currency);
                      if (this.name === '' || Object.keys(@js($presets)).includes(this.name)) this.name = name === 'Everything ×1' ? '' : name;
                  },
                  bonus(value) { return Math.abs(Number(value) - 1) > 0.0001 },
                  times(value) { return '×' + Number(Number(value).toFixed(2)) },
                  get rows() {
                      const rows = [];
                      const xp = Object.entries(this.xp).filter(([, v]) => this.bonus(v));
                      const same = new Set(Object.values(this.xp).map((v) => Number(v).toFixed(2))).size === 1;
                      if (same && xp.length) rows.push(['XP', this.times(xp[0][1])]);
                      else xp.forEach(([type, v]) => rows.push([this.labels[type] + ' XP', this.times(v)]));
                      Object.entries(this.currency).filter(([, v]) => this.bonus(v)).forEach(([field, v]) => rows.push([this.currencyLabels[field], this.times(v)]));
                      return rows;
                  },
                  get countdown() {
                      if (this.noEnd) return 'No end time';
                      if (!this.endsAt) return 'Pick an end time';
                      const seconds = Math.round((new Date(this.endsAt).getTime() - this.now) / 1000);
                      if (seconds <= 0) return 'End time is in the past';
                      const d = Math.floor(seconds / 86400), h = Math.floor(seconds % 86400 / 3600), m = Math.floor(seconds % 3600 / 60);
                      return 'Ends in ' + (d ? d + 'd ' : '') + (d || h ? h + 'h ' : '') + m + 'm';
                  },
              }"
              class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            @csrf

            <x-admin.ui.section :title="$running ? 'Change the event' : 'Start an event'"
                                description="Pick a preset or set the multipliers yourself. Saving applies them right away to matches that start from now on.">
                <div class="mt-5 flex flex-col gap-6">
                    {{-- Presets --}}
                    <div>
                        <div class="mb-2 text-sm text-slate-400">Presets</div>
                        <div class="flex flex-wrap gap-2">
                            @foreach($presets as $name => $preset)
                                <x-admin.ui.button type="button" size="sm" @click="preset({{ Js::from($name) }}, {{ Js::from($preset['xp']) }}, {{ Js::from($preset['currency']) }})">
                                    {{ $name }}
                                </x-admin.ui.button>
                            @endforeach
                        </div>
                    </div>

                    <x-admin.ui.field label="Event name" for="event_name" hint="Only for the admin area and the log, players don't see it." error="event_name">
                        <input id="event_name" name="event_name" type="text" maxlength="64" class="admin-field max-w-md" x-model="name" placeholder="e.g. Double XP weekend">
                    </x-admin.ui.field>

                    {{-- Experience --}}
                    <fieldset class="rounded-lg border border-slate-600 bg-slate-900/50 p-4">
                        <legend class="px-1 font-semibold">Experience</legend>
                        <div class="flex flex-wrap items-end gap-4">
                            <x-admin.ui.field label="Every XP source" for="xp_all" class="w-40" x-show="!perSource">
                                <input id="xp_all" type="number" min="0" max="{{ R::MAX_MULTIPLIER }}" step="0.05" class="admin-field" x-model.number="xpAll">
                            </x-admin.ui.field>
                            <label class="flex items-center gap-2 pb-2 text-sm text-slate-300">
                                <input type="checkbox" class="admin-check" x-model="perSource">
                                Set each source on its own
                            </label>
                        </div>
                        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3" x-show="perSource" x-cloak>
                            @foreach(R::EXPERIENCE_TYPES as $type => $label)
                                <x-admin.ui.field :label="$label" for="xp_{{ $type }}" error="xp.{{ $type }}">
                                    <input id="xp_{{ $type }}" type="number" min="0" max="{{ R::MAX_MULTIPLIER }}" step="0.05" class="admin-field" x-model.number="xp.{{ $type }}">
                                </x-admin.ui.field>
                            @endforeach
                        </div>
                        {{-- Always sent, whether the sources are shown one by one or not --}}
                        @foreach(R::EXPERIENCE_TYPES as $type => $label)
                            <input type="hidden" name="xp[{{ $type }}]" :value="xp.{{ $type }}">
                        @endforeach
                    </fieldset>

                    {{-- Currency --}}
                    <fieldset class="rounded-lg border border-slate-600 bg-slate-900/50 p-4">
                        <legend class="px-1 font-semibold">Currencies</legend>
                        <div class="grid grid-cols-3 gap-3">
                            @foreach(R::CURRENCIES as $field => $label)
                                <x-admin.ui.field :label="$label" for="currency_{{ $field }}" error="currency.{{ $field }}">
                                    <input id="currency_{{ $field }}" name="currency[{{ $field }}]" type="number" min="0" max="{{ R::MAX_MULTIPLIER }}" step="0.05" required class="admin-field" x-model.number="currency.{{ $field }}">
                                </x-admin.ui.field>
                            @endforeach
                        </div>
                    </fieldset>

                    {{-- End --}}
                    <fieldset class="rounded-lg border border-slate-600 bg-slate-900/50 p-4">
                        <legend class="px-1 font-semibold">Ends</legend>
                        <div class="flex flex-wrap items-end gap-4">
                            <x-admin.ui.field label="End time ({{ $tz }}, now {{ $now->format('H:i') }})" for="ends_at" error="ends_at" class="w-64">
                                <input id="ends_at" name="ends_at" type="datetime-local" class="admin-field" x-model="endsAt" :disabled="noEnd" min="{{ $now->format('Y-m-d\TH:i') }}">
                            </x-admin.ui.field>
                            <label class="flex items-center gap-2 pb-2 text-sm text-slate-300">
                                <input type="checkbox" class="admin-check" name="no_end" value="1" x-model="noEnd">
                                No end time
                            </label>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2" x-show="!noEnd">
                            @foreach($durations as $label => $time)
                                <x-admin.ui.button type="button" size="sm" variant="ghost" class="border border-slate-600"
                                                   @click="endsAt = {{ Js::from($time->format('Y-m-d\TH:i')) }}" title="{{ $time->format('D j M, H:i') }}">
                                    {{ $label }}
                                </x-admin.ui.button>
                            @endforeach
                        </div>
                        <p class="mt-3 text-xs text-slate-500">
                            At the end time every multiplier goes back to 1. Matches that started before it still get the bonus.
                        </p>
                    </fieldset>

                    @if($errors->any())
                        <p class="text-sm text-rose-400">Some values need a look: {{ $errors->first() }}</p>
                    @endif

                    <div class="flex justify-end">
                        <x-admin.ui.button variant="primary">{{ $running ? 'Save event' : 'Start event' }}</x-admin.ui.button>
                    </div>
                </div>
            </x-admin.ui.section>

            {{-- Preview --}}
            <aside class="flex flex-col gap-3 xl:sticky xl:top-4">
                <div class="text-sm text-slate-400">Preview of the matchmaking screen</div>
                <div class="rounded-lg border border-amber-500/40 bg-linear-to-b from-zinc-900 to-black p-4 font-semibold uppercase tracking-wider shadow-lg shadow-black/40">
                    <div class="flex items-center justify-between gap-2 border-b border-amber-500/30 pb-2 text-amber-300">
                        <span>Active bonuses</span>
                        <span class="text-xs normal-case tracking-normal text-amber-200/80" x-text="rows.length ? countdown : ''"></span>
                    </div>
                    <template x-if="rows.length">
                        <ul class="mt-3 flex flex-col gap-1.5 text-sm text-zinc-100">
                            <template x-for="row in rows" :key="row[0]">
                                <li class="flex justify-between gap-4">
                                    <span x-text="row[0]"></span>
                                    <span class="tabular-nums text-amber-300" x-text="row[1]"></span>
                                </li>
                            </template>
                        </ul>
                    </template>
                    <template x-if="!rows.length">
                        <p class="mt-3 text-sm normal-case tracking-normal text-zinc-400">No bonuses: players earn the normal amounts.</p>
                    </template>
                </div>
                <p class="text-xs text-slate-500">A sketch of what the game shows, not a screenshot. The game rounds and lays it out its own way.</p>
                <div class="rounded-lg border border-slate-600 bg-slate-900/50 p-3 text-sm text-slate-300" x-show="name">
                    Saved as <span class="font-semibold text-white" x-text="name"></span>
                </div>
            </aside>
        </form>

        {{-- Seasonal event --}}
        <x-admin.ui.section title="Seasonal event" class="mt-8"
                            description="Decorates the locker rooms, the stadium and the character viewer, and puts the event's map into the rotation. It has nothing to do with the bonuses above, both can run on their own.">
            <div class="mt-4 flex flex-wrap items-center gap-2">
                @if($seasonalEvent && $seasonal->isPlanned())
                    <x-admin.ui.pill tone="amber">Planned</x-admin.ui.pill>
                    <span class="font-semibold text-white">{{ $seasonalEvent->label() }}</span>
                    <span class="text-slate-400">Starts {{ $seasonalStart->format('D j M, H:i') }} {{ $tz }} ({{ $seasonalStart->diffForHumans() }}){{ $seasonalEnd ? ' and ends '.$seasonalEnd->format('D j M, H:i') : '' }}.</span>
                @elseif($seasonalEvent)
                    <x-admin.ui.pill tone="green">On</x-admin.ui.pill>
                    <span class="font-semibold text-white">{{ $seasonalEvent->label() }}</span>
                    <span class="text-slate-400">{{ $seasonalEnd ? 'Ends '.$seasonalEnd->format('D j M, H:i').' '.$tz.' ('.$seasonalEnd->diffForHumans().').' : 'No end time: it runs until you switch it off.' }}</span>
                @else
                    <x-admin.ui.pill>Off</x-admin.ui.pill>
                    <span class="text-slate-400">The game has its normal look.</span>
                @endif
                @if($seasonalEvent)
                    <form method="post" action="{{ route('match-configuration.end.seasonal-event') }}" class="sm:ml-auto"
                          onsubmit="return confirm('Switch the seasonal event off? The game goes back to its normal look.')">
                        @csrf
                        <x-admin.ui.button variant="danger">Switch off</x-admin.ui.button>
                    </form>
                @endif
            </div>

            <form method="post" action="{{ route('match-configuration.save.seasonal-event') }}" class="mt-5 flex flex-col gap-5">
                @csrf
                <div class="flex flex-wrap items-start gap-4">
                    <x-admin.ui.field label="Event" for="seasonal_event" error="seasonal_event" class="w-56">
                        <select id="seasonal_event" name="seasonal_event" class="admin-field">
                            @foreach(\App\Enums\Game\SeasonalEvent::cases() as $case)
                                <option value="{{ $case->value }}" @selected(old('seasonal_event', $seasonal->event) === $case->value)>{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </x-admin.ui.field>
                    <x-admin.ui.field label="Start ({{ $tz }}, now {{ $now->format('H:i') }})" for="seasonal_starts_at" error="seasonal_starts_at" class="w-64" hint="Empty: right away.">
                        <input id="seasonal_starts_at" name="seasonal_starts_at" type="datetime-local" class="admin-field" value="{{ old('seasonal_starts_at', $seasonalEvent ? $seasonalStart?->format('Y-m-d\TH:i') : '') }}">
                    </x-admin.ui.field>
                    <x-admin.ui.field label="End ({{ $tz }})" for="seasonal_ends_at" error="seasonal_ends_at" class="w-64" hint="Empty: until you switch it off.">
                        <input id="seasonal_ends_at" name="seasonal_ends_at" type="datetime-local" class="admin-field" value="{{ old('seasonal_ends_at', $seasonalEvent ? $seasonalEnd?->format('Y-m-d\TH:i') : '') }}">
                    </x-admin.ui.field>
                    <x-admin.ui.field label="Matches on the event map (%)" for="seasonal_map_share" error="seasonal_map_share" class="w-64" hint="0: only the decorations. 100: every match, good for testing.">
                        <input id="seasonal_map_share" name="seasonal_map_share" type="number" min="0" max="100" step="1" required class="admin-field" value="{{ old('seasonal_map_share', $seasonal->mapShare) }}">
                    </x-admin.ui.field>
                </div>
                <div class="flex justify-end">
                    <x-admin.ui.button variant="primary">{{ $seasonalEvent ? 'Save' : 'Switch on' }}</x-admin.ui.button>
                </div>
            </form>
        </x-admin.ui.section>

        {{-- Map vote --}}
        @php
            $voteMaps = $mapVote['maps'];
            $voteConfigurations = $mapVote['configurations'];
        @endphp
        <x-admin.ui.section title="Map vote" class="mt-8"
                            description="When on, the players of a found match vote on the map before the Hunter opens the lobby: three maps and a random one, more votes mean a higher chance. When off, matches start the way they did before.">
            <div class="mt-4 flex flex-wrap items-center gap-2">
                @if($matchmaking->mapVoteEnabled)
                    <x-admin.ui.pill tone="green">On</x-admin.ui.pill>
                @else
                    <x-admin.ui.pill>Off</x-admin.ui.pill>
                @endif
                <span class="text-slate-400">
                    {{ $mapVote['ready'] }} of {{ $mapVote['enabledConfigurations'] }} enabled match configurations have enough maps for a vote.
                    A configuration with fewer than {{ \App\Services\Matchmaking\MapVoteService::CARDS }} different maps starts without one.
                </span>
            </div>

            <form method="post" action="{{ route('match-configuration.save.map-vote') }}" class="mt-5 flex flex-wrap items-start gap-4">
                @csrf
                <x-admin.ui.field label="Map vote" for="mapVoteEnabled" error="mapVoteEnabled" class="w-40">
                    <label class="flex h-10 items-center gap-2 text-sm text-slate-300">
                        <input type="hidden" name="mapVoteEnabled" value="0">
                        <input id="mapVoteEnabled" name="mapVoteEnabled" type="checkbox" value="1" class="admin-check" @checked(old('mapVoteEnabled', $matchmaking->mapVoteEnabled))> Enabled
                    </label>
                </x-admin.ui.field>
                <x-admin.ui.field label="Voting time (seconds)" for="mapVoteDuration" error="mapVoteDuration" class="w-56" hint="Closes earlier when every player is ready.">
                    <input id="mapVoteDuration" name="mapVoteDuration" type="number" step="1" min="5" max="{{ \App\Http\Requests\Api\Admin\Tools\SaveMapVoteRequest::MAX_DURATION }}" required class="admin-field" value="{{ old('mapVoteDuration', $matchmaking->mapVoteDuration) }}">
                </x-admin.ui.field>
                <x-admin.ui.field label="Hunter's vote counts as" for="mapVoteHunterWeight" error="mapVoteHunterWeight" class="w-56" hint="Votes. 1: the same as a Scavenger's.">
                    <input id="mapVoteHunterWeight" name="mapVoteHunterWeight" type="number" step="0.05" min="1" max="{{ \App\Http\Requests\Api\Admin\Tools\SaveMapVoteRequest::MAX_HUNTER_WEIGHT }}" required class="admin-field" value="{{ old('mapVoteHunterWeight', $matchmaking->mapVoteHunterWeight) }}">
                </x-admin.ui.field>
                <x-admin.ui.field label="Result time (seconds)" for="mapVoteResultTime" error="mapVoteResultTime" class="w-56" hint="How long the game shows the draw before the match starts.">
                    <input id="mapVoteResultTime" name="mapVoteResultTime" type="number" step="1" min="0" max="{{ \App\Http\Requests\Api\Admin\Tools\SaveMapVoteRequest::MAX_RESULT_TIME }}" required class="admin-field" value="{{ old('mapVoteResultTime', $matchmaking->mapVoteResultTime) }}">
                </x-admin.ui.field>
                <div class="flex h-[4.25rem] items-end">
                    <x-admin.ui.button variant="primary">Save</x-admin.ui.button>
                </div>
            </form>

            @if($voteMaps->isNotEmpty())
                <form method="post" action="{{ route('match-configuration.sync.maps') }}" class="mt-8 flex flex-wrap items-center gap-3">
                    @csrf
                    <x-admin.ui.button>Add the maps of the game files</x-admin.ui.button>
                    <span class="text-sm text-slate-400">For a match configuration that was added later. Nothing that is set below changes.</span>
                </form>

                <form method="post" action="{{ route('match-configuration.save.maps') }}" class="mt-6">
                    @csrf
                    <h3 class="font-semibold text-white">Maps</h3>
                    <p class="mt-1 text-sm text-slate-400">A tag puts a label and a currency bonus on the map's vote card. Players who finish a match on that map get the bonus on top of what they earned.</p>
                    @if($errors->has('maps.*') || $errors->has('weights.*'))
                        <p class="mt-2 text-sm text-rose-400">{{ collect($errors->get('maps.*'))->merge($errors->get('weights.*'))->flatten()->first() }}</p>
                    @endif
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full min-w-[46rem] text-left text-sm">
                            <thead class="text-slate-400">
                                <tr>
                                    <th class="py-2 pr-3 font-medium">Name</th>
                                    <th class="py-2 pr-3 font-medium">Tag</th>
                                    <th class="py-2 pr-3 font-medium">Bonus</th>
                                    <th class="py-2 pr-3 font-medium">Currency</th>
                                    <th class="py-2 font-medium">Game asset</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-700">
                                @foreach($voteMaps as $map)
                                    <tr>
                                        <td class="py-2 pr-3"><input name="maps[{{ $map->id }}][name]" type="text" maxlength="80" required class="admin-field w-64" aria-label="Name of {{ $map->name }}" value="{{ old("maps.$map->id.name", $map->name) }}"></td>
                                        <td class="py-2 pr-3">
                                            <select name="maps[{{ $map->id }}][tag]" class="admin-field w-40" aria-label="Tag of {{ $map->name }}">
                                                <option value="">No tag</option>
                                                @foreach(\App\Enums\Game\Matchmaking\MapTag::cases() as $tag)
                                                    <option value="{{ $tag->value }}" @selected(old("maps.$map->id.tag", $map->tag?->value) === $tag->value)>{{ $tag->label() }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="py-2 pr-3"><input name="maps[{{ $map->id }}][bonus_amount]" type="number" step="1" min="0" max="{{ \App\Http\Requests\Api\Admin\Tools\SaveArenaMapsRequest::MAX_BONUS }}" class="admin-field w-28" aria-label="Bonus of {{ $map->name }}" value="{{ old("maps.$map->id.bonus_amount", $map->bonus_amount) }}"></td>
                                        <td class="py-2 pr-3">
                                            <select name="maps[{{ $map->id }}][bonus_currency]" class="admin-field w-40" aria-label="Bonus currency of {{ $map->name }}">
                                                @foreach(\App\Models\Game\Matchmaking\ArenaMap::CURRENCIES as $currency => $label)
                                                    <option value="{{ $currency }}" @selected(old("maps.$map->id.bonus_currency", $map->bonus_currency) === $currency)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="py-2 text-slate-500">{{ $map->biome }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if($voteConfigurations->isNotEmpty())
                        <h3 class="mt-8 font-semibold text-white">How often a map is offered</h3>
                        <p class="mt-1 text-sm text-slate-400">Per match configuration. A map with twice the number is on a vote card twice as often; 0 keeps it out of the vote and out of the random map.</p>
                        <div class="mt-3 overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="text-slate-400">
                                    <tr>
                                        <th class="py-2 pr-3 font-medium">Map</th>
                                        @foreach($voteConfigurations as $configuration)
                                            <th class="py-2 pr-3 font-medium">
                                                {{ $configuration->name }}
                                                <div class="font-normal {{ $configuration->enabled ? ($configuration->can_vote ? 'text-green-400' : 'text-amber-300') : 'text-slate-500' }}">
                                                    {{ $configuration->enabled ? ($configuration->can_vote ? 'Votes' : 'Too few maps') : 'Disabled' }}
                                                </div>
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-700">
                                    @foreach($voteMaps as $map)
                                        <tr>
                                            <td class="py-2 pr-3 text-slate-300">{{ $map->name }}</td>
                                            @foreach($voteConfigurations as $configuration)
                                                @php $entry = $configuration->maps->firstWhere('arena_map_id', $map->id); @endphp
                                                <td class="py-2 pr-3">
                                                    @if($entry)
                                                        <input name="weights[{{ $entry->id }}]" type="number" step="1" min="0" max="{{ \App\Http\Requests\Api\Admin\Tools\SaveArenaMapsRequest::MAX_WEIGHT }}" required class="admin-field w-20" aria-label="{{ $map->name }} in {{ $configuration->name }}" value="{{ old("weights.$entry->id", $entry->weight) }}">
                                                    @else
                                                        <span class="text-slate-600">–</span>
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="mt-6 text-sm text-amber-300">No match configuration has maps yet, so no match gets a vote. The maps per configuration come with the game files of the map vote.</p>
                    @endif

                    <div class="mt-4 flex justify-end">
                        <x-admin.ui.button variant="primary">Save maps</x-admin.ui.button>
                    </div>
                </form>
            @endif
        </x-admin.ui.section>

        {{-- Matchmaking --}}
        <x-admin.ui.section title="Matchmaking" class="mt-8">
            <form method="post" action="{{ route('match-configuration.save.matchmaking') }}" class="mt-4 flex flex-wrap items-end gap-4">
                @csrf
                <x-admin.ui.field label="Wait before starting a 1v4 or 1v5 (seconds)" for="matchmakingWaitingTime" error="matchmakingWaitingTime"
                                  hint="How long matchmaking waits for a full lobby before it starts a match with fewer Scavengers.">
                    <input id="matchmakingWaitingTime" name="matchmakingWaitingTime" type="number" step="1" min="0" required class="admin-field w-40" value="{{ $matchmaking->matchWaitingTime }}">
                </x-admin.ui.field>
                <x-admin.ui.button variant="primary">Save</x-admin.ui.button>
            </form>
        </x-admin.ui.section>
    </div>
</x-layouts.admin>
