@php
    /** @var \App\Models\User\User $user */
@endphp

<x-layouts.web>
    <div class="container mx-auto py-8 2xl:px-48">
        <x-web.headline class="w-full">
            Career profile
        </x-web.headline>

        <div class="flex items-center gap-4 p-6 rounded-lg bg-gray-900 border border-gray-800">
            <div class="size-14 min-w-14 rounded-full bg-gray-800 ring-2 ring-gray-700 flex items-center justify-center" aria-hidden="true">
                <svg viewBox="0 0 24 24" class="size-7 text-gray-400" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="5" y="11" width="14" height="10" rx="2"></rect>
                    <path d="M8 11V8a4 4 0 0 1 8 0v3"></path>
                </svg>
            </div>
            <div>
                <p class="text-xl font-bold">This career profile is private.</p>
                <p class="mt-1 text-gray-300">The player hasn't agreed to share their career profile.</p>
            </div>
        </div>

        <p class="mt-6">
            <a href="{{ route('players.index') }}" class="weblink">Back to the player lookup</a>
        </p>
    </div>
</x-layouts.web>
