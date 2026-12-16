@props([
    'requiredFiles' => [],
    'mods' => [],
])

@php
    /** @var \App\Models\GameFile[] $requiredFiles */
    /** @var array{mod: \App\Models\GameFile, files: \App\Models\GameFile[]}[] $mods */
@endphp


<x-layouts.web>
    <div class="container flex flex-col justify-center items-center mx-auto py-8 2xl:px-48">
        <x-web.headline class="w-full">
            Deathgarden: Rebirth Launcher
        </x-web.headline>

        <x-web.text class="">
            The game launcher, available only for Windows, is essential for updating and playing
            Deathgarden: Rebirth.
        </x-web.text>
        <x-web.text>
            By downloading the launcher, you'll also be able to see how many players
            are online and in the queue, keeping you informed and ready to jump into the action.
            Please note that you'll still need to have Steam open to log in.
        </x-web.text>

        <img class="max-h-[600px] my-8 border rounded-md border-web-main" src="{{ asset('img/launcher_img.png') }}" alt="Deathgarden: Rebirth Launcher">

        <a href="{{ route('download.launcher') }}" target="_blank">
            <x-inputs.button type="button"
                             class="my-12 px-8! py-6! bg-web-main! hover:scale-110 transition-transform! border-web-main!">
            <span class="text-3xl font-semibold">
                Download for Windows
            </span>
            </x-inputs.button>
        </a>

        <x-web.accordeon
                headline="How to Set Up Deathgarden: Rebirth on Linux"
                class="w-full"
        >
            @if(count($requiredFiles) > 0)
                <x-web.text>
                    Follow these instructions to correctly modify and launch Deathgarden: Rebirth on your Linux system
                    using Steam.
                </x-web.text>

                <section class="mt-6 rounded-md border border-gray-800 bg-gray-950/60">
                    <header class="flex flex-col gap-3 border-b border-gray-800 px-4 py-3 md:flex-row md:items-center md:justify-between">
                        <div class="min-w-0">
                            <h3 class="text-2xl font-semibold">
                                Required Files
                                <span class="text-lg font-normal text-gray-400">({{ count($requiredFiles) }} {{ Str::plural('file', count($requiredFiles)) }})</span>
                            </h3>
                            <p class="text-lg text-gray-400">
                                Extract the zip into your DEATHGARDEN game folder, or place each file in the folder shown.
                            </p>
                        </div>
                        <a href="{{ route('download.required-files') }}"
                           class="inline-flex shrink-0 items-center justify-center gap-2 self-start rounded-sm border border-web-main bg-web-main px-4 py-2 font-semibold text-white transition hover:brightness-125 md:self-auto">
                            <x-icons.download class="size-5" />
                            Download all (.zip)
                        </a>
                    </header>

                    <ul class="divide-y divide-gray-800">
                        @foreach($requiredFiles as $file)
                            <li class="flex flex-col gap-2 px-4 py-3 transition-colors hover:bg-gray-900 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <p class="font-mono text-lg font-semibold break-all">{{ $file->filename }}</p>
                                    <p class="font-mono text-sm text-gray-400 break-all">{{ Str::beforeLast($file->game_path, '/') }}/</p>
                                </div>
                                <a href="{{ route('patch.file', ['hash' => $file->hash]) }}" target="_blank"
                                   class="inline-flex shrink-0 items-center justify-center gap-2 self-start rounded-sm border border-gray-600 px-4 py-1.5 font-semibold transition hover:border-web-main hover:bg-web-main/20 sm:self-auto">
                                    <x-icons.download class="size-5" />
                                    Download
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>

                @if(count($mods) > 0)
                    <section class="mt-6 mb-8">
                        <h3 class="text-2xl font-semibold">
                            Mods <span class="text-lg font-normal text-gray-400">(Optional)</span>
                        </h3>
                        <p class="text-lg text-gray-400">
                            Not needed to play. Download only the mods you want, together with their .sig file, into the folder shown.
                        </p>

                        <div class="mt-3 grid gap-3 md:grid-cols-2">
                            @foreach($mods as $mod)
                                <article class="flex flex-col rounded-md border border-gray-800 bg-gray-950/60 p-4 transition-colors hover:border-gray-600">
                                    <h4 class="text-xl font-semibold">{{ $mod['mod']->name ?? $mod['mod']->filename }}</h4>
                                    @if($mod['mod']->description)
                                        <p class="mt-1 text-lg text-gray-300">{{ $mod['mod']->description }}</p>
                                    @endif
                                    <p class="mt-2 font-mono text-sm text-gray-400 break-all">
                                        {{ Str::beforeLast($mod['mod']->game_path, '/') }}/
                                    </p>

                                    <div class="mt-auto flex flex-wrap gap-2 pt-3">
                                        @foreach($mod['files'] as $file)
                                            <a href="{{ route('patch.file', ['hash' => $file->hash]) }}" target="_blank"
                                               title="{{ $file->filename }}"
                                               class="inline-flex items-center gap-2 rounded-sm border border-gray-600 px-3 py-1 text-sm font-semibold transition hover:border-web-main hover:bg-web-main/20">
                                                <x-icons.download class="size-4" />
                                                .{{ Str::afterLast($file->filename, '.') }}
                                            </a>
                                        @endforeach
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif

                <x-web.headline class="mt-6 -mb-0.5">
                    Step 1: Add Deathgarden to Your Steam Library
                </x-web.headline>

                <x-web.text>
                    <ol class="list-decimal list-inside [li]:my-2">
                        <li>
                            <span class="font-bold">Check if Deathgarden: BLOODHARVEST is already in your Steam Library.</span>
                        </li>
                        <li>
                            If not, press <span class="font-bold">Win + R</span> on your keyboard (or use the Linux equivalent such as Alt+F2 to open a command runner).
                        </li>
                        <li>
                            Type in the following command and press <span class="font-bold">Enter:</span>
                            <span class="bg-slate-600 px-2 rounded-md font-semibold cursor-pointer inline-flex items-center justify-center gap-2"
                                  x-on:click="navigator.clipboard.writeText('steam://run/555440'); window.alert('Copied to Clipboard.');"
                            >
                                <x-icons.clipboard class="size-5 inline" />
                                <span class="text-nowrap">steam://run/555440</span>
                            </span>
                        </li>
                    </ol>
                </x-web.text>

                <x-web.headline class="mt-6 -mb-0.5">
                    Step 2: Delete the BattlEye Folder
                </x-web.headline>

                <x-web.text>
                    <ol class="list-decimal list-inside [li]:my-2">
                        <li>
                            Open your file explorer and navigate to the following path:<br>
                            <span class="bg-slate-600 px-2 rounded-md font-semibold">
                                /YourDrive/SteamLibrary/steamapps/common/DEATHGARDEN/TheExit/Binaries/Win64
                            </span>
                        </li>
                        <li>
                            Locate and <span class="font-bold">delete</span> the <span class="font-bold">BattlEye</span> folder
                        </li>
                    </ol>
                </x-web.text>

                <x-web.headline class="mt-6 -mb-0.5">
                    Step 3: Rename Files
                </x-web.headline>

                <x-web.text>
                    <ol class="list-decimal list-inside [li]:my-2">
                        <li>
                            In the same directory:<br>
                            <span class="bg-slate-600 px-2 rounded-md font-semibold">
                                /YourDrive/SteamLibrary/steamapps/common/DEATHGARDEN/TheExit/Binaries/Win64
                            </span>
                        </li>
                        <li>
                            Find the file named <span class="font-bold">TheExit_BE.exe</span> and rename it to <span class="font-bold">Old.exe</span>
                        </li>
                        <li>
                            Next, find the file named <span class="font-bold">TheExit.exe</span> and rename it to <span class="font-bold">TheExit_BE.exe.</span>
                        </li>
                    </ol>
                </x-web.text>

                <x-web.headline class="mt-6 -mb-0.5">
                    Step 4: Launch Deathgarden with Specific Arguments
                </x-web.headline>

                <x-web.text>
                    <ol class="list-decimal list-inside [li]:my-2">
                        <li>
                            <span class="font-bold">Open Steam</span> and go to your <span class="font-bold">Library</span>.
                        </li>
                        <li>
                            Right-click on <span class="font-bold">Deathgarden: BLOODHARVEST</span> and select <span class="font-bold">Properties</span>.
                        </li>
                        <li>
                            In the <span class="font-bold">Launch Options</span> field, enter the following launch argument:
                            <ul class="ml-4">
                                <li class="bg-slate-600 px-2 rounded-md font-semibold w-min text-nowrap cursor-pointer flex justify-center items-center gap-2"
                                    x-on:click="navigator.clipboard.writeText('-battleye'); window.alert('Copied to Clipboard.');"
                                >
                                    <x-icons.clipboard class="size-5 inline" />
                                    -battleye
                                </li>
                            </ul>
                        </li>
                        <li>
                            If you have a 10th generation or newer Intel Core Processor, you need to add additional arguments:
                            <ul class="ml-4">
                                <li class="bg-slate-600 px-2 rounded-md font-semibold w-min text-nowrap cursor-pointer flex justify-center items-center gap-2"
                                    x-on:click="navigator.clipboard.writeText('{{ 'cmd /c "set OPENSSL_ia32cap=:~0x20000000 && %command%" , -battleye' }}'); window.alert('Copied to Clipboard.');"
                                >
                                    <x-icons.clipboard class="size-5 inline" />
                                    cmd /c "set OPENSSL_ia32cap=:~0x20000000 && %command%" , -battleye
                                </li>
                            </ul>
                        </li>
                    </ol>
                </x-web.text>

                <x-web.headline class="mt-6 -mb-0.5">
                    Step 5: Launch the Game
                </x-web.headline>

                <x-web.text>
                    <ol class="list-decimal list-inside [li]:my-2">
                        <li>
                            After setting the launch arguments, close the properties window.
                        </li>
                        <li>
                            Click <span class="font-bold">Play</span> in Steam to launch <span class="font-bold">Deathgarden: Rebirth</span>.
                        </li>
                    </ol>
                </x-web.text>

                <hr class="my-4 border-web-main">

                <x-web.text>
                    <span class="font-bold">Note: </span>
                    These steps help in bypassing issues related to the BattlEye anti-cheat system, especially for newer Intel Core processors.
                </x-web.text>

                <x-web.text>
                    You should now be able to play <span class="font-bold">Deathgarden: Rebirth</span> on your Linux system with the modified
                    settings.
                </x-web.text>
            @else
                There are no Files uploaded yet.
            @endif
        </x-web.accordeon>

        <x-web.headline class="w-full mt-12 text-4xl!" id="faq">
            Frequently Asked Questions
        </x-web.headline>

        <x-web.accordeon headline="Steam installed Deathgarden. Why can’t the Launcher find the installation?" class="w-full my-2">
            <x-web.text>
                Restart the Launcher. If the launcher still can’t detect the installation, you can click on “Browse”
                and go manually to the installation Path of Deathgarden.
            </x-web.text>
            <x-web.text>
                The launcher will then verify the installation.
            </x-web.text>
        </x-web.accordeon>
		
		<x-web.accordeon headline="Why is my launcher stuck on patching and updating?" class="w-full my-2">
            <x-web.text>
                This happens when you are not using the latest version of the Launcher. Download the latest version to fix this issue.
            </x-web.text>
        </x-web.accordeon>
		
		<x-web.accordeon headline="Why won't my game start, and why am I getting an exception error in the launcher?" class="w-full my-2">
            <x-web.text>
                This occurs when the launcher is not running with administrator rights.
            </x-web.text>
        </x-web.accordeon>

        <x-web.accordeon headline="Why does verifying take so long?" class="w-full my-2">
            <x-web.text>
                It can take up to 30-60 seconds to verify the installation.
                If the button turns red again, you can click on “Patch” and then on “Update” to install the latest mod updates.
            </x-web.text>
        </x-web.accordeon>

        <x-web.accordeon headline="I start the game through the Launcher and getting a “Can’t connect to the First-Party Platform Error”?" class="w-full my-2">
            <x-web.text>
                If this happens, there are some ways to fix the issue:
                <ul class="list-disc list-inside ml-4 my-2">
                    <li>
                        Check if Steam is open
                    </li>
                    <li>
                        Restart Steam
                    </li>
                    <li>
                        Start the Deathgarden: Rebirth Launcher as Administrator
                    </li>
                    <li>
                        Verify the Integrity of the Game Files through Steam + perform the Launcher setup steps again
                    </li>
                    <li>
                        Re-Install the game through Steam + perform the Launcher setup steps again.
                    </li>
                </ul>
                If nothing else works, please contact someone with the “Deathgarden: Rebirth Devs” role in
                <a href="https://discord.gg/7MqudBGyyp" target="_blank" class="weblink">
                    Discord
                </a> or send us an email to: <a href="mailto:contact@playdeathgarden.live" target="_blank" class="weblink">
                    contact@playdeathgarden.live
                </a>
            </x-web.text>
        </x-web.accordeon>

       <x-web.accordeon headline="Why aren’t my characters loading, and why am I getting an “Unknown Matchmaking Error”?" class="w-full my-2">
            <x-web.text>
                If you do not have the latest patch installed, certain features like the item catalog (which includes characters, prices, and other content) will not load or display correctly.
            </x-web.text>
            <x-web.text>
                Additionally, you will be unable to join or create any matches until your version is updated through the official Deathgarden: Rebirth launcher.
            </x-web.text>
        </x-web.accordeon>



    </div>
</x-layouts.web>