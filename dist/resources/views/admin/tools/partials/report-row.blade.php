@php
    use App\Enums\Game\PlayerReportReason;

    /** @var \App\Models\Game\Moderation\PlayerReport $report */
    /** @var bool $showReported */
    $isSelected = $selected?->id === $report->id;
@endphp

{{-- One report in the Reports list; opens the side panel --}}
<li>
    <a href="{{ $url(['report' => $report->id]) }}#report-detail"
       @class([
           'grid gap-x-4 gap-y-1 rounded-lg px-3 py-2.5 transition-colors md:grid-cols-[9rem_minmax(0,14rem)_minmax(0,1fr)_auto] md:items-center',
           'bg-indigo-600/20 ring-1 ring-indigo-500' => $isSelected,
           'hover:bg-slate-700/60' => ! $isSelected,
       ])>
        <span class="text-sm tabular-nums text-slate-400" title="{{ $report->created_at?->diffForHumans() }}">{{ $report->created_at?->format('Y-m-d H:i') }}</span>
        <span class="min-w-0 truncate text-sm">
            @if($showReported)
                <span class="font-semibold text-white">{{ $report->reportedUser?->last_known_username ?? $report->reported_user_id }}</span>
                <span class="text-slate-400">by {{ $report->reportingUser?->last_known_username ?? 'unknown' }}</span>
            @else
                <span class="text-slate-400">by</span> {{ $report->reportingUser?->last_known_username ?? 'unknown' }}
            @endif
        </span>
        <span class="min-w-0">
            <span class="font-medium">{{ PlayerReportReason::labelFor($report->reason) }}</span>
            @if(filled($report->details))
                <span class="block truncate text-sm text-slate-400">{{ $report->details }}</span>
            @endif
        </span>
        <span class="md:text-right">
            @if($report->handled)
                <x-admin.ui.pill tone="green" title="{{ $report->consequences }}">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::before($report->consequences ?? 'Handled', ':'), 28) }}</x-admin.ui.pill>
            @else
                <x-admin.ui.pill tone="amber">Open</x-admin.ui.pill>
            @endif
        </span>
    </a>
</li>
