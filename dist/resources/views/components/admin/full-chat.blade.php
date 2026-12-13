@php
    /** @var array $lines */
@endphp

@if($lines === [])
    <div class="text-slate-400">No chat stored for this match.</div>
@else
    <div class="flex flex-col gap-1 min-w-[min(48rem,90vw)] max-h-[70vh] overflow-y-auto pr-2">
        @foreach($lines as $line)
            <div @class([
                'flex items-start gap-3 rounded-md px-2 py-1',
                'bg-red-900/60 ring-2 ring-red-500' => $isFlagged($line),
                'bg-slate-700/40' => !$isFlagged($line) && $line['blocked'],
            ])>
                <span class="shrink-0 w-20 text-sm tabular-nums text-slate-400" title="{{ $line['time']?->toDateTimeString() }}">
                    {{ $line['time']?->format('H:i:s') }}
                </span>
                <span class="shrink-0 w-44 flex items-center gap-2 truncate">
                    @if($line['user']?->avatar_small)
                        <img src="{{ $line['user']->avatar_small }}" alt="" class="size-5 rounded-sm">
                    @endif
                    @if($line['user'] !== null)
                        <a href="{{ route('user.details', ['user' => $line['user']->id]) }}" target="_blank" class="truncate font-semibold hover:underline">
                            {{ $line['user']->last_known_username ?? $line['user']->id }}
                        </a>
                    @else
                        <span class="truncate text-slate-400">{{ $line['userId'] ?? 'unknown' }}</span>
                    @endif
                </span>
                <span class="grow whitespace-pre-wrap break-words">{{ $line['message'] }}</span>
                @if($line['blocked'])
                    <span class="shrink-0 rounded-md px-2 text-xs bg-red-600 text-white">{{ ($line['blockReason'] ?? null) === 'muted' ? 'muted' : 'blocked' }}</span>
                @endif
            </div>
        @endforeach
    </div>
@endif
