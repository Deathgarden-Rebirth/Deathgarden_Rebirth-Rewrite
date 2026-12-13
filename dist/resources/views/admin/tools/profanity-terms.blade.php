@php
    use App\Http\Controllers\Web\Admin\Tools\ChatMessageController;
    use App\Http\Controllers\Web\Admin\Tools\ProfanityTermsController;
    use App\Models\Admin\BadChatMessage;
    use App\Models\Admin\ProfanityTerm;
    use App\Services\Moderation\ProfanityCategory;

    /** @var \Illuminate\Pagination\LengthAwarePaginator|ProfanityTerm[] $terms */
    /** @var \Illuminate\Support\Collection $counts */
    /** @var string $search */
    /** @var ?string $language */
    /** @var ?ProfanityCategory $category */
    /** @var ?string $status */
    /** @var string $test */
    /** @var ?array{variants: array<string, string>, result: \App\Services\Moderation\ProfanityResult, name: string} $testResult */

    $route = route(ProfanityTermsController::class);
    $input = 'rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-2';
    $card = 'bg-slate-300 dark:bg-slate-800 border dark:border-slate-500 rounded-xl p-4';
    $categories = ProfanityCategory::cases();
    $languageName = fn (string $code) => ProfanityTerm::LANGUAGES[$code] ?? (['sv' => 'Swedish', 'ja' => 'Japanese', 'ko' => 'Korean', 'ar' => 'Arabic'][$code] ?? $code);
    $collisionTitle = fn (\App\Services\Moderation\ProfanityCollision $collision) => collect($collision->wordsByLanguage())
        ->map(fn ($words, $code) => $languageName($code).': '.implode(', ', array_slice($words, 0, 10)))
        ->push(count($collision->sentences) > 0 ? count($collision->sentences).' sample sentences' : null)
        ->filter()
        ->implode("\n");
@endphp

<x-layouts.admin>
    <div class="w-full p-2 md:px-16 bg-inherit">
        <div class="container mx-auto flex flex-col gap-6 my-6">
            <div class="flex flex-wrap items-baseline justify-between gap-4">
                <span class="headline">Profanity Terms</span>
                <a href="{{ route(ChatMessageController::class) }}" class="text-sm underline text-slate-400 hover:text-white">
                    Back to the Chat Profanity Alarm
                </a>
            </div>

            @if($errors->any())
                <div class="rounded-md border border-red-600 bg-red-900/40 px-4 py-2">
                    @foreach($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            @if(session('profanity-collision'))
                @php
                    $warning = session('profanity-collision');
                    $warningCollision = \App\Services\Moderation\ProfanityCollision::fromArray($warning['collision']);
                @endphp
                <div class="rounded-xl border-2 border-orange-500 bg-orange-950/40 p-4 flex flex-col gap-3">
                    <span class="text-lg font-semibold">
                        Not saved: <span class="font-mono">"{{ $warning['term'] }}"</span> would also block normal chat
                    </span>
                    <span class="text-sm text-slate-300">
                        Every message is checked against every language, so a word that is harmless in one language gets blocked there too.
                    </span>

                    @if($warningCollision->words !== [])
                        <div class="flex flex-col gap-1">
                            <span class="text-sm text-slate-400">Common words it matches:</span>
                            @foreach($warningCollision->wordsByLanguage() as $code => $words)
                                <div>
                                    <span class="font-semibold">{{ $languageName($code) }}:</span>
                                    <span class="font-mono">{{ implode(', ', array_slice($words, 0, 25)) }}{{ count($words) > 25 ? ' ...' : '' }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if($warningCollision->sentences !== [])
                        <div class="flex flex-col gap-1">
                            <span class="text-sm text-slate-400">Sample chat it would block:</span>
                            @foreach(array_slice($warningCollision->sentences, 0, 10) as $sentence)
                                <div><span class="text-slate-400">{{ $sentence['language'] }}</span> <span class="font-mono">{{ $sentence['text'] }}</span></div>
                            @endforeach
                        </div>
                    @endif

                    <div class="flex flex-col gap-2">
                        <span class="text-sm text-slate-400">Add a phrase instead:</span>
                        <div class="flex flex-wrap gap-2">
                            @foreach($warning['suggestions'] as $suggestion)
                                <form method="post" action="{{ route('profanity-terms.store') }}">
                                    @csrf
                                    <input type="hidden" name="term" value="{{ $suggestion }}">
                                    <input type="hidden" name="category" value="{{ $warning['category'] }}">
                                    <input type="hidden" name="language" value="{{ $warning['language'] }}">
                                    <input type="hidden" name="notes" value="{{ $warning['notes'] }}">
                                    <x-inputs.button class="create text-sm! px-2 py-1">{{ $suggestion }}</x-inputs.button>
                                </form>
                            @endforeach
                        </div>
                    </div>

                    <form method="post" action="{{ $warning['action'] }}" class="flex flex-wrap items-center gap-3">
                        @csrf
                        <input type="hidden" name="term" value="{{ $warning['term'] }}">
                        <input type="hidden" name="category" value="{{ $warning['category'] }}">
                        <input type="hidden" name="language" value="{{ $warning['language'] }}">
                        <input type="hidden" name="notes" value="{{ $warning['notes'] }}">
                        <input type="hidden" name="is_active" value="{{ $warning['is_active'] ? 1 : 0 }}">
                        <input type="hidden" name="allow_collision" value="1">
                        <label class="flex items-center gap-2">
                            <x-inputs.checkbox required/>
                            I know this blocks the words above
                        </label>
                        <x-inputs.button class="delete">Save anyway</x-inputs.button>
                        <a href="{{ $route }}" class="rounded-md border border-slate-500 px-4 py-2">Cancel</a>
                    </form>
                </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <form method="get" action="{{ $route }}" class="{{ $card }} flex flex-col gap-3">
                    <span class="text-lg font-semibold">Test a message</span>
                    <span class="text-sm text-slate-500 dark:text-slate-400">
                        Runs the live filter. Slurs and insults are blocked, every language is checked.
                    </span>
                    <x-inputs.text-area name="test" rows="2" class="w-full! text-wrap!">{{ $test }}</x-inputs.text-area>
                    <div class="flex gap-3">
                        <button type="submit" class="rounded-md bg-blue-600 hover:bg-blue-500 text-white px-4 py-2">Test</button>
                    </div>

                    @if($testResult !== null)
                        @php $result = $testResult['result']; @endphp
                        <div class="flex flex-wrap items-center gap-2">
                            @if($result->blocked())
                                <span class="rounded-md px-2 py-0.5 bg-red-600 text-white">Blocked</span>
                            @else
                                <span class="rounded-md px-2 py-0.5 bg-green-700 text-white">Delivered</span>
                            @endif
                            <span class="text-sm text-slate-400">As a player name:</span>
                            <span class="font-mono">{{ $testResult['name'] }}</span>
                        </div>

                        @if($result->matches !== [])
                            <table>
                                <thead>
                                <tr>
                                    <th>Matched text</th>
                                    <th>Entry</th>
                                    <th>Category</th>
                                    <th>Language</th>
                                    <th>Common word?</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($result->matches as $index => $match)
                                    @php
                                        $matchCollision = $testResult['collisions'][$index] ?? null;
                                        $wordLanguages = $matchCollision?->languagesOfWord($match->text) ?? [];
                                    @endphp
                                    <tr>
                                        <td class="font-mono">{{ $match->text }}</td>
                                        <td class="font-mono">{{ $match->term }}</td>
                                        <td><span class="rounded-md px-2 py-0.5 {{ BadChatMessage::badgeClass($match->category) }}">{{ $match->category->label() }}</span></td>
                                        <td>{{ $match->language }}</td>
                                        <td class="text-sm">
                                            @if($wordLanguages !== [])
                                                <span class="rounded-md px-2 py-0.5 bg-orange-500 text-black">
                                                    "{{ $match->text }}" is a common word in {{ implode(', ', array_map($languageName, $wordLanguages)) }}
                                                </span>
                                            @elseif($matchCollision !== null && !$matchCollision->isEmpty())
                                                <span class="whitespace-pre-line text-orange-400" title="{{ $collisionTitle($matchCollision) }}">Entry collides with common words</span>
                                            @else
                                                <span class="text-slate-400">no</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        @endif

                        <details>
                            <summary class="cursor-pointer text-sm text-slate-400">Normalized forms</summary>
                            <div class="mt-2 flex flex-col gap-1 text-sm">
                                @foreach($testResult['variants'] as $label => $text)
                                    <div class="flex gap-3">
                                        <span class="w-64 shrink-0 text-slate-400">{{ $label }}</span>
                                        <span class="font-mono break-all">{{ $text }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </form>

                <form method="post" action="{{ route('profanity-terms.store') }}" class="{{ $card }} flex flex-col gap-3">
                    @csrf
                    <span class="text-lg font-semibold">Add an entry</span>
                    <span class="text-sm text-slate-500 dark:text-slate-400">
                        <span class="font-mono">word</span> matches the whole word, <span class="font-mono">word*</span> words starting with it,
                        <span class="font-mono">*word</span> words ending with it, <span class="font-mono">*word*</span> any word containing it.
                        Spaces make a phrase. Leetspeak, repeated and spaced out letters are handled automatically.
                        Allowlist entries stop matches inside them (e.g. <span class="font-mono">nigeria*</span>).
                    </span>
                    <input type="text" name="term" required maxlength="191" placeholder="Entry" value="{{ old('term') }}" class="{{ $input }}">
                    <div class="flex flex-wrap gap-3">
                        <select name="category" class="{{ $input }}">
                            @foreach($categories as $option)
                                <option value="{{ $option->value }}" @selected(old('category', 'insult') === $option->value)>{{ $option->label() }}{{ $option->blocks() ? ' (blocked)' : '' }}</option>
                            @endforeach
                        </select>
                        <select name="language" class="{{ $input }}">
                            @foreach(ProfanityTerm::LANGUAGES as $code => $label)
                                <option value="{{ $code }}" @selected(old('language', 'en') === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <input type="text" name="notes" maxlength="1000" placeholder="Notes (optional)" value="{{ old('notes') }}" class="{{ $input }}">
                    <div>
                        <x-inputs.button class="create">Add</x-inputs.button>
                    </div>
                </form>
            </div>

            <div class="{{ $card }} overflow-x-auto">
                <span class="text-lg font-semibold">Active entries per language</span>
                <table class="mt-2">
                    <thead>
                    <tr>
                        <th>Language</th>
                        @foreach($categories as $option)
                            <th>{{ $option->label() }}</th>
                        @endforeach
                    </tr>
                    </thead>
                    <tbody>
                    @foreach(ProfanityTerm::LANGUAGES as $code => $label)
                        <tr>
                            <td><a href="{{ $route }}?language={{ urlencode($code) }}" class="hover:underline">{{ $label }}</a></td>
                            @foreach($categories as $option)
                                <td data-numeric>{{ $counts->get($code)?->get($option->value) ?? 0 }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <form method="post" action="{{ route('profanity-terms.import') }}" class="flex flex-wrap items-center gap-3 mt-3"
                      onsubmit="return confirm('Import the word lists bundled with the backend?')">
                    @csrf
                    <x-inputs.button type="submit">Import bundled lists</x-inputs.button>
                    <label class="flex items-center gap-2 text-sm">
                        <x-inputs.checkbox name="overwrite" value="1"/>
                        Also reset the category of bundled entries and re-enable them
                    </label>
                </form>
            </div>

            <form method="get" action="{{ $route }}" class="flex flex-wrap items-end gap-3">
                <input type="search" name="search" value="{{ $search }}" placeholder="Entry or notes" class="{{ $input }} w-64">
                <select name="language" class="{{ $input }}">
                    <option value="">All languages</option>
                    @foreach(ProfanityTerm::LANGUAGES as $code => $label)
                        <option value="{{ $code }}" @selected($language === $code)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="category" class="{{ $input }}">
                    <option value="">All categories</option>
                    @foreach($categories as $option)
                        <option value="{{ $option->value }}" @selected($category === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
                <select name="status" class="{{ $input }}">
                    <option value="">Active and disabled</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Disabled</option>
                </select>
                <label class="flex items-center gap-2 py-2">
                    <x-inputs.checkbox name="colliding" value="1" :checked="$onlyColliding"/>
                    Show colliding terms
                </label>
                <button type="submit" class="rounded-md bg-blue-600 hover:bg-blue-500 text-white px-4 py-2">Filter</button>
                <a href="{{ $route }}" class="rounded-md border border-slate-500 px-4 py-2">Reset</a>
            </form>

            @if($terms->isEmpty())
                <div class="{{ $card }} text-center text-slate-400">
                    No entries. The filter uses the bundled lists until entries are imported.
                </div>
            @else
                <table>
                    <thead>
                    <tr>
                        <th>Entry</th>
                        <th>Category</th>
                        <th>Language</th>
                        <th>Source</th>
                        <th>Notes</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($terms as $term)
                        @php $termCollision = $collisions[$term->id] ?? null; @endphp
                        <tr @class(['opacity-50' => !$term->is_active])>
                            <td>
                                <span class="font-mono">{{ $term->term }}</span>
                                @if($termCollision !== null && !$termCollision->isEmpty())
                                    @if($term->allow_collision)
                                        <span class="ml-2 rounded-md px-2 py-0.5 text-xs bg-slate-600 text-white whitespace-pre-line" title="{{ $collisionTitle($termCollision) }}">
                                            known collision
                                        </span>
                                    @else
                                        <span class="ml-2 rounded-md px-2 py-0.5 text-xs bg-orange-500 text-black whitespace-pre-line" title="{{ $collisionTitle($termCollision) }}">
                                            collides: {{ implode(', ', array_keys($termCollision->wordsByLanguage()) ?: ['sample chat']) }}
                                        </span>
                                    @endif
                                @endif
                            </td>
                            <td>
                                <span class="rounded-md px-2 py-0.5 {{ $term->category === ProfanityCategory::Allow ? 'bg-green-700 text-white' : BadChatMessage::badgeClass($term->category) }}">
                                    {{ $term->category->label() }}
                                </span>
                            </td>
                            <td>{{ ProfanityTerm::LANGUAGES[$term->language] ?? $term->language }}</td>
                            <td class="text-sm text-slate-400">{{ $term->source }}</td>
                            <td class="text-sm">{{ $term->notes }}</td>
                            <td>
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-inputs.button type="button" class="text-sm! px-2 py-1" href="#edit-term-{{ $term->id }}" rel="modal:open">
                                        Edit
                                    </x-inputs.button>
                                    <form method="post" action="{{ route('profanity-terms.toggle', ['profanityTerm' => $term->id]) }}">
                                        @csrf
                                        <x-inputs.button class="text-sm! px-2 py-1">{{ $term->is_active ? 'Disable' : 'Enable' }}</x-inputs.button>
                                    </form>
                                    <form method="post" action="{{ route('profanity-terms.delete', ['profanityTerm' => $term->id]) }}"
                                          onsubmit="return confirm('Delete this entry? Bundled entries come back with the next import, disable them instead.')">
                                        @csrf
                                        <x-inputs.button class="delete text-sm! px-2 py-1">Delete</x-inputs.button>
                                    </form>
                                </div>

                                <div id="edit-term-{{ $term->id }}" class="modal">
                                    <form method="post" action="{{ route('profanity-terms.update', ['profanityTerm' => $term->id]) }}" class="flex flex-col gap-3">
                                        @csrf
                                        <span class="text-xl font-semibold">Edit entry</span>
                                        <input type="text" name="term" required maxlength="191" value="{{ $term->term }}" class="{{ $input }}">
                                        <div class="flex flex-wrap gap-3">
                                            <select name="category" class="{{ $input }}">
                                                @foreach($categories as $option)
                                                    <option value="{{ $option->value }}" @selected($term->category === $option)>{{ $option->label() }}</option>
                                                @endforeach
                                            </select>
                                            <select name="language" class="{{ $input }}">
                                                @foreach(ProfanityTerm::LANGUAGES as $code => $label)
                                                    <option value="{{ $code }}" @selected($term->language === $code)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <input type="text" name="notes" maxlength="1000" placeholder="Notes (optional)" value="{{ $term->notes }}" class="{{ $input }}">
                                        <label class="flex items-center gap-2">
                                            <input type="hidden" name="is_active" value="0">
                                            <x-inputs.checkbox name="is_active" value="1" :checked="$term->is_active"/>
                                            Active
                                        </label>
                                        <label class="flex items-center gap-2" title="Don't warn that this entry also blocks common words">
                                            <input type="hidden" name="allow_collision" value="0">
                                            <x-inputs.checkbox name="allow_collision" value="1" :checked="$term->allow_collision"/>
                                            Known collision (genuine slur/insult that is also a common word)
                                        </label>
                                        <div class="flex gap-4 justify-end">
                                            <x-inputs.button type="button" href="#close" rel="modal:close">Cancel</x-inputs.button>
                                            <x-inputs.button class="save">Save</x-inputs.button>
                                        </div>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif

            <div>
                {{ $terms->links() }}
            </div>
        </div>
    </div>
</x-layouts.admin>
