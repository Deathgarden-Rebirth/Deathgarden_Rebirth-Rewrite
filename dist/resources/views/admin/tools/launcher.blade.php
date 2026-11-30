@props([
    'launcherMessage' => null,
    'currentRelease' => null,
    'releases' => collect(),
])

@php
    use App\Models\Admin\LauncherMessage;
    use App\Models\Admin\LauncherRelease;
    use Illuminate\Support\Collection;

   /** @var ?LauncherMessage $launcherMessage */
   /** @var ?LauncherRelease $currentRelease */
   /** @var Collection<int, LauncherRelease> $releases */
@endphp

<x-layouts.admin>
    <div class="container mx-auto border bg-slate-800 border-slate-500 rounded-xl p-4 my-6">
        <h2 class="headline">Launcher Release</h2>

        <div class="mt-4 rounded-lg border border-slate-600 bg-slate-900/50 p-4">
            @if($currentRelease)
                <dl class="flex flex-wrap gap-x-10 gap-y-3">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-400">Current version</dt>
                        <dd class="text-2xl font-semibold text-white leading-tight">{{ $currentRelease->version }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-400">Channel</dt>
                        <dd @class(['font-semibold', 'text-green-400' => $currentRelease->isStable(), 'text-yellow-400' => ! $currentRelease->isStable()])>
                            {{ $currentRelease->channel }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-400">Builds</dt>
                        <dd class="text-white">{{ implode(', ', $currentRelease->frameworks()) }}</dd>
                    </div>
                    @if($currentRelease->builtAt)
                        <div>
                            <dt class="text-xs uppercase tracking-wide text-slate-400">Built</dt>
                            <dd class="text-white">{{ $currentRelease->builtAt->utc()->format('Y-m-d H:i') }} UTC</dd>
                        </div>
                    @endif
                </dl>
                @if($currentRelease->notes)
                    <p class="mt-3 text-slate-300">{{ $currentRelease->notes }}</p>
                @endif
            @else
                <p class="text-slate-300">No launcher release published yet. Players can't download the launcher until one is uploaded.</p>
            @endif
        </div>

        <form action="{{ route('launcher.release.upload') }}" method="post" enctype="multipart/form-data" class="mt-6">
            @csrf
            <label for="release" class="block font-semibold text-white">Upload update files</label>
            <p class="text-sm text-slate-400 mt-1 mb-3">
                Must contain <code class="text-slate-200">{{ LauncherRelease::MANIFEST_FILE_NAME }}</code>,
                <code class="text-slate-200">{{ LauncherRelease::SIGNATURE_FILE_NAME }}</code>
                and every exe the manifest lists. Each version can only be published once, and it goes live as soon as it is verified.
                Only the newest {{ LauncherRelease::MAX_RELEASES }} releases are kept.
            </p>

            <div class="flex flex-wrap items-center gap-3">
                <x-inputs.file-input
                    id="release"
                    name="release"
                    accept=".zip"
                    required
                    class="w-auto flex-1 min-w-64 max-w-xl rounded-md border border-slate-600 bg-slate-900/50 text-slate-300"
                />

                <x-inputs.button class="save">
                    Publish
                </x-inputs.button>
            </div>

            @error('release')
                <p class="text-red-400 mt-2">{{ $message }}</p>
            @enderror
        </form>

        @if($releases->isNotEmpty())
            <h3 class="font-semibold text-white mt-8 mb-3">Uploaded releases ({{ $releases->count() }}/{{ LauncherRelease::MAX_RELEASES }})</h3>
            <table>
                <thead>
                    <tr>
                        <th class="text-left">Version</th>
                        <th class="text-left">Channel</th>
                        <th class="text-left">Builds</th>
                        <th class="text-left">Built</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($releases as $release)
                        @php($isCurrent = $release->version === $currentRelease?->version)
                        <tr>
                            <td class="font-semibold">{{ $release->version }}</td>
                            <td @class(['text-yellow-400' => ! $release->isStable()])>{{ $release->channel }}</td>
                            <td>{{ implode(', ', $release->frameworks()) }}</td>
                            <td>{{ $release->builtAt?->utc()->format('Y-m-d H:i') ?? '-' }}</td>
                            <td class="text-right whitespace-nowrap">
                                @if($isCurrent)
                                    <span class="inline-block rounded-md bg-green-500/15 px-3 py-1 text-sm font-semibold text-green-400">Current</span>
                                @else
                                    <div class="inline-flex gap-2">
                                        <form action="{{ route('launcher.release.activate', $release->version) }}" method="post">
                                            @csrf
                                            <x-inputs.button>Make current</x-inputs.button>
                                        </form>
                                        <form action="{{ route('launcher.release.destroy', $release->version) }}" method="post">
                                            @csrf
                                            @method('DELETE')
                                            <x-inputs.button class="delete" onclick="return confirm('Delete launcher {{ $release->version }}? Its files are removed from the server.')">
                                                Delete
                                            </x-inputs.button>
                                        </form>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="container mx-auto border bg-slate-800 border-slate-500 rounded-xl p-4 my-6">
        <form action="{{ route('launcher.message.save') }}" method="post">
            @csrf
            <div class="flex flex-col gap-4">
                <label for="message" class="headline">
                    Message
                </label>

                <x-inputs.text
                        id="message"
                        name="message"
                        value="{{ $launcherMessage?->message }}"
                        required
                />

                <label for="url" class="headline mt-4">
                    Url
                </label>

                <x-inputs.text
                        id="url"
                        name="url"
                        value="{{ $launcherMessage?->url }}"
                />
            </div>

            <x-inputs.button class="save mt-8">
                Save
            </x-inputs.button>
        </form>
    </div>
</x-layouts.admin>
