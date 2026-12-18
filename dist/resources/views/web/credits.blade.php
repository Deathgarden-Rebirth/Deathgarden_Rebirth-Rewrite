@php
    $grid = 'grid grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3 gap-4';
    $section = "text-2xl font-semibold mt-10 mb-4 flex items-center gap-3 after:content-[''] after:h-px after:flex-1 after:bg-linear-to-r after:from-gray-700 after:to-transparent";
@endphp

<x-layouts.web>
    <div class="container mx-auto py-8 2xl:px-48">
        <x-web.headline class="w-full">
            Credits
        </x-web.headline>
        <x-web.text class="text-gray-300">
            Deathgarden: Rebirth is a non-commercial community project that brings Deathgarden back to life.
            It is made by volunteers in their free time. Thank you to everyone who has contributed, tested and played with us.
        </x-web.text>

        <h2 class="{{ $section }}">Project Lead</h2>
        <div class="{{ $grid }}">
            <x-web.credits-user :userSteamId="76561198197425749" headline="Project Director">
                Responsible for the overall creative vision, team leadership and project management.
            </x-web.credits-user>
        </div>

        <h2 class="{{ $section }}">Development</h2>
        <div class="{{ $grid }}">
            <x-web.credits-user :userSteamId="76561198241289194" headline="Backend & Frontend Programmer">
                Lead programmer of the backend and website.
            </x-web.credits-user>
            <x-web.credits-user :userSteamId="76561198099304757" headline="Backend & Launcher Programmer">
                Launcher programmer and DevOps.
            </x-web.credits-user>
            <x-web.credits-user :userSteamId="76561198198583022" headline="Code Insights Contributor">
                Provided key observations on system behavior and architecture.
            </x-web.credits-user>
            <x-web.credits-user :userSteamId="76561198819204778" headline="Mod Manager & Moderator">
                Creates mods for Deathgarden: Rebirth and moderates the Discord and game.
            </x-web.credits-user>
        </div>

        <h2 class="{{ $section }}">Design & Content</h2>
        <div class="{{ $grid }}">
            <x-web.credits-user :userSteamId="76561198808246076" headline="Game Design">
                Focused on gameplay systems, mechanics and game balancing.
            </x-web.credits-user>
            <x-web.credits-user :userSteamId="76561198033792162" headline="Game Analytics & Narrative">
                Focused on narrative content and designed analytics pipelines to support design decisions.
            </x-web.credits-user>
            <x-web.credits-user :userSteamId="76561198055429489" headline="Graphic Designer & Moderator">
                Designs the in-game news banners and the icons for perks, powers and bonuses. Moderates the Discord and game.
            </x-web.credits-user>
        </div>

        <h2 class="{{ $section }}">Community</h2>
        <div class="{{ $grid }}">
            <x-web.credits-user :userSteamId="76561198177325294" headline="Social Media Manager">
                Manages community engagement and shares the game’s journey across social platforms.
            </x-web.credits-user>
            <x-web.credits-user :userSteamId="76561198367459871" headline="Moderator">
                Moderates the Discord and game.
            </x-web.credits-user>
            <x-web.credits-user :userSteamId="0" usernameOverride="RealDrSalt" headline="Moderator"
                                :avatarOverride="asset('img/avatars/dr_salt.png')">
                Special message
            </x-web.credits-user>
            <x-web.credits-user :userSteamId="0" usernameOverride="SeoulTea" headline="Moderator">
                Moderates the Discord and game.
            </x-web.credits-user>
        </div>

        <h2 class="{{ $section }}">Localization</h2>
        <div class="{{ $grid }}">
            <x-web.credits-user :userSteamId="76561198247538620" headline="French Localization Support">
                Improved and refined the French translation for Deathgarden: Rebirth.
            </x-web.credits-user>
        </div>

        <h2 class="{{ $section }}">Original Game</h2>
        <x-web.text class="text-gray-300">
            Deathgarden was originally developed and published by Behaviour Interactive.
            Their full development team is listed in the in-game credits.
        </x-web.text>
    </div>
</x-layouts.web>
