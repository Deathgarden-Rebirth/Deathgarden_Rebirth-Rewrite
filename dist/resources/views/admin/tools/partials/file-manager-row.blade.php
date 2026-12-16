@php
    $field = 'h-10 w-full rounded-md border border-slate-600 bg-slate-800 px-3 text-sm text-white placeholder:text-slate-500 focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 disabled:opacity-50';
@endphp
<div class="file-row rounded-lg border border-slate-600 bg-slate-900/50 p-3">
    @if ($modFields)
        <div class="mb-3 grid gap-3 md:grid-cols-[minmax(0,16rem)_minmax(0,1fr)]">
            <label class="block">
                <span class="mb-1 block text-sm text-slate-400">Mod name</span>
                <input type="text" name="game_mod_name[]" maxlength="128" class="{{ $field }}">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm text-slate-400">Description</span>
                <input type="text" name="game_mod_description[]" maxlength="255" class="{{ $field }}">
            </label>
        </div>
    @endif

    <div class="grid gap-3 md:grid-cols-[minmax(0,18rem)_minmax(0,1fr)_9rem_auto] md:items-end">
        <div>
            <span class="mb-1 block text-sm text-slate-400">File</span>
            <label class="flex h-10 cursor-pointer items-center gap-2 rounded-md border border-dashed border-slate-500 bg-slate-800 px-3 text-sm text-slate-300 hover:border-indigo-400 hover:text-white focus-within:border-indigo-500 focus-within:ring-1 focus-within:ring-indigo-500 has-disabled:cursor-not-allowed has-disabled:opacity-50">
                <x-icons.file-manager class="size-4 shrink-0 text-slate-400" />
                <span data-file-label class="truncate">{{ $modFields ? 'Choose a file…' : 'Choose files…' }}</span>
                <input type="file" name="files[]" required class="sr-only" @if (! $modFields) multiple @endif>
            </label>
        </div>

        <label class="block">
            <span class="mb-1 block text-sm text-slate-400">Path in the game folder</span>
            <input type="text" name="game_path[]" required class="{{ $field }} font-mono" placeholder="./TheExit/Content/Paks/…">
        </label>

        <label class="block">
            <span class="mb-1 block text-sm text-slate-400">Launcher action</span>
            <select name="file_action[]" class="{{ $field }}">
                <option value="1" selected>Install</option>
                <option value="0">Remove</option>
            </select>
        </label>

        @if ($removable)
            <button type="button" data-remove-row aria-label="Remove from this upload" title="Remove from this upload"
                class="grid size-10 place-items-center rounded-md text-slate-400 hover:bg-slate-700 hover:text-white focus-visible:outline-2 focus-visible:outline-indigo-500 disabled:opacity-50">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" class="size-4" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        @else
            <span class="hidden md:block md:w-10"></span>
        @endif
    </div>
</div>
