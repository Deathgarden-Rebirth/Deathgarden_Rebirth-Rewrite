@php
    use App\APIClients\HttpMethod;
    use App\Enums\Game\Faction;
    use App\Enums\Game\Message\GameNewsRedirectMode;
    use App\Enums\Game\Message\MessageType;
    use App\Http\Controllers\Web\Admin\Tools\GameNewsController;
    use App\Http\Requests\Api\Admin\Tools\SubmitGameNewsRequest as F;
    use App\Models\Game\Messages\News;

    /** @var \Illuminate\Support\Collection<News> $newsList */
    /** @var string $filter */
    /** @var \Illuminate\Support\Collection<string, int> $counts */
    /** @var int $total */
    /** @var array<string, array<string, string>> $images */
    /** @var string $editing */
    /** @var \Illuminate\Support\Carbon $now */

    $route = route(GameNewsController::class);
    $statusLabels = [
        News::STATUS_LIVE => ['Live', 'green'],
        News::STATUS_SCHEDULED => ['Scheduled', 'sky'],
        News::STATUS_ENDED => ['Ended', 'slate'],
        News::STATUS_DISABLED => ['Disabled', 'amber'],
    ];
    $tabs = [['label' => 'All', 'href' => $route, 'active' => $filter === 'all', 'count' => $total]];
    foreach ($statusLabels as $status => [$label]) {
        $tabs[] = ['label' => $label, 'href' => $route.'?status='.$status, 'active' => $filter === $status, 'count' => $counts->get($status, 0)];
    }

    $typeLabels = [MessageType::InGameNews->value => 'In-game news', MessageType::PopUpNews->value => 'Pop-up'];
    $factionLabels = [Faction::None->value => 'Everyone', Faction::Hunter->value => 'Hunters', Faction::Runner->value => 'Scavengers', Faction::Emcee->value => 'Emcee'];
    $redirectLabels = [GameNewsRedirectMode::None->value => 'No button', GameNewsRedirectMode::Store->value => 'Open a store item', GameNewsRedirectMode::WebsiteLink->value => 'Open a website'];
    $popUp = MessageType::PopUpNews->value;
    $formatRange = function (News $news) {
        if ($news->from_date === null || $news->to_date === null) return 'No dates';
        $sameYear = $news->from_date->year === $news->to_date->year;
        return $news->from_date->format($sameYear ? 'j M' : 'j M Y').' – '.$news->to_date->format('j M Y');
    };
@endphp

<x-layouts.admin>
    <div class="container mx-auto px-2 pb-16">
        <x-admin.ui.page-header title="Game News"
                                subtitle="The news panel in the game and pop-ups at login. The game compares whole days, so a news shows from the start of its first day to the end of its last day.">
            <x-slot:actions>
                <x-admin.ui.tabs :items="$tabs" label="News status"/>
                <form action="{{ route('gamenews.create') }}" method="post">
                    @csrf
                    <x-admin.ui.button variant="success">
                        <x-icons.plus class="size-4"/>
                        New news
                    </x-admin.ui.button>
                </form>
            </x-slot:actions>
        </x-admin.ui.page-header>

        <div class="flex flex-col gap-4">
            @forelse($newsList as $news)
                @php
                    $status = $news->adminStatus($now);
                    [$statusLabel, $statusTone] = $statusLabels[$status];
                    $id = 'news-'.$news->uuid;
                    $isPopUp = $news->message_type === MessageType::PopUpNews;
                    $thumb = $isPopUp
                        ? ($images[F::POP_UP_BACKGROUND][$news->background_image] ?? null)
                        : ($images[F::IN_GAME_THUMBNAIL][$news->in_game_news_thumbnail] ?? $images[F::IN_GAME_BACKGROUND][$news->in_game_news_background_image] ?? null);
                @endphp

                <article id="{{ $id }}" x-data="{ open: {{ $editing === $news->uuid ? 'true' : 'false' }} }"
                         x-init="if (open) $nextTick(() => $el.scrollIntoView({ block: 'start' }))"
                         @class(['rounded-xl border bg-slate-800 scroll-mt-4', 'border-indigo-500' => $editing === $news->uuid, 'border-slate-500' => $editing !== $news->uuid])>

                    {{-- Summary --}}
                    <div class="flex flex-wrap items-center gap-4 p-4">
                        <button type="button" @click="open = !open" class="flex min-w-0 flex-1 items-center gap-4 text-left focus-visible:outline-2 focus-visible:outline-indigo-500 rounded-md"
                                :aria-expanded="open" aria-controls="{{ $id }}-editor">
                            <div class="hidden h-16 w-28 shrink-0 overflow-hidden rounded-md border border-slate-600 bg-slate-900 sm:block">
                                @if($thumb)
                                    <img src="{{ $thumb }}" alt="" class="size-full object-cover" loading="lazy">
                                @else
                                    <div class="grid size-full place-items-center text-xs text-slate-500">No image</div>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-admin.ui.pill :tone="$statusTone">{{ $statusLabel }}</x-admin.ui.pill>
                                    <x-admin.ui.pill tone="indigo" :dot="false">{{ $typeLabels[$news->message_type->value] }}</x-admin.ui.pill>
                                    @if(! $isPopUp && $news->faction !== Faction::None)
                                        <x-admin.ui.pill :dot="false">{{ $factionLabels[$news->faction->value] }}</x-admin.ui.pill>
                                    @endif
                                    <span class="text-sm tabular-nums text-slate-400">{{ $formatRange($news) }}</span>
                                </div>
                                <h2 class="mt-1 truncate text-lg font-semibold text-white">{{ $news->title }}</h2>
                                <p class="truncate text-sm text-slate-400">{{ \Illuminate\Support\Str::limit($news->body, 160) }}</p>
                            </div>
                        </button>

                        <div class="flex items-center gap-1">
                            <x-admin.ui.button variant="ghost" size="sm" type="button" @click="open = !open">
                                <span x-text="open ? 'Close' : 'Edit'">Edit</span>
                            </x-admin.ui.button>
                            <form action="{{ route('gamenews.duplicate', ['news' => $news->uuid]) }}" method="post">
                                @csrf
                                <x-admin.ui.button variant="ghost" size="sm" title="Copy as a disabled draft">Duplicate</x-admin.ui.button>
                            </form>
                            <form action="{{ route('gamenews.post', ['news' => $news->uuid, 'status' => $filter === 'all' ? null : $filter]) }}" method="post"
                                  onsubmit="return confirm({{ Js::from('Delete the news "'.$news->title.'"? This can\'t be undone.') }})">
                                @csrf
                                <input type="hidden" name="{{ F::SUBMIT_METHOD }}" value="{{ HttpMethod::DELETE->value }}">
                                <x-admin.ui.button variant="ghost" size="sm" class="hover:bg-rose-500/15! hover:text-rose-300!">Delete</x-admin.ui.button>
                            </form>
                        </div>
                    </div>

                    {{-- Editor --}}
                    <div id="{{ $id }}-editor" x-show="open" x-cloak class="border-t border-slate-600 p-4 md:p-6">
                        <form action="{{ route('gamenews.post', ['news' => $news->uuid, 'status' => $filter === 'all' ? null : $filter]) }}" method="post"
                              x-data="{
                                  type: @js($news->message_type->value),
                                  redirect: @js($news->redirect_mode->value),
                                  title: @js($news->title),
                                  body: @js($news->body),
                                  popUpBg: @js($news->background_image ?: (array_key_first($images[F::POP_UP_BACKGROUND]) ?? '')),
                                  inGameBg: @js($news->in_game_news_background_image ?: (array_key_first($images[F::IN_GAME_BACKGROUND]) ?? '')),
                                  inGameThumb: @js($news->in_game_news_thumbnail ?: (array_key_first($images[F::IN_GAME_THUMBNAIL]) ?? '')),
                                  images: @js($images),
                                  get isPopUp() { return this.type === @js($popUp) },
                              }">
                            @csrf
                            <input type="hidden" name="{{ F::SUBMIT_METHOD }}" value="{{ HttpMethod::PUT->value }}">

                            <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                                <div class="flex flex-col gap-6">
                                    {{-- Content --}}
                                    <fieldset class="grid gap-4">
                                        <legend class="mb-3 text-lg font-semibold">Content</legend>

                                        <div class="flex flex-wrap gap-3">
                                            <label class="admin-option">
                                                <input type="checkbox" class="admin-check" name="{{ F::ENABLED }}" @checked($news->enabled)>
                                                Enabled: players see it between the dates below
                                            </label>
                                        </div>

                                        <div class="grid gap-3 sm:grid-cols-2">
                                            @foreach($typeLabels as $value => $label)
                                                <label class="admin-option">
                                                    <input type="radio" class="admin-check" name="{{ F::MESSSAGE_TYPE }}" value="{{ $value }}" x-model="type" @checked($news->message_type->value === $value)>
                                                    <span>
                                                        <span class="font-medium">{{ $label }}</span>
                                                        <span class="block text-xs text-slate-400">
                                                            {{ $value === $popUp ? 'Window that opens when the player logs in' : 'Entry in the news panel of the main menu' }}
                                                        </span>
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>

                                        <x-admin.ui.field label="Title" for="{{ $id }}-title">
                                            <input id="{{ $id }}-title" type="text" name="{{ F::TITLE }}" required maxlength="255" class="admin-field" x-model="title">
                                        </x-admin.ui.field>

                                        <x-admin.ui.field label="Text" for="{{ $id }}-body">
                                            <textarea id="{{ $id }}-body" name="{{ F::DESCRIPTION }}" required rows="6" class="admin-field" x-model="body"></textarea>
                                            <p class="mt-1 text-right text-xs text-slate-500"><span x-text="body.length"></span> characters</p>
                                        </x-admin.ui.field>
                                    </fieldset>

                                    {{-- Schedule and audience --}}
                                    <fieldset class="grid gap-4">
                                        <legend class="mb-3 text-lg font-semibold">Schedule and audience</legend>

                                        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                            <x-admin.ui.field label="First day" for="{{ $id }}-from">
                                                <input id="{{ $id }}-from" type="date" name="{{ F::FROM_DATE }}" required class="admin-field" value="{{ $news->from_date?->toDateString() }}">
                                            </x-admin.ui.field>
                                            <x-admin.ui.field label="Last day" for="{{ $id }}-to">
                                                <input id="{{ $id }}-to" type="date" name="{{ F::TO_DATE }}" required class="admin-field" value="{{ $news->to_date?->toDateString() }}">
                                            </x-admin.ui.field>
                                            <x-admin.ui.field label="Faction" for="{{ $id }}-faction" x-show="!isPopUp">
                                                <select id="{{ $id }}-faction" name="{{ F::FACTION }}" class="admin-field" :disabled="isPopUp">
                                                    @foreach(Faction::cases() as $faction)
                                                        <option value="{{ $faction->value }}" @selected($news->faction === $faction)>{{ $factionLabels[$faction->value] }}</option>
                                                    @endforeach
                                                </select>
                                            </x-admin.ui.field>
                                            <x-admin.ui.field label="Up to player level" for="{{ $id }}-level" hint="Empty for every level" x-show="!isPopUp">
                                                <input id="{{ $id }}-level" type="number" min="1" name="{{ F::MAX_PLAYER_LEVEL }}" class="admin-field" value="{{ $news->max_player_level }}" :disabled="isPopUp">
                                            </x-admin.ui.field>
                                            <x-admin.ui.field label="Show at most" for="{{ $id }}-times" hint="Times per player, empty for no limit" x-show="isPopUp">
                                                <input id="{{ $id }}-times" type="number" min="0" name="{{ F::DISPLAY_X_TIMES }}" class="admin-field" value="{{ $news->display_x_times }}" :disabled="!isPopUp">
                                            </x-admin.ui.field>
                                        </div>

                                        <div class="flex flex-wrap gap-3">
                                            <label class="admin-option">
                                                <input type="checkbox" class="admin-check" name="{{ F::COMPLETE_ONE_MATCH }}" @checked($news->one_match)>
                                                Only after the player finished one match
                                            </label>
                                            <label class="admin-option" x-show="isPopUp">
                                                <input type="checkbox" class="admin-check" name="{{ F::ONE_TIME_NEWS }}" @checked($news->one_time_news) :disabled="!isPopUp">
                                                Show only once
                                            </label>
                                            <label class="admin-option" x-show="isPopUp">
                                                <input type="checkbox" class="admin-check" name="{{ F::QUIT_GAME }}" @checked($news->should_quit_game) :disabled="!isPopUp">
                                                Close the game after reading
                                            </label>
                                        </div>
                                    </fieldset>

                                    {{-- Button --}}
                                    <fieldset class="grid gap-4" x-show="!isPopUp">
                                        <legend class="mb-3 text-lg font-semibold">Button</legend>

                                        <div class="grid gap-4 sm:grid-cols-3">
                                            <x-admin.ui.field label="What the button does" for="{{ $id }}-redirect">
                                                <select id="{{ $id }}-redirect" name="{{ F::REDIRECT_MODE }}" class="admin-field" x-model="redirect" :disabled="isPopUp">
                                                    @foreach(GameNewsRedirectMode::cases() as $mode)
                                                        <option value="{{ $mode->value }}" @selected($news->redirect_mode === $mode)>{{ $redirectLabels[$mode->value] }}</option>
                                                    @endforeach
                                                </select>
                                            </x-admin.ui.field>
                                            <x-admin.ui.field label="Store item" for="{{ $id }}-item" hint="Catalog item id" x-show="redirect === @js(GameNewsRedirectMode::Store->value)">
                                                <input id="{{ $id }}-item" type="text" name="{{ F::REDIRECT_ITEM }}" class="admin-field font-mono" value="{{ $news->redirect_item }}"
                                                       :disabled="isPopUp || redirect !== @js(GameNewsRedirectMode::Store->value)">
                                            </x-admin.ui.field>
                                            <x-admin.ui.field label="Website" for="{{ $id }}-url" class="sm:col-span-2" x-show="redirect === @js(GameNewsRedirectMode::WebsiteLink->value)">
                                                <input id="{{ $id }}-url" type="url" name="{{ F::REDIRECT_URL }}" class="admin-field" placeholder="https://" value="{{ $news->redirect_url }}"
                                                       :disabled="isPopUp || redirect !== @js(GameNewsRedirectMode::WebsiteLink->value)">
                                            </x-admin.ui.field>
                                        </div>
                                    </fieldset>
                                </div>

                                {{-- Images --}}
                                <fieldset class="flex flex-col gap-4">
                                    <legend class="mb-3 text-lg font-semibold">Images</legend>

                                    @foreach([
                                        [F::POP_UP_BACKGROUND, 'Pop-up background', 'popUpBg', 'isPopUp', 'aspect-video'],
                                        [F::IN_GAME_BACKGROUND, 'News background', 'inGameBg', '!isPopUp', 'aspect-video'],
                                        [F::IN_GAME_THUMBNAIL, 'News thumbnail', 'inGameThumb', '!isPopUp', 'aspect-[16/7]'],
                                    ] as [$field, $label, $model, $visible, $aspect])
                                        <div x-show="{{ $visible }}" class="rounded-lg border border-slate-600 bg-slate-900/50 p-3">
                                            <x-admin.ui.field :label="$label" for="{{ $id }}-{{ $field }}">
                                                <select id="{{ $id }}-{{ $field }}" name="{{ $field }}" class="admin-field" x-model="{{ $model }}" :disabled="!({{ $visible }})">
                                                    @if(empty($images[$field]))
                                                        <option value="">No images uploaded</option>
                                                    @endif
                                                    @foreach($images[$field] as $name => $url)
                                                        <option value="{{ $name }}">{{ $name }}</option>
                                                    @endforeach
                                                </select>
                                            </x-admin.ui.field>
                                            <div class="mt-3 {{ $aspect }} overflow-hidden rounded-md border border-slate-700 bg-slate-950">
                                                <template x-if="images[@js($field)][{{ $model }}]">
                                                    <img :src="images[@js($field)][{{ $model }}]" alt="" class="size-full object-cover">
                                                </template>
                                                <template x-if="!images[@js($field)][{{ $model }}]">
                                                    <div class="grid size-full place-items-center text-sm text-slate-500">No preview</div>
                                                </template>
                                            </div>
                                        </div>
                                    @endforeach

                                    <p class="text-xs text-slate-500">
                                        Images come from the <span class="font-mono">news/banners</span> folders of the public storage.
                                    </p>
                                </fieldset>
                            </div>

                            <div class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-slate-700 pt-4">
                                <span class="font-mono text-xs text-slate-500">{{ $news->uuid }}</span>
                                <div class="flex gap-2">
                                    <x-admin.ui.button type="button" @click="open = false">Close</x-admin.ui.button>
                                    <x-admin.ui.button variant="primary">Save</x-admin.ui.button>
                                </div>
                            </div>
                        </form>
                    </div>
                </article>
            @empty
                <x-admin.ui.section class="text-center text-slate-400">
                    @if($filter === 'all')
                        No news yet. Create one with <span class="text-white">New news</span>.
                    @else
                        No {{ strtolower($statusLabels[$filter][0]) }} news.
                    @endif
                </x-admin.ui.section>
            @endforelse
        </div>
    </div>
</x-layouts.admin>
