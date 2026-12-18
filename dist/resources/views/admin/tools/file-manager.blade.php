@php
    use App\Enums\Launcher\FileAction;
    use App\Enums\Launcher\Patchline;
    use App\Models\Admin\Versioning\CurrentCatalogVersion;
    use App\Models\Admin\Versioning\CurrentContentVersion;
    use App\Models\Admin\Versioning\CurrentGameVersion;
    use Illuminate\Support\Number;

    /** @var \Illuminate\Database\Eloquent\Collection<\App\Models\GameFile> $files */
    /** @var Patchline $patchline */

    $patchlineLabel = ucfirst(strtolower($patchline->name));
    $pageUrl = fn (Patchline $line, bool $additional) => url()->current().'?'.http_build_query(['patchline' => $line->value, 'additional_files' => (int) $additional]).'#files';
    $installedCount = $files->where('action', FileAction::ADD)->count();
    $columnCount = $showAdditionalFiles ? 6 : 5;

    $tab = 'rounded-md px-3 py-1.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-indigo-500';
    $tabActive = 'bg-indigo-600 text-white';
    $tabIdle = 'text-slate-300 hover:bg-slate-700 hover:text-white';
@endphp

@pushonce('head')
    @vite(['resources/js/admin/tools/file-manager.js'])
@endpushonce

<x-layouts.admin>
    <div class="container mx-auto px-2 pb-16">
        <header class="flex flex-wrap items-end justify-between gap-6 pt-8 pb-6">
            <div>
                <h1 class="text-3xl font-semibold">Game updates</h1>
                <p class="mt-1 text-slate-400">Versions the backend accepts, and the game files and mods the launcher installs.</p>
            </div>
        </header>

        @php
            $versionFields = [
                ['gameVersion', 'Game version', CurrentGameVersion::get()?->gameVersion, 'Matchmaking only pairs players whose game sends this version.'],
                ['contentVersion', 'Content version', CurrentContentVersion::get()?->contentVersion, 'The game asks for its content version; only this one gets the catalog version back.'],
                ['catalogVersion', 'Catalog version', CurrentCatalogVersion::get()?->catalogVersion, 'The catalog is only served under this version. Raise it after changing catalog.json.'],
            ];
        @endphp

        <section id="versions" class="mb-8 scroll-mt-4 rounded-xl border border-slate-500 bg-slate-800 p-4 md:p-6"
                 x-data="{ editing: {{ $errors->hasAny(['gameVersion', 'contentVersion', 'catalogVersion']) ? 'true' : 'false' }} }">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="headline">Versions</h2>
                    <p class="mt-3 text-sm text-slate-400">
                        Change these together with a pak update: a game on another version can't matchmake or load the store.
                    </p>
                </div>
                <x-admin.ui.button type="button" x-show="!editing" @click="editing = true">Edit versions</x-admin.ui.button>
            </div>

            <dl class="mt-4 grid gap-3 md:grid-cols-3" x-show="!editing">
                @foreach ($versionFields as [$name, $label, $value, $hint])
                    <x-admin.ui.stat :label="$label" :hint="$hint">
                        <span class="font-mono text-lg break-all">{{ $value ?? 'not set' }}</span>
                    </x-admin.ui.stat>
                @endforeach
            </dl>

            <form action="{{ route('versioning.save') }}" method="post" class="mt-4" x-show="editing" x-cloak>
                @csrf
                <div class="grid gap-3 md:grid-cols-3">
                    @foreach ($versionFields as [$name, $label, $value, $hint])
                        <x-admin.ui.field :label="$label" :for="$name" :hint="$hint" :error="$name" class="rounded-lg border border-slate-600 bg-slate-900/50 p-3">
                            <input id="{{ $name }}" name="{{ $name }}" type="text" required class="admin-field font-mono" value="{{ old($name, $value) }}">
                        </x-admin.ui.field>
                    @endforeach
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <x-admin.ui.button type="button" @click="editing = false">Cancel</x-admin.ui.button>
                    <x-admin.ui.button variant="primary">Save versions</x-admin.ui.button>
                </div>
            </form>
        </section>

        <div id="files" class="mb-4 flex flex-wrap items-end justify-between gap-4 scroll-mt-4">
            <div>
                <h2 class="text-2xl font-semibold">Paks and mods</h2>
                <p class="mt-1 text-sm text-slate-400">What the launcher installs on players' PCs, per patchline.</p>
            </div>
            <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
                <nav class="flex items-center gap-3" aria-label="Patchline">
                    <span class="text-sm text-slate-400">Patchline</span>
                    <div class="inline-flex rounded-lg border border-slate-600 bg-slate-900/60 p-1">
                        @foreach (Patchline::cases() as $line)
                            <a href="{{ $pageUrl($line, $showAdditionalFiles) }}" @class([$tab, $line === $patchline ? $tabActive : $tabIdle])
                                @if ($line === $patchline) aria-current="page" @endif>
                                {{ ucfirst(strtolower($line->name)) }}
                            </a>
                        @endforeach
                    </div>
                </nav>

                <nav class="inline-flex rounded-lg border border-slate-600 bg-slate-900/60 p-1" aria-label="File set">
                    <a href="{{ $pageUrl($patchline, false) }}" @class([$tab, ! $showAdditionalFiles ? $tabActive : $tabIdle])
                        @if (! $showAdditionalFiles) aria-current="page" @endif>Game files</a>
                    <a href="{{ $pageUrl($patchline, true) }}" @class([$tab, $showAdditionalFiles ? $tabActive : $tabIdle])
                        @if ($showAdditionalFiles) aria-current="page" @endif>Additional mods</a>
                </nav>
            </div>
        </div>

        <section class="rounded-xl border border-slate-500 bg-slate-800 p-4 md:p-6">
            <h2 class="headline">{{ $showAdditionalFiles ? 'Upload a mod to' : 'Upload to' }} {{ $patchlineLabel }}</h2>
            <p class="mt-3 text-sm text-slate-400">
                Uploading a file with an existing name replaces it, and launchers swap out the old version.
                @if (! $showAdditionalFiles)
                    A folder laid out like the game folder (with Engine or TheExit inside) fills in every path for you.
                @endif
            </p>

            <form id="fileUploadForm" action="{{ route('file-manager.store') }}" method="POST" class="mt-5" autocomplete="off"
                data-start-url="{{ route('file-manager.uploads.start') }}"
                data-chunk-url="{{ route('file-manager.uploads.chunk', ['upload' => '__UPLOAD__']) }}">
                <input type="hidden" name="patchline" value="{{ $patchline->value }}">
                <input type="hidden" name="is_additional" value="{{ (int) $showAdditionalFiles }}">
                @csrf

                <div id="fileInputsContainer" class="space-y-3">
                    @include('admin.tools.partials.file-manager-row', ['modFields' => $showAdditionalFiles, 'removable' => false])
                </div>

                <p id="fileNotice" class="hidden mt-4 text-sm text-amber-400" role="status"></p>
                <div id="uploadProgress" class="hidden mt-4" aria-live="polite"></div>

                <div class="mt-5 flex flex-wrap items-center justify-end gap-3">
                    @if (! $showAdditionalFiles)
                        <x-inputs.button type="button" id="addFolderButton" title="Add every file in a folder">
                            Add a folder
                        </x-inputs.button>
                        <input type="file" id="folderInput" webkitdirectory multiple class="hidden" aria-hidden="true" tabindex="-1">
                        <x-inputs.button type="button" id="addFileInput">
                            Add another file
                        </x-inputs.button>
                    @endif
                    <x-inputs.button class="save" id="uploadSubmit">
                        Upload and publish
                    </x-inputs.button>
                </div>
            </form>

            @if (! $showAdditionalFiles)
                <template id="fileRowTemplate">
                    @include('admin.tools.partials.file-manager-row', ['modFields' => false, 'removable' => true])
                </template>
            @endif
        </section>

        <section class="mt-8 rounded-xl border border-slate-500 bg-slate-800 p-4 md:p-6">
            <h2 class="headline">{{ $showAdditionalFiles ? 'Mods' : 'Files' }} on {{ $patchlineLabel }}</h2>
            <p class="mt-3 text-sm text-slate-400">
                {{ $files->count() }} {{ Str::plural('file', $files->count()) }}: {{ $installedCount }} installed and {{ $files->count() - $installedCount }} removed by the launcher.
            </p>

            <div class="mt-4 overflow-x-auto rounded-lg border border-slate-700">
                <table class="text-left [&_td]:border-x-0!">
                    <thead>
                        <tr>
                            <th class="w-px whitespace-nowrap">Status</th>
                            @if ($showAdditionalFiles)
                                <th class="min-w-48">Mod</th>
                            @endif
                            <th class="w-full min-w-80">File</th>
                            <th class="w-px whitespace-nowrap text-right">Size</th>
                            <th class="w-px whitespace-nowrap">Updated</th>
                            <th class="w-px whitespace-nowrap text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($files as $file)
                            @php
                                $installed = $file->action === FileAction::ADD;
                                $history = $file->children ?? collect();
                            @endphp
                            <tr @class(['align-top', 'text-slate-400!' => ! $installed])>
                                <td>
                                    @if ($installed)
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-green-500/15 px-2.5 py-0.5 text-sm font-medium text-green-400">
                                            <span class="size-1.5 rounded-full bg-green-400"></span>Install
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-rose-500/15 px-2.5 py-0.5 text-sm font-medium text-rose-300">
                                            <span class="size-1.5 rounded-full bg-rose-400"></span>Remove
                                        </span>
                                    @endif
                                </td>
                                @if ($showAdditionalFiles)
                                    <td class="max-w-64">
                                        <div @class(['font-medium', 'text-white' => $installed])>{{ $file->name }}</div>
                                        <div class="text-sm text-slate-400">{{ $file->description }}</div>
                                    </td>
                                @endif
                                <td>
                                    <div @class(['font-medium break-all', 'text-white' => $installed])>{{ $file->filename }}</div>
                                    <div class="font-mono text-xs text-slate-500 break-all">{{ $file->game_path }}</div>
                                    <div class="mt-1">
                                        @include('admin.tools.partials.file-manager-hash', ['hash' => $file->hash])
                                    </div>
                                    @if ($history->isNotEmpty())
                                        <button type="button" class="history-toggle mt-1 inline-flex items-center gap-1 rounded text-sm text-indigo-300 hover:text-indigo-200 focus-visible:outline-2 focus-visible:outline-indigo-500"
                                            aria-expanded="false" aria-controls="history-{{ $file->id }}">
                                            {{ $history->count() }} earlier {{ Str::plural('version', $history->count()) }}
                                            <x-icons.chevron class="size-4 transition-transform" />
                                        </button>
                                    @endif
                                </td>
                                <td data-numeric>
                                    @if ($file->fileExists())
                                        {{ Number::fileSize($file->getFileSize(), precision: 1) }}
                                    @else
                                        <span class="text-amber-400" title="Not found on the server, so launchers can't download it">Missing</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap tabular-nums" title="{{ $file->updated_at?->diffForHumans() }}">
                                    {{ $file->updated_at?->format('Y-m-d') }}
                                    <div class="text-sm text-slate-500">{{ $file->updated_at?->format('H:i') }}</div>
                                </td>
                                <td class="whitespace-nowrap">
                                    @php
                                        $switchLabel = $installed
                                            ? 'Mark for removal: launchers delete it from players\' PCs'
                                            : 'Mark for install: launchers download it again';
                                        $iconButton = 'grid size-9 place-items-center rounded-md text-slate-400 transition-colors focus-visible:outline-2';
                                    @endphp
                                    <div class="flex items-center justify-end gap-1">
                                        <form action="{{ route('file-manager.update', ['file_manager' => $file->id]) }}" method="POST">
                                            @method('PUT')
                                            @csrf
                                            <button class="{{ $iconButton }} hover:bg-indigo-500/15 hover:text-indigo-300 focus-visible:outline-indigo-500"
                                                title="{{ $switchLabel }}" aria-label="{{ $switchLabel }}">
                                                <x-icons.arrow-left-right class="size-5" />
                                            </button>
                                        </form>
                                        <form action="{{ route('file-manager.destroy', ['file_manager' => $file->getTopParent()->id]) }}" method="POST">
                                            @method('DELETE')
                                            @csrf
                                            <button class="{{ $iconButton }} hover:bg-rose-500/15 hover:text-rose-300 focus-visible:outline-rose-500"
                                                title="Delete from the server" aria-label="Delete {{ $file->filename }} from the server"
                                                onclick="return confirm({{ Js::from('Delete '.$file->filename.' and all its earlier versions from the server?'."\n\n".'This can\'t be undone, and launchers won\'t remove it from players\' PCs.') }})">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                </svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>

                            @if ($history->isNotEmpty())
                                <tr id="history-{{ $file->id }}" class="hidden hover:bg-slate-800!">
                                    <td colspan="{{ $columnCount }}" class="bg-slate-900/50 px-4! py-3!">
                                        <h3 class="mb-2 text-sm font-medium text-slate-300">Earlier versions</h3>
                                        <p class="mb-3 text-sm text-slate-500">Launchers replace any of these with the current file.</p>
                                        <ol class="space-y-1.5">
                                            @foreach ($history as $child)
                                                <li class="flex flex-wrap items-baseline gap-x-6 gap-y-1 text-sm">
                                                    <span class="w-36 shrink-0 tabular-nums text-slate-400">{{ $child->created_at?->format('Y-m-d H:i') }}</span>
                                                    @include('admin.tools.partials.file-manager-hash', ['hash' => $child->hash])
                                                    @if ($showAdditionalFiles && $child->description)
                                                        <span class="text-slate-400">{{ $child->description }}</span>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ol>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="{{ $columnCount }}" class="py-10! text-center text-slate-400">
                                    Nothing on {{ $patchlineLabel }} yet. Upload {{ $showAdditionalFiles ? 'a mod' : 'a file' }} above to get started.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.admin>
