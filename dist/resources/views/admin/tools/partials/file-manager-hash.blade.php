<button type="button" data-copy-hash="{{ $hash }}" title="Click to copy"
    class="inline-flex items-center gap-1.5 whitespace-nowrap rounded text-left font-mono text-xs text-slate-300 hover:text-white focus-visible:outline-2 focus-visible:outline-indigo-500">
    <span data-copy-label>{{ $hash }}</span>
    <x-icons.clipboard class="size-3.5 shrink-0 opacity-60" />
</button>
