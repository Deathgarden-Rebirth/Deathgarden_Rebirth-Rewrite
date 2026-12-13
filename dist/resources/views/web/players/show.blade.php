@php
    /**
     * @var \App\Models\User\User $user
     * @var bool $isOwner
     * @var array $profile  see \App\Classes\Career\CareerProfile::build()
     */
    $totals = $profile['totals'];
    $combat = $profile['combat'];
    $progression = $profile['progression'];
    $characters = $profile['characters'];
    $name = $user->last_known_username ?? 'Unknown';

    $num = fn (?int $v) => number_format((int) $v);
    $matches = fn (?int $v) => number_format((int) $v).' '.\Illuminate\Support\Str::plural('match', (int) $v);
    $pct = fn (?float $v) => $v === null ? '–' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $hours = function (int $seconds): string {
        if ($seconds < 3600) {
            return max(0, intdiv($seconds, 60)).' min';
        }
        return number_format($seconds / 3600, $seconds < 36000 ? 1 : 0).' hrs';
    };
    $clock = fn (?int $s) => $s === null ? '–' : intdiv($s, 60).':'.str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT);
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('M Y') : '–';
    $ago = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->diffForHumans() : '–';
    $maxMatches = max(1, collect($characters)->max('matches') ?? 1);

    $card = 'rounded-lg bg-gray-900 border border-gray-800';
    $label = 'text-xs font-semibold uppercase tracking-wider text-gray-400';
    $section = "text-2xl font-semibold mt-10 mb-4 flex items-center gap-3 after:content-[''] after:h-px after:flex-1 after:bg-linear-to-r after:from-gray-700 after:to-transparent";
@endphp

<x-layouts.web>
    <div class="container mx-auto py-8 2xl:px-48">
        <x-web.headline class="w-full">
            Career profile
        </x-web.headline>

        @if(session('career-status'))
            <div class="mb-4 p-3 rounded-md bg-emerald-950 border border-emerald-700 text-emerald-200" role="status">
                {{ session('career-status') }}
            </div>
        @endif

        {{-- Visibility: only the owner sees this --}}
        @if($isOwner)
            <section class="{{ $card }} p-5 mb-6 {{ $user->hasPublicCareerProfile() ? '' : 'border-amber-700/70' }}" aria-labelledby="visibility-title">
                <div class="flex flex-col lg:flex-row lg:items-center gap-4 justify-between">
                    <div>
                        <h2 id="visibility-title" class="text-lg font-bold">
                            @if($user->hasPublicCareerProfile())
                                Your profile is <span class="text-emerald-400">public</span>
                            @else
                                Your profile is <span class="text-amber-400">private</span>
                            @endif
                        </h2>
                        <p class="mt-1 text-gray-300 text-sm max-w-3xl">
                            @if($user->hasPublicCareerProfile())
                                Other players can find you in the player lookup and see this page
                                (shared since {{ $user->career_profile_consented_at?->format('j M Y') ?? '–' }}).
                                You can make it private again at any time.
                            @else
                                Only you can see this page. If you make it public, other players can find you in the player lookup
                                and see your Steam name and avatar, match statistics, character levels and your last {{ \App\Classes\Career\CareerProfile::RECENT_MATCHES }} matches.
                            @endif
                        </p>
                    </div>

                    <form method="POST" action="{{ route('career.visibility') }}" class="flex flex-col gap-3 lg:items-end shrink-0">
                        @csrf
                        @if($user->hasPublicCareerProfile())
                            <input type="hidden" name="public" value="0">
                            <x-inputs.button class="px-5!"><span class="font-bold">Make private</span></x-inputs.button>
                        @else
                            <input type="hidden" name="public" value="1">
                            <label class="flex items-start gap-2 text-sm text-gray-200 max-w-md">
                                <input type="checkbox" name="consent" value="1" required class="mt-1 size-4 accent-red-700">
                                <span>I agree that other players can view my career profile.</span>
                            </label>
                            @error('consent')
                                <p class="text-sm text-red-400">{{ $message }}</p>
                            @enderror
                            <x-inputs.button class="px-5! bg-web-main! border-web-main! hover:brightness-110"><span class="font-bold">Make public</span></x-inputs.button>
                        @endif
                    </form>
                </div>
            </section>
        @endif

        {{-- Banner --}}
        <section class="{{ $card }} p-5 flex flex-col lg:flex-row lg:items-center gap-6 [background:linear-gradient(90deg,var(--color-gray-900)_60%,color-mix(in_oklab,var(--color-web-main)_35%,var(--color-gray-900)))]">
            <div class="flex items-center gap-4 min-w-0">
                @if($user->avatar_full || $user->avatar_medium)
                    <img src="{{ $user->avatar_full ?? $user->avatar_medium }}" alt="Avatar of {{ $name }}" class="size-20 min-w-20 rounded-lg object-cover ring-2 ring-gray-700">
                @endif
                <div class="min-w-0">
                    <div class="text-3xl font-extrabold tracking-wide break-words">{{ $name }}</div>
                    <div class="mt-1 text-sm text-gray-300">Playing since {{ $date($totals['firstMatch']) }} · last match {{ $ago($totals['lastMatch']) }}</div>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-6 lg:ml-auto lg:min-w-[22rem]">
                <div>
                    <div class="{{ $label }}">Scavenger faction</div>
                    <div class="text-2xl font-bold">Level {{ $progression['runnerLevel'] }}</div>
                </div>
                <div>
                    <div class="{{ $label }}">Hunter faction</div>
                    <div class="text-2xl font-bold">Level {{ $progression['hunterLevel'] }}</div>
                </div>
            </div>
        </section>

        @if($totals['matches'] === 0)
            <p class="mt-8 text-gray-300">No matches played yet. Statistics show up here after the first finished match.</p>
        @else
            {{-- Key numbers --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mt-6">
                <div class="{{ $card }} p-4">
                    <div class="{{ $label }}">Matches</div>
                    <div class="text-3xl font-bold">{{ $num($totals['matches']) }}</div>
                    <div class="text-sm text-gray-400">{{ $num($totals['runnerMatches']) }} Scavenger · {{ $num($totals['hunterMatches']) }} Hunter</div>
                </div>
                <div class="{{ $card }} p-4">
                    <div class="{{ $label }}">Escape rate</div>
                    <div class="text-3xl font-bold">{{ $pct($totals['escapeRate']) }}</div>
                    <div class="text-sm text-gray-400">{{ $num($totals['escapes']) }} {{ \Illuminate\Support\Str::plural('escape', $totals['escapes']) }} as Scavenger</div>
                </div>
                <div class="{{ $card }} p-4">
                    <div class="{{ $label }}">Hunter win rate</div>
                    <div class="text-3xl font-bold">{{ $pct($totals['hunterWinRate']) }}</div>
                    <div class="text-sm text-gray-400">{{ $matches($totals['hunterWins']) }} won as Hunter</div>
                </div>
                <div class="{{ $card }} p-4">
                    <div class="{{ $label }}">Time played</div>
                    <div class="text-3xl font-bold">{{ $hours($totals['seconds']) }}</div>
                    <div class="text-sm text-gray-400">{{ $matches($totals['timedMatches']) }} with recorded length</div>
                </div>
            </div>

            {{-- Characters --}}
            <h2 class="{{ $section }}">Characters</h2>
            <ul class="flex flex-col gap-2">
                @foreach($characters as $c)
                    <li class="{{ $card }} relative overflow-hidden flex items-center gap-4 pr-4 {{ $c['matches'] === 0 ? 'opacity-60' : '' }}">
                        <span class="absolute inset-y-0 left-0 {{ $c['isHunter'] ? 'bg-red-700/30' : 'bg-teal-600/25' }}" style="width: {{ $c['matches'] > 0 ? max(4, round($c['matches'] / $maxMatches * 100)) : 0 }}%" aria-hidden="true"></span>
                        @if($c['image'])
                            <img src="{{ $c['image'] }}" alt="" loading="lazy" class="relative size-14 object-cover object-top bg-gray-800">
                        @else
                            <span class="relative size-14 bg-gray-800 flex items-center justify-center text-lg font-bold text-gray-300" aria-hidden="true">{{ mb_substr($c['name'], 0, 2) }}</span>
                        @endif
                        <div class="relative min-w-0 w-40 sm:w-56">
                            <div class="font-bold text-lg truncate">{{ $c['name'] }}</div>
                            <div class="text-xs font-semibold uppercase tracking-wider {{ $c['isHunter'] ? 'text-red-400' : 'text-teal-300' }}">
                                {{ $c['isHunter'] ? 'Hunter' : 'Scavenger' }} · Lvl {{ $c['level'] }}@if($c['prestige'] > 0) · Prestige {{ $c['prestige'] }}@endif
                            </div>
                        </div>
                        <dl class="relative ml-auto grid grid-cols-3 gap-6 text-right">
                            <div><dt class="{{ $label }}">Matches</dt><dd class="font-bold">{{ $num($c['matches']) }}</dd></div>
                            <div><dt class="{{ $label }}">{{ $c['isHunter'] ? 'Win rate' : 'Escape rate' }}</dt><dd class="font-bold">{{ $pct($c['winRate']) }}</dd></div>
                            <div class="hidden sm:block"><dt class="{{ $label }}">Time</dt><dd class="font-bold">{{ $c['seconds'] > 0 ? $hours($c['seconds']) : '–' }}</dd></div>
                        </dl>
                    </li>
                @endforeach
            </ul>

            {{-- Combat --}}
            <h2 class="{{ $section }}">Combat</h2>
            @if($combat['hunter']['matches'] + $combat['runner']['matches'] === 0)
                <p class="text-gray-300">Detailed combat statistics are recorded for matches played from December 2026 on.</p>
            @else
                <p class="-mt-2 mb-4 text-sm text-gray-400">From {{ $matches($combat['hunter']['matches'] + $combat['runner']['matches']) }} recorded since {{ $date($combat['since']) }}.</p>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div class="{{ $card }}">
                        <h3 class="px-5 py-3 font-bold uppercase tracking-wider border-b border-red-900/60 bg-red-950/40">As Hunter <span class="text-gray-400 font-semibold normal-case tracking-normal">· {{ $matches($combat['hunter']['matches']) }}</span></h3>
                        <dl class="grid grid-cols-2 sm:grid-cols-3 gap-4 p-5">
                            <div><dt class="{{ $label }}">Downs</dt><dd class="text-2xl font-bold">{{ $num($combat['hunter']['downs']) }}</dd></div>
                            <div><dt class="{{ $label }}">Executions</dt><dd class="text-2xl font-bold">{{ $num($combat['hunter']['executions']) }}</dd></div>
                            <div><dt class="{{ $label }}">Accuracy</dt><dd class="text-2xl font-bold">{{ $pct($combat['hunter']['accuracy']) }}</dd></div>
                            <div><dt class="{{ $label }}">Headshots</dt><dd class="text-2xl font-bold">{{ $num($combat['hunter']['headshots']) }}</dd></div>
                            <div><dt class="{{ $label }}">Most downs</dt><dd class="text-2xl font-bold">{{ $num($combat['hunter']['bestDowns']) }}</dd></div>
                            <div><dt class="{{ $label }}">Most executions</dt><dd class="text-2xl font-bold">{{ $num($combat['hunter']['bestExecutions']) }}</dd></div>
                        </dl>
                    </div>
                    <div class="{{ $card }}">
                        <h3 class="px-5 py-3 font-bold uppercase tracking-wider border-b border-teal-900/60 bg-teal-950/40">As Scavenger <span class="text-gray-400 font-semibold normal-case tracking-normal">· {{ $matches($combat['runner']['matches']) }}</span></h3>
                        <dl class="grid grid-cols-2 sm:grid-cols-3 gap-4 p-5">
                            <div><dt class="{{ $label }}">Revives</dt><dd class="text-2xl font-bold">{{ $num($combat['runner']['revives']) }}</dd></div>
                            <div><dt class="{{ $label }}">Damage to Hunter</dt><dd class="text-2xl font-bold">{{ $num($combat['runner']['damage']) }}</dd></div>
                            <div><dt class="{{ $label }}">Blood banked</dt><dd class="text-2xl font-bold">{{ $num($combat['runner']['blood']) }}</dd></div>
                            <div><dt class="{{ $label }}">Chases escaped</dt><dd class="text-2xl font-bold">{{ $pct($combat['runner']['chaseEscapeRate']) }}</dd></div>
                            <div><dt class="{{ $label }}">Bow accuracy</dt><dd class="text-2xl font-bold">{{ $pct($combat['runner']['accuracy']) }}</dd></div>
                            <div><dt class="{{ $label }}">Most blood banked</dt><dd class="text-2xl font-bold">{{ $num($combat['runner']['bestBlood']) }}</dd></div>
                        </dl>
                    </div>
                </div>
            @endif

            {{-- Recent matches --}}
            <h2 class="{{ $section }}">Recent matches</h2>
            <div class="overflow-x-auto {{ $card }}">
                <table class="w-full text-left">
                    <thead>
                        <tr class="{{ $label }}">
                            <th class="px-4 py-3">Character</th>
                            <th class="px-4 py-3">Result</th>
                            <th class="px-4 py-3">Map</th>
                            <th class="px-4 py-3 text-right">Length</th>
                            <th class="px-4 py-3 text-right">XP</th>
                            <th class="px-4 py-3 text-right">Played</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($profile['recent'] as $m)
                            <tr class="border-t border-gray-800">
                                <td class="px-4 py-2">
                                    <span class="flex items-center gap-3">
                                        @if($m['image'])
                                            <img src="{{ $m['image'] }}" alt="" loading="lazy" class="size-9 object-cover object-top bg-gray-800 rounded-sm">
                                        @endif
                                        <span class="font-semibold">{{ $m['name'] }}</span>
                                    </span>
                                </td>
                                <td class="px-4 py-2 font-bold {{ $m['won'] ? 'text-emerald-400' : ($m['result'] === 'Left' ? 'text-gray-400' : 'text-red-400') }}">{{ $m['result'] }}</td>
                                <td class="px-4 py-2 text-gray-300">{{ $m['map'] ?? '–' }}</td>
                                <td class="px-4 py-2 text-right">{{ $clock($m['seconds']) }}</td>
                                <td class="px-4 py-2 text-right">{{ $num($m['experience']) }}</td>
                                <td class="px-4 py-2 text-right text-gray-400 whitespace-nowrap">{{ $ago($m['playedAt']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <p class="mt-8 text-sm text-gray-500">
            Statistics are updated every few minutes.
            <a href="{{ route('players.index') }}" class="weblink">Look up another player</a>
        </p>
    </div>
</x-layouts.web>
