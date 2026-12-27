@php
    use App\Enums\Game\GameEventStatus;
    use App\Http\Controllers\Web\Admin\Tools\GameEventsController;

    /** @var \App\Models\Game\Events\GameEvent $event */
    /** @var array{errors: string[], warnings: string[]} $check */
    /** @var array{players: int, finished: int, claimed: int, mailed: int}|null $statistics */
    /** @var array $state */
    /** @var array $options */
    /** @var \App\Enums\Game\SeasonalEvent[] $decorations */
    /** @var string $timezone */

    $phase = $event->phase();
    $playtest = $event->status === GameEventStatus::Playtest;
    $locked = $event->isPublic();
    $over = $event->settled_at !== null;
    [$tone, $label, $explanation] = match ($phase) {
        'draft' => ['slate', 'Draft', 'Only visible here.'],
        'playtest' => ['purple', 'Playtest', 'Playtesters and admins see it in the game now. The release removes their progress, but they keep the items and currencies they claimed.'],
        'scheduled' => ['sky', 'Scheduled', 'Starts by itself for everybody '.$event->starts_at->diffForHumans().'.'],
        'live' => ['green', 'Live', 'Ends by itself '.$event->ends_at->diffForHumans().'.'],
        'claiming' => ['amber', 'Over, claims open', 'Unlocked rewards can be claimed until '.$event->claimUntil()->format('D j M, H:i').'. What is left then goes to the inboxes.'],
        default => $playtest ? ['slate', 'Playtest over', 'Put it back to draft to change its dates and go on.'] : ['slate', 'Ended', $over ? 'Finished '.$event->settled_at->format('D j M Y, H:i').'.' : 'Being finished within the next minutes.'],
    };
@endphp

<x-layouts.admin>
    @include('admin.tools.partials.game-event-editor-script')

    <div class="container mx-auto px-2 pb-28" x-data="gameEventEditor(@js($state), @js($options))" @beforeunload.window="if (dirty && !saving) $event.preventDefault()">
        <x-admin.ui.page-header :title="$event->displayName()" :subtitle="$event->type->label().' · '.$event->key">
            <x-slot:actions>
                <a href="{{ route(GameEventsController::class) }}" class="text-sm text-slate-400 hover:text-white">All events</a>
            </x-slot:actions>
        </x-admin.ui.page-header>

        {{-- Status and what can be done next --}}
        <x-admin.ui.section title="" class="mb-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <x-admin.ui.pill :tone="$tone">{{ $label }}</x-admin.ui.pill>
                    <p class="mt-2 text-slate-300">{{ $explanation }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2" :class="dirty && 'pointer-events-none opacity-40'" :title="dirty ? 'Save your changes first' : ''">
                    @if(! $locked)
                        @if(! $playtest)
                            <form method="post" action="{{ route('game-events.playtest', $event) }}">@csrf
                                <x-admin.ui.button :disabled="$check['errors'] !== []" title="For playtesters and admins. What they claim is real, they keep it.">Start playtest</x-admin.ui.button>
                            </form>
                        @endif
                        @if($phase !== 'scheduled')
                            <form method="post" action="{{ route('game-events.release', $event) }}"
                                  onsubmit="return confirm(@js('Release "'.$event->displayName().'" for everybody? '.($event->hasStarted() ? 'Its start time has passed, so it is live right away.' : 'It starts on '.$event->starts_at?->format('D j M, H:i').'.')))">@csrf
                                <x-admin.ui.button variant="primary" :disabled="$check['errors'] !== []">Release</x-admin.ui.button>
                            </form>
                        @endif
                        @if($phase !== 'draft')
                            <form method="post" action="{{ route('game-events.withdraw', $event) }}">@csrf
                                <x-admin.ui.button>Back to draft</x-admin.ui.button>
                            </form>
                        @endif
                    @endif
                    @if($phase === 'live')
                        <form method="post" action="{{ route('game-events.end', $event) }}"
                              onsubmit="return confirm(@js('End "'.$event->displayName().'" now for everybody? Players can still claim what they unlocked for '.$event->claim_days.' days.'))">@csrf
                            <x-admin.ui.button variant="danger">End now</x-admin.ui.button>
                        </form>
                    @endif
                    <form method="post" action="{{ route('game-events.duplicate', $event) }}">@csrf
                        <x-admin.ui.button variant="ghost">Copy</x-admin.ui.button>
                    </form>
                    @if($phase === 'draft')
                        <form method="post" action="{{ route('game-events.destroy', $event) }}" onsubmit="return confirm(@js('Delete the draft "'.$event->displayName().'"?'))">@csrf @method('delete')
                            <x-admin.ui.button variant="ghost">Delete</x-admin.ui.button>
                        </form>
                    @endif
                </div>
            </div>

            @if($statistics)
                <dl class="mt-5 grid grid-cols-2 gap-4 border-t border-slate-700 pt-4 sm:grid-cols-4">
                    @foreach([
                        'Players taking part' => $statistics['players'],
                        'Reached the last reward' => $statistics['finished'],
                        'Rewards claimed' => $statistics['claimed'] - $statistics['mailed'],
                        'Rewards sent by inbox' => $statistics['mailed'],
                    ] as $label => $value)
                        <div>
                            <dt class="text-sm text-slate-400">{{ $label }}</dt>
                            <dd class="text-xl font-semibold text-white">{{ number_format($value) }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif

            @if(! $over && ($check['errors'] || $check['warnings']))
                <div class="mt-5 grid gap-4 border-t border-slate-700 pt-4 lg:grid-cols-2">
                    @foreach(['errors' => ['To do before it can be shown', 'text-rose-300'], 'warnings' => ['Worth a look', 'text-amber-300']] as $kind => [$title, $color])
                        @if($check[$kind])
                            <div>
                                <h3 class="text-sm font-semibold {{ $color }}">{{ $title }}</h3>
                                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-slate-300">
                                    @foreach($check[$kind] as $line)
                                        <li>{{ $line }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
        </x-admin.ui.section>

        <fieldset @disabled($over) class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="flex min-w-0 flex-col gap-6">
                {{-- Track --}}
                <x-admin.ui.section title="Track">
                    <x-slot:actions>
                        <span class="text-sm text-slate-400" x-text="tierCount + ' tiers on ' + state.pages.length + ' of up to ' + options.limits.pages + ' pages'"></span>
                    </x-slot:actions>

                    @if($locked)
                        <p class="mt-3 text-sm text-amber-300">The event has started: claimed rewards are fixed, XP and goals can only get lower, and new rewards go at the end.</p>
                    @endif

                    <div class="mt-5 flex flex-col gap-4">
                        <template x-for="(page, p) in state.pages" :key="page.uid">
                            <div class="rounded-lg border border-slate-600 bg-slate-900/40"
                                 @dragover.prevent="dragOver(p)" @drop.prevent="drop()">
                                <div class="flex flex-wrap items-center gap-3 border-b border-slate-700 px-3 py-2">
                                    <span class="whitespace-nowrap text-sm text-slate-400" x-text="'Page ' + (p + 1)"></span>
                                    <div class="min-w-48 flex-1">
                                        <div x-show="page.set_item_id" class="truncate font-semibold text-white" x-text="pageTitle(page)"></div>
                                        <input x-show="!page.set_item_id" class="admin-field h-8!" maxlength="60" placeholder="Title of the page (English)" aria-label="Title of the page (English)" x-model="page.title.en">
                                        <div class="text-xs text-slate-400" x-text="options.characters[page.character] ?? 'No character'"></div>
                                    </div>
                                    <button type="button" class="px-2 text-sm text-slate-400 hover:text-white" @click="page.open = !page.open" x-text="page.open ? 'Hide details' : 'Details'"></button>
                                    @unless($locked)
                                        <button type="button" class="px-1 text-slate-400 hover:text-white disabled:opacity-30" title="Move page up" :disabled="p === 0" @click="movePage(p, -1)">↑</button>
                                        <button type="button" class="px-1 text-slate-400 hover:text-white disabled:opacity-30" title="Move page down" :disabled="p === state.pages.length - 1" @click="movePage(p, 1)">↓</button>
                                        <button type="button" class="px-2 text-sm text-slate-400 hover:text-rose-300" @click="removePage(p)">Remove</button>
                                    @endunless
                                </div>

                                <div x-show="page.open" x-cloak class="grid gap-3 border-b border-slate-700 p-3 md:grid-cols-2">
                                    <x-admin.ui.field label="Outfit" hint="Its name is the title of the page, in every language.">
                                        <select class="admin-field" x-model="page.set_item_id" @change="page.character = sets[page.set_item_id]?.character ?? page.character">
                                            <option value="">No outfit</option>
                                            <template x-for="set in options.sets" :key="set.id"><option :value="set.id" x-text="setLabel(set)" :selected="set.id === page.set_item_id"></option></template>
                                        </select>
                                    </x-admin.ui.field>
                                    <x-admin.ui.field label="Character" hint="Who stands on the page. An item for somebody else shows that character while it is picked.">
                                        <select class="admin-field" x-model="page.character">
                                            <option value="">None</option>
                                            <template x-for="(name, id) in options.characters" :key="id"><option :value="id" x-text="name" :selected="id === page.character"></option></template>
                                        </select>
                                    </x-admin.ui.field>
                                    <x-admin.ui.field class="md:col-span-2" label="Title in other languages" hint="With an outfit, leave it empty to show the outfit's name.">
                                        <div class="flex gap-2">
                                            <select class="admin-field w-44!" x-model="language">
                                                <template x-for="(name, code) in options.languages" :key="code"><option :value="code" x-text="name" :selected="code === language"></option></template>
                                            </select>
                                            <input class="admin-field" maxlength="60" x-model="page.title[language]">
                                        </div>
                                    </x-admin.ui.field>
                                </div>

                                <div class="divide-y divide-slate-800">
                                    <template x-for="(tier, t) in page.tiers" :key="tier.uid">
                                        <div class="flex flex-wrap items-center gap-3 px-3 py-2 text-sm"
                                             :class="[drag?.uid === tier.uid && 'opacity-40', page.replace === tier.uid && 'bg-indigo-950/40']"
                                             @dragover.prevent.stop="dragOver(p, t)">
                                            <span class="w-14 whitespace-nowrap text-slate-400"
                                                  :class="!options.live && 'cursor-grab'" :draggable="!options.live" :title="options.live ? '' : 'Drag to move'"
                                                  @dragstart="drag = tier; $event.dataTransfer.effectAllowed = 'move'" @dragend="drag = null"
                                                  x-text="'Tier ' + position(p, t)"></span>
                                            <div class="min-w-48 flex-1">
                                                <template x-if="tier.reward_type === 'inventory'">
                                                    <div>
                                                        <span class="text-white" x-text="tier.name ?? 'Not in the catalog'"></span>
                                                        <span class="ml-2 text-xs text-slate-400" x-text="[tier.slot, tier.quality, wearer(page, tier)].filter(Boolean).join(', ')"></span>
                                                    </div>
                                                </template>
                                                <template x-if="tier.reward_type === 'currency'">
                                                    <div class="flex items-center gap-2">
                                                        <input type="number" min="1" max="50000" class="admin-field h-8! w-24!" aria-label="Amount" x-model.number="tier.amount" :disabled="options.live && tier.claims > 0">
                                                        <select class="admin-field h-8! w-36!" aria-label="Currency" x-model="tier.reward_id" :disabled="options.live && tier.claims > 0">
                                                            <template x-for="(name, id) in options.currencies" :key="id"><option :value="id" x-text="name" :selected="id === tier.reward_id"></option></template>
                                                        </select>
                                                    </div>
                                                </template>
                                            </div>
                                            <span x-show="tier.claims > 0" class="text-xs text-slate-400" x-text="tier.claims.toLocaleString() + ' claimed'"></span>
                                            <label x-show="state.type === 'xp'" class="flex items-center gap-2 text-slate-400">
                                                <input type="number" min="0" step="50" class="admin-field h-8! w-24!" aria-label="XP from the reward before" x-model.number="tier.required_xp"> XP
                                                <span class="w-24 text-right text-xs text-slate-500" title="XP on the whole track at which this reward unlocks" x-text="'at ' + xpAt(p, t).toLocaleString()"></span>
                                            </label>
                                            <div class="flex items-center gap-1">
                                                <button type="button" class="px-1.5 text-xs text-slate-400 hover:text-white disabled:opacity-30" title="Put another reward on this tier"
                                                        :disabled="options.live && tier.claims > 0" @click="page.replace = page.replace === tier.uid ? null : tier.uid">Change</button>
                                                @unless($locked)
                                                    <button type="button" class="px-1 text-slate-400 hover:text-white disabled:opacity-30" title="Move tier up" :disabled="p === 0 && t === 0" @click="moveTier(p, t, -1)">↑</button>
                                                    <button type="button" class="px-1 text-slate-400 hover:text-white disabled:opacity-30" title="Move tier down"
                                                            :disabled="p === state.pages.length - 1 && t === page.tiers.length - 1" @click="moveTier(p, t, 1)">↓</button>
                                                @endunless
                                                <button type="button" class="px-1 text-slate-500 hover:text-rose-300 disabled:opacity-0" title="Remove tier"
                                                        :disabled="options.live && tier.id" @click="removeTier(page, t)">✕</button>
                                            </div>
                                        </div>
                                    </template>
                                    <p x-show="page.tiers.length === 0" class="px-3 py-3 text-sm text-slate-500">No tiers on this page yet.</p>
                                </div>

                                {{-- One place to add a tier or to change the reward of one --}}
                                <div class="border-t border-slate-700 px-3 py-3" :class="page.replace && 'bg-indigo-950/40'"
                                     x-show="!options.live || p === state.pages.length - 1 || page.replace">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-semibold text-white" x-text="page.replace ? 'New reward for tier ' + replacedPosition(p) + ':' : 'Add a tier:'"></span>
                                        <x-admin.ui.button type="button" size="sm" @click="place(page, nextCurrency())">Currency</x-admin.ui.button>
                                        <div class="relative" @click.outside="page.results = []">
                                            <input class="admin-field h-8! w-64!" placeholder="Any item: search the catalog" x-model="page.search"
                                                   @input.debounce.300ms="searchItems(page)" @keydown.escape="page.results = []">
                                            <div x-show="page.results.length" x-cloak class="absolute z-20 mt-1 max-h-72 w-96 max-w-[80vw] overflow-y-auto rounded-md border border-slate-600 bg-slate-800 shadow-lg">
                                                <template x-for="item in page.results" :key="item.id">
                                                    <button type="button" class="block w-full px-3 py-2 text-left hover:bg-slate-700" @click="place(page, itemRow(item))">
                                                        <span class="text-sm text-white" x-text="item.name"></span> <span class="text-xs text-slate-400" x-text="[item.slot, item.quality, options.characters[item.character]].filter(Boolean).join(', ')"></span>
                                                        <span class="block truncate text-xs text-slate-500" x-text="item.asset"></span>
                                                    </button>
                                                </template>
                                            </div>
                                        </div>
                                        <select x-show="options.emblems.length" class="admin-field h-8! w-64!" aria-label="Emblem or charm"
                                                @change="placeEmblem(page, $event.target.value); $event.target.value = ''">
                                            <option value="">Emblem, Charm, Weapon Charm…</option>
                                            <template x-for="emblem in options.emblems" :key="emblem.id">
                                                <option :value="emblem.id" :disabled="usedItems.includes(emblem.id)" x-text="emblem.name + ' (' + emblem.quality + ')'"></option>
                                            </template>
                                        </select>
                                        <button type="button" x-show="page.replace" class="px-2 text-sm text-slate-400 hover:text-white" @click="page.replace = null">Cancel</button>
                                        <span class="ml-auto text-xs" :class="page.tiers.length > perPage ? 'text-rose-300' : 'text-slate-500'"
                                              x-text="page.tiers.length + ' of up to ' + perPage + ' tiers'"></span>
                                    </div>
                                    <p x-show="!options.emblems.length" x-cloak class="mt-2 text-xs text-slate-400">There are no emblems and charms to choose from: they are not in the catalog of this server.</p>
                                    <p x-show="page.tiers.some((tier) => tier.slot === 'Emblem')" x-cloak class="mt-2 text-xs text-slate-400">
                                        Emblem, Charm and Weapon Charm are one item. The character of the page decides how players see it: a Hunter has it on the weapon, a Scavenger on the back.
                                        <span x-show="!page.character" x-text="'Without a character, ' + options.characters[options.emblemCharacter] + ' shows it.'"></span>
                                    </p>
                                    <div class="mt-2 flex flex-wrap items-center gap-2" x-show="missingPieces(page).length">
                                        <span class="text-xs text-slate-400">Pieces of the outfit:</span>
                                        <template x-for="piece in missingPieces(page)" :key="piece.id">
                                            <button type="button" class="rounded-full border border-slate-600 px-2.5 py-0.5 text-xs text-slate-200 hover:bg-slate-700" @click="place(page, itemRow(piece))"
                                                    x-text="[piece.slot, piece.name].filter(Boolean).join(': ')"></button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    {{-- Add pages --}}
                    <div class="mt-5 rounded-lg border border-dashed border-slate-600 p-4">
                        <h3 class="font-semibold text-white">Add pages</h3>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <x-admin.ui.button type="button" size="sm" @click="addPage({})">Add a page for single items</x-admin.ui.button>
                            <span class="text-sm text-slate-400">An empty page with its own title, for any items and currencies.</span>
                        </div>
                        <p class="mt-4 text-sm text-slate-400">Or pick outfits. Each becomes a page with its pieces as tiers, which you can then change like any other.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <input class="admin-field w-64!" placeholder="Filter by name or character" x-model="setFilter">
                            <label class="flex items-center gap-2 text-sm text-slate-300"><input type="checkbox" class="admin-check" x-model="fillCurrency"> Currency between the pieces</label>
                        </div>
                        <div class="mt-3 grid max-h-64 gap-1 overflow-y-auto sm:grid-cols-2">
                            <template x-for="set in filteredSets" :key="set.id">
                                <label class="flex items-center gap-2 rounded px-2 py-1 text-sm hover:bg-slate-700/50" :class="usedSets.includes(set.id) && 'opacity-50'">
                                    <input type="checkbox" class="admin-check" :value="set.id" x-model="picked">
                                    <span class="min-w-0 truncate"><span class="text-white" x-text="set.name"></span>
                                        <span class="text-xs text-slate-400" x-text="[options.characters[set.character], set.pieces[0]?.quality, usedSets.includes(set.id) ? 'in this event' : null, set.default ? 'owned by everybody' : null].filter(Boolean).join(', ')"></span></span>
                                </label>
                            </template>
                        </div>
                        <div class="mt-4">
                            <x-admin.ui.button type="button" size="sm" variant="primary" ::disabled="picked.length === 0" @click="addPicked()">
                                <span x-text="picked.length ? 'Add ' + picked.length + (picked.length === 1 ? ' outfit page' : ' outfit pages') : 'Add outfit pages'"></span>
                            </x-admin.ui.button>
                        </div>
                    </div>
                </x-admin.ui.section>

                {{-- Challenges --}}
                <x-admin.ui.section x-show="state.type === 'challenges'" title="Challenges"
                                    description="Each completed challenge unlocks the next reward of the track, in whatever order players complete them.">
                    <div class="mt-4 divide-y divide-slate-700">
                        <template x-for="(challenge, c) in state.challenges" :key="challenge.uid">
                            <div class="flex flex-wrap items-center gap-3 py-3">
                                <span class="w-6 text-center text-sm text-slate-500" x-text="c + 1"></span>
                                <select class="admin-field min-w-72 flex-1" aria-label="Challenge" x-model="challenge.blueprint_path" @change="challengePicked(challenge)" :disabled="options.live && challenge.id">
                                    <template x-for="faction in ['Runner', 'Hunter']" :key="faction">
                                        <optgroup :label="faction === 'Runner' ? 'Scavengers' : 'Hunter'">
                                            <template x-for="option in options.challenges.filter((o) => o.factions[0] === faction)" :key="option.path">
                                                <option :value="option.path" x-text="option.text.replace('{0}', '…') + (option.proven ? '' : ' (new, needs a test)')" :selected="option.path === challenge.blueprint_path"></option>
                                            </template>
                                        </optgroup>
                                    </template>
                                </select>
                                <select x-show="challengeOption(challenge)?.factions.length > 1" class="admin-field w-44!" aria-label="Faction" x-model="challenge.faction" :disabled="options.live && challenge.id">
                                    <option value="Runner">as Scavenger</option>
                                    <option value="Hunter">as Hunter</option>
                                </select>
                                <label class="flex items-center gap-2 text-sm text-slate-400">Goal <input type="number" min="1" class="admin-field w-28!" x-model.number="challenge.completion_value"></label>
                                @unless($locked)
                                    <button type="button" class="px-1 text-slate-400 hover:text-white disabled:opacity-30" title="Move up" :disabled="c === 0" @click="moveChallenge(c, -1)">↑</button>
                                    <button type="button" class="px-1 text-slate-400 hover:text-white disabled:opacity-30" title="Move down" :disabled="c === state.challenges.length - 1" @click="moveChallenge(c, 1)">↓</button>
                                @endunless
                                <button type="button" class="text-slate-500 hover:text-rose-300 disabled:opacity-0" title="Remove challenge" :disabled="options.live && challenge.id" @click="state.challenges.splice(c, 1)">✕</button>
                            </div>
                        </template>
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <x-admin.ui.button type="button" size="sm" @click="addChallenge()">Add challenge</x-admin.ui.button>
                        <span class="text-sm" :class="state.challenges.length === tierCount ? 'text-slate-400' : 'text-amber-300'"
                              x-text="state.challenges.length + ' challenges for ' + tierCount + ' rewards'"></span>
                    </div>
                </x-admin.ui.section>

                {{-- Texts --}}
                <x-admin.ui.section title="Name and description">
                    <div class="mt-4 flex flex-wrap gap-1">
                        <template x-for="(name, code) in options.languages" :key="code">
                            <button type="button" class="rounded-md px-2.5 py-1 text-sm" :class="language === code ? 'bg-indigo-600 text-white' : 'text-slate-300 hover:bg-slate-700'" @click="language = code">
                                <span x-text="name"></span><span x-show="!(state.name[code] ?? '').trim()" class="ml-1 text-amber-300" title="No name in this language yet">•</span>
                            </button>
                        </template>
                    </div>
                    <div class="mt-4 grid gap-4">
                        <div>
                            <label class="mb-1 block text-sm text-slate-400" for="event-name">Name</label>
                            <input id="event-name" class="admin-field" maxlength="60" x-model="state.name[language]" :dir="language === 'ar' ? 'rtl' : 'ltr'" :placeholder="state.name.en ?? ''">
                        </div>
                        <div>
                            <label class="mb-1 block text-sm text-slate-400" for="event-description">Description</label>
                            <textarea id="event-description" class="admin-field" maxlength="300" x-model="state.description[language]" :dir="language === 'ar' ? 'rtl' : 'ltr'" :placeholder="state.description.en ?? ''"></textarea>
                        </div>
                    </div>
                </x-admin.ui.section>
            </div>

            <div class="flex flex-col gap-6">
                {{-- Dates --}}
                <x-admin.ui.section title="Dates" :description="'Times are '.$timezone.' time.'">
                    <div class="mt-4 flex flex-col gap-4">
                        <x-admin.ui.field label="Start" for="starts-at"><input id="starts-at" type="datetime-local" class="admin-field" x-model="state.starts_at" @disabled($locked)></x-admin.ui.field>
                        <x-admin.ui.field label="End" for="ends-at"><input id="ends-at" type="datetime-local" class="admin-field" x-model="state.ends_at"></x-admin.ui.field>
                        <x-admin.ui.field label="Days to claim after the end" for="claim-days" hint="Unclaimed rewards then go to the players' inboxes. With 0, matches that are still running at the end may not count.">
                            <input id="claim-days" type="number" min="0" max="60" class="admin-field" x-model.number="state.claim_days">
                        </x-admin.ui.field>
                    </div>
                </x-admin.ui.section>

                {{-- Effort --}}
                <x-admin.ui.section x-show="state.type === 'xp'" title="Effort">
                    <div class="mt-4 flex flex-col gap-4">
                        <div class="flex items-end gap-2">
                            <x-admin.ui.field class="flex-1" label="XP for every reward" for="xp-all"><input id="xp-all" type="number" min="50" step="50" class="admin-field" x-model.number="xpForAll"></x-admin.ui.field>
                            <x-admin.ui.button type="button" @click="setAllXp()">Set</x-admin.ui.button>
                        </div>
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between gap-4"><dt class="text-slate-400">Whole track</dt><dd class="text-white" x-text="totalXp.toLocaleString() + ' XP'"></dd></div>
                            <template x-if="options.estimate.average > 0">
                                <div class="space-y-2">
                                    <div class="flex justify-between gap-4"><dt class="text-slate-400">Matches needed</dt><dd class="text-white" x-text="'about ' + matchesNeeded.toLocaleString()"></dd></div>
                                    <div class="flex justify-between gap-4"><dt class="text-slate-400" x-text="started ? 'Per day that is left' : 'Per day of the event'"></dt><dd class="text-white" x-text="eventDays ? (matchesNeeded / eventDays).toFixed(1) + ' matches' : 'set the dates'"></dd></div>
                                </div>
                            </template>
                        </dl>
                        <p class="text-xs text-slate-500">
                            @if($options['estimate']['average'] > 0)
                                Players earned {{ number_format($options['estimate']['average']) }} XP per match in the last 30 days ({{ number_format($options['estimate']['matches']) }} results, XP bonuses included), and play {{ $options['estimate']['perPlayerDay'] }} {{ $options['estimate']['perPlayerDay'] == 1 ? 'match' : 'matches' }} on a day they play.
                            @else
                                There are no matches of the last 30 days to estimate from.
                            @endif
                        </p>
                    </div>
                </x-admin.ui.section>

                {{-- Look --}}
                <x-admin.ui.section title="Look">
                    <div class="mt-4 flex flex-col gap-4">
                        <x-admin.ui.field label="Accent colour" for="accent"><input id="accent" type="color" class="admin-field p-1!" x-model="state.theme.accent"></x-admin.ui.field>
                        <x-admin.ui.field label="Characters on the event's picture" hint="Everyone you tick is shown (one for a challenge event), the first stands in front. Characters with a page in the event wear its outfit, all others their default outfit. None ticked: everyone who has a page.">
                            <div class="grid grid-cols-2 gap-1">
                                <template x-for="(name, id) in options.characters" :key="id">
                                    <label class="flex items-center gap-2 text-sm text-slate-300"><input type="checkbox" class="admin-check" :value="id" x-model="state.characters"> <span x-text="name"></span> <span class="text-xs text-teal-300" x-show="state.characters.includes(id)" x-text="'#' + (state.characters.indexOf(id) + 1)"></span></label>
                                </template>
                            </div>
                        </x-admin.ui.field>
                        <x-admin.ui.field label="Map decoration while it runs" for="decoration" hint="A decoration switched on under Match Configuration goes first.">
                            <select id="decoration" class="admin-field" x-model="state.decoration">
                                <option value="">None</option>
                                @foreach($decorations as $decoration)
                                    <option value="{{ $decoration->value }}" :selected="state.decoration === @js($decoration->value)">{{ $decoration->label() }}</option>
                                @endforeach
                            </select>
                        </x-admin.ui.field>
                    </div>
                </x-admin.ui.section>

                {{-- Owned items --}}
                <x-admin.ui.section title="Already owned items" description="Players who already have an item get this instead, by its quality.">
                    <div class="mt-4 flex flex-col gap-2">
                        <template x-for="(value, quality) in state.compensation" :key="quality">
                            <div class="flex items-center gap-2 text-sm">
                                <span class="w-24 text-slate-300" x-text="quality"></span>
                                <input type="number" min="1" max="50000" class="admin-field h-8! w-24!" :aria-label="quality + ' amount'" x-model.number="value.amount">
                                <select class="admin-field h-8! flex-1" :aria-label="quality + ' currency'" x-model="value.currency">
                                    <template x-for="(name, id) in options.currencies" :key="id"><option :value="id" x-text="name" :selected="id === value.currency"></option></template>
                                </select>
                            </div>
                        </template>
                    </div>
                </x-admin.ui.section>
            </div>
        </fieldset>

        {{-- Save bar --}}
        @unless($over)
            <div x-show="dirty || error" x-cloak class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-600 bg-slate-900/95">
                <div class="container mx-auto flex flex-wrap items-center justify-between gap-4 px-4 py-3">
                    <p class="whitespace-pre-line text-sm" :class="error ? 'text-rose-300' : 'text-slate-300'" x-text="error || 'You have unsaved changes.'"></p>
                    <div class="flex gap-2">
                        <x-admin.ui.button type="button" variant="ghost" @click="discard()">Discard</x-admin.ui.button>
                        <x-admin.ui.button type="button" variant="primary" ::disabled="saving" @click="save()"><span x-text="saving ? 'Saving…' : 'Save'"></span></x-admin.ui.button>
                    </div>
                </div>
            </div>
        @endunless
    </div>
</x-layouts.admin>
