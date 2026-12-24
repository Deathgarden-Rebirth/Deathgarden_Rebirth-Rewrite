@php
    use App\Enums\Game\GameEventType;
    use App\Models\Game\Events\GameEvent;

    /** @var \Illuminate\Support\Collection<int, GameEvent> $events */

    $phases = [
        'draft' => ['slate', 'Draft'],
        'playtest' => ['purple', 'Playtest'],
        'scheduled' => ['sky', 'Scheduled'],
        'live' => ['green', 'Live'],
        'claiming' => ['amber', 'Over, claims open'],
        'ended' => ['slate', 'Ended'],
    ];
@endphp

<x-layouts.admin>
    <div class="container mx-auto px-2 pb-16">
        <x-admin.ui.page-header title="Events"
                                subtitle="Event passes and challenge tracks of the Events screen in the game: rewards, dates and texts."/>

        <x-admin.ui.section title="New event" class="mb-6">
            <form method="post" action="{{ route('game-events.store') }}" class="mt-4 flex flex-wrap items-end gap-4">
                @csrf
                <x-admin.ui.field label="Name (English)" for="name" error="name" class="min-w-64 flex-1">
                    <input id="name" name="name" class="admin-field" maxlength="60" required value="{{ old('name') }}">
                </x-admin.ui.field>
                <x-admin.ui.field label="Rewards are unlocked by" for="type" error="type" class="min-w-64">
                    <select id="type" name="type" class="admin-field">
                        <option value="{{ GameEventType::Xp->value }}">XP from matches (event pass)</option>
                        <option value="{{ GameEventType::Challenges->value }}" @selected(old('type') === GameEventType::Challenges->value)>Completed challenges</option>
                    </select>
                </x-admin.ui.field>
                <x-admin.ui.button variant="primary">Create draft</x-admin.ui.button>
            </form>
        </x-admin.ui.section>

        <x-admin.ui.section title="All events">
            @if($events->isEmpty())
                <p class="mt-4 text-slate-400">There are no events yet.</p>
            @else
                <div class="mt-4 divide-y divide-slate-700">
                    @foreach($events as $event)
                        @php [$tone, $label] = $phases[$event->phase()]; @endphp
                        <div class="flex flex-wrap items-center justify-between gap-4 py-4">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('game-events.edit', $event) }}" class="text-lg font-semibold text-white hover:underline">{{ $event->displayName() }}</a>
                                    <x-admin.ui.pill :tone="$tone">{{ $label }}</x-admin.ui.pill>
                                </div>
                                <p class="mt-1 text-sm text-slate-400">
                                    {{ $event->type->label() }}, {{ $event->tiers_count }} rewards on {{ $event->pages_count }} {{ Str::plural('page', $event->pages_count) }}{{ $event->type === GameEventType::Challenges ? ", $event->challenges_count challenges" : '' }}.
                                    @if($event->starts_at && $event->ends_at)
                                        {{ $event->starts_at->format('j M Y, H:i') }} to {{ $event->ends_at->format('j M Y, H:i') }}.
                                    @else
                                        No dates yet.
                                    @endif
                                    @if($event->claims_count > 0)
                                        {{ number_format($event->claims_count) }} rewards claimed.
                                    @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <form method="post" action="{{ route('game-events.duplicate', $event) }}">
                                    @csrf
                                    <x-admin.ui.button size="sm" variant="ghost">Copy</x-admin.ui.button>
                                </form>
                                <x-admin.ui.button size="sm" :href="route('game-events.edit', $event)">Open</x-admin.ui.button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-admin.ui.section>
    </div>
</x-layouts.admin>
