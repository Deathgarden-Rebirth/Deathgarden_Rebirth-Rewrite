@props([
    'preSelectedUsers' => [],
    'playerCount' => 0,
    'tags' => collect(),
])

@pushonce('head')
    @vite(['resources/js/admin/tools/mailer.js'])
@endpushonce

<x-layouts.admin>
    <div class="container mx-auto px-2 pb-16">
        <x-admin.ui.page-header title="Mailer" subtitle="Sends a message, with optional rewards, to the in-game inbox of the players you pick."/>

        <form action="{{ route('mailer.send') }}" method="post" id="mailer-form"
              data-player-count="{{ $playerCount }}"
              x-data="{
                  everyone: @js((bool) old('allUsers', false)),
                  title: @js(old('title', '')),
                  body: @js(old('body', '')),
                  tag: @js(old('tag', '')),
                  expireAt: @js(old('expireAt', '')),
                  rewards: 0,
                  countRewards() { this.rewards = this.$refs.rewards.querySelectorAll('.reward-item').length },
                  init() {
                      this.countRewards();
                      new MutationObserver(() => this.countRewards()).observe(this.$refs.rewards, { childList: true, subtree: true });
                  },
              }"
              class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
            @csrf

            <div class="flex min-w-0 flex-col gap-6">
                {{-- Recipients --}}
                <x-admin.ui.section title="Recipients">
                    <div class="mt-4 flex flex-col gap-4">
                        <div x-show="!everyone">
                            <label for="users" class="mb-1 block text-sm text-slate-400">Players (search by name, user ID or Steam ID)</label>
                            <x-admin.user-selector id="users" name="users[]" :prefillUsers="$preSelectedUsers" class="w-full"/>
                        </div>
                        <label class="admin-option w-fit">
                            <input type="checkbox" id="allUsers" name="allUsers" class="admin-check" x-model="everyone">
                            Send to every player ({{ number_format($playerCount) }})
                        </label>
                        <p x-show="everyone" x-cloak class="rounded-md border border-amber-500/50 bg-amber-500/10 p-3 text-sm text-amber-200">
                            Every player gets this message in their inbox. Double-check the text and rewards: sent messages can only be removed one player at a time.
                        </p>
                        @error('users') <p class="text-sm text-rose-400">{{ $message }}</p> @enderror
                    </div>
                </x-admin.ui.section>

                {{-- Message --}}
                <x-admin.ui.section title="Message">
                    <div class="mt-4 grid gap-4">
                        <x-admin.ui.field label="Title" for="title" error="title">
                            <input id="title" name="title" type="text" required class="admin-field" x-model="title">
                        </x-admin.ui.field>

                        <x-admin.ui.field label="Text" for="body" error="body">
                            <textarea id="body" name="body" rows="8" required class="admin-field" x-model="body"></textarea>
                            <p class="mt-1 text-right text-xs text-slate-500"><span x-text="body.length"></span> characters</p>
                        </x-admin.ui.field>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-admin.ui.field label="Tag" for="tag" error="tag" hint="Shown above the title in the inbox.">
                                <input id="tag" name="tag" type="text" required class="admin-field" list="mailer-tags" x-model="tag">
                                <datalist id="mailer-tags">
                                    @foreach($tags as $tag)
                                        <option value="{{ $tag }}"></option>
                                    @endforeach
                                </datalist>
                                @if($tags->isNotEmpty())
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        @foreach($tags->take(6) as $tag)
                                            <button type="button" class="rounded-md bg-slate-900/60 px-2 py-0.5 text-xs text-slate-300 hover:bg-slate-700 hover:text-white"
                                                    @click="tag = @js($tag)">{{ $tag }}</button>
                                        @endforeach
                                    </div>
                                @endif
                            </x-admin.ui.field>

                            <x-admin.ui.field label="Expires ({{ config('app.timezone') }})" for="expireAt" error="expireAt" hint="Empty: the message stays until the player deletes it.">
                                <input id="expireAt" name="expireAt" type="datetime-local" class="admin-field" x-model="expireAt">
                            </x-admin.ui.field>
                        </div>
                    </div>
                </x-admin.ui.section>

                {{-- Rewards --}}
                <x-admin.ui.section title="Rewards" description="Optional. Players claim them from the message.">
                    <div class="mt-4" x-ref="rewards">
                        <x-admin.tools.item-selector/>
                    </div>
                </x-admin.ui.section>
            </div>

            {{-- Preview and send --}}
            <aside class="flex flex-col gap-3 xl:sticky xl:top-4">
                <div class="text-sm text-slate-400">Preview</div>
                <div class="rounded-lg border border-slate-600 bg-linear-to-b from-zinc-900 to-black p-4 shadow-lg shadow-black/40">
                    <div class="flex items-center justify-between gap-2 text-xs uppercase tracking-wider text-amber-300">
                        <span x-text="tag || 'Tag'"></span>
                        <span class="normal-case tracking-normal text-zinc-500" x-show="expireAt" x-text="'Expires ' + expireAt.replace('T', ' ')"></span>
                    </div>
                    <h3 class="mt-2 break-words text-lg font-semibold uppercase tracking-wide text-zinc-100" x-text="title || 'Title'"></h3>
                    <p class="mt-2 max-h-80 overflow-y-auto whitespace-pre-line break-words text-sm text-zinc-300" x-text="body || 'The text of the message.'"></p>
                    <div class="mt-3 border-t border-zinc-700 pt-2 text-sm text-amber-200" x-show="rewards > 0">
                        <span x-text="rewards"></span> <span x-text="rewards === 1 ? 'reward' : 'rewards'"></span> to claim
                    </div>
                </div>
                <p class="text-xs text-slate-500">A sketch of the inbox, the game lays it out its own way.</p>

                <x-admin.ui.button variant="success" class="w-full">
                    <span x-text="everyone ? 'Send to every player' : 'Send'">Send</span>
                </x-admin.ui.button>
            </aside>
        </form>
    </div>
</x-layouts.admin>
