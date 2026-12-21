@props([
    'label',
    'for' => null,
    'hint' => null,
    'error' => null,
])

{{-- Label, input (slot) and help text stacked --}}
<div {{ $attributes }}>
    <label @if($for) for="{{ $for }}" @endif class="mb-1 block text-sm text-slate-400">{{ $label }}</label>
    {{ $slot }}
    @if($hint)
        <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
    @endif
    @if($error)
        @error($error)
            <p class="mt-1 text-sm text-rose-400">{{ $message }}</p>
        @enderror
    @endif
</div>
