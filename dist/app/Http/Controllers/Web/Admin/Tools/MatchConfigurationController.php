<?php

namespace App\Http\Controllers\Web\Admin\Tools;

use App\Enums\Auth\Permissions;
use App\Enums\Game\ExperienceEventType;
use App\Http\Requests\Api\Admin\Tools\SaveMatchEventRequest;
use App\Http\Requests\Api\Admin\Tools\SaveMatchmakingConfigurationRequest;
use App\Http\Requests\Api\Admin\Tools\SaveSeasonalEventRequest;
use App\Models\Admin\CurrencyMultipliers;
use App\Models\Admin\ExperienceMultipliers;
use App\Models\Admin\MatchBonusSchedule;
use App\Models\Admin\MatchmakingSettings;
use App\Models\Admin\SeasonalEventSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

class MatchConfigurationController extends AdminToolController
{
    protected static string $name = 'Match Configuration';

    protected static string $description = 'Manage Events & Game Modes';

    protected static string $iconComponent = 'icons.globe';

    protected static Permissions $neededPermission = Permissions::FILE_UPLOAD;

    public function index()
    {
        // Reset the multipliers first if the event end time has passed, so the page shows what applies now
        MatchBonusSchedule::expireIfDue();

        $experience = ExperienceMultipliers::get();
        $currency = CurrencyMultipliers::get();

        return view('admin.tools.match-configuration', [
            'experience' => collect(SaveMatchEventRequest::EXPERIENCE_TYPES)
                ->map(fn ($label, $type) => $experience->getEventTypeMultiplier(ExperienceEventType::from($type)))
                ->all(),
            'currency' => collect(SaveMatchEventRequest::CURRENCIES)
                ->map(fn ($label, $field) => (float) $currency->$field)
                ->all(),
            'schedule' => MatchBonusSchedule::get(),
            'matchmaking' => MatchmakingSettings::get(),
            'seasonal' => SeasonalEventSettings::get(),
        ]);
    }

    /**
     * Starts or changes the event: all multipliers and the end time in one go.
     */
    public function saveEvent(SaveMatchEventRequest $request)
    {
        $schedule = MatchBonusSchedule::get();
        $experience = ExperienceMultipliers::get();
        $currency = CurrencyMultipliers::get();
        $hasBonus = $request->hasBonus();

        try {
            foreach ($request->experience as $type => $multiplier) {
                $experience->setEventTypeMultiplier(ExperienceEventType::from($type), $multiplier);
            }
            foreach ($request->currency as $field => $multiplier) {
                $currency->$field = $multiplier;
            }

            // Without a bonus there is nothing to end
            $schedule->eventName = $hasBonus ? $request->eventName : null;
            $schedule->endsAt = $hasBonus ? $request->endsAt : null;

            $schedule->save();
            $experience->save();
            $currency->save();

            Log::info('Match event saved', [
                'by' => Auth::user()?->last_known_username,
                'event' => $schedule->eventName,
                'endsAt' => $schedule->endsAt,
                'experience' => $request->experience,
                'currency' => $request->currency,
            ]);

            $name = $schedule->eventName === null ? 'The event' : '"'.e($schedule->eventName).'"';
            Session::flash('alert-success', match (true) {
                ! $hasBonus => 'Every multiplier is back to 1, no event is running.',
                $schedule->endsAt === null => "$name is live and runs until you end it.",
                default => "$name is live until ".now()->setTimestamp($schedule->endsAt)->format('Y-m-d H:i').' '.config('app.timezone').'.',
            });
        } catch (\Exception $e) {
            Session::flash('alert-error', 'The event could not be saved: '.e($e->getMessage()));
        }

        return back();
    }

    /**
     * Ends the event now. Matches that already started keep its bonus (see MatchBonusSchedule).
     */
    public function endEvent()
    {
        $schedule = MatchBonusSchedule::get();
        $schedule->endsAt = now()->getTimestamp();
        $schedule->save();

        MatchBonusSchedule::expireIfDue();

        Session::flash('alert-success', 'Event ended. Every multiplier is 1 again; matches that already started keep the bonus.');

        return back();
    }

    /**
     * Switches a seasonal event on, or changes the one that is on.
     */
    public function saveSeasonalEvent(SaveSeasonalEventRequest $request)
    {
        $seasonal = SeasonalEventSettings::get();

        try {
            $seasonal->event = $request->event->value;
            $seasonal->startsAt = $request->startsAt;
            $seasonal->endsAt = $request->endsAt;
            $seasonal->mapShare = $request->mapShare;
            $seasonal->save();

            Log::info('Seasonal event saved', [
                'by' => Auth::user()?->last_known_username,
                'event' => $seasonal->event,
                'startsAt' => $seasonal->startsAt,
                'endsAt' => $seasonal->endsAt,
                'mapShare' => $seasonal->mapShare,
            ]);

            Session::flash('alert-success', $request->event->label().($seasonal->isPlanned()
                ? ' starts '.now()->setTimestamp($seasonal->startsAt)->format('Y-m-d H:i').' '.config('app.timezone').'.'
                : ' is on. The game picks it up within a few seconds.'));
        } catch (\Exception $e) {
            Session::flash('alert-error', 'The seasonal event could not be saved: '.e($e->getMessage()));
        }

        return back();
    }

    /**
     * Switches the seasonal event off.
     */
    public function endSeasonalEvent()
    {
        $seasonal = SeasonalEventSettings::get();
        $label = $seasonal->selected()?->label() ?? 'The seasonal event';

        $seasonal->event = null;
        $seasonal->startsAt = null;
        $seasonal->endsAt = null;
        $seasonal->save();

        Log::info('Seasonal event switched off', ['by' => Auth::user()?->last_known_username, 'event' => $label]);
        Session::flash('alert-success', "$label is off. The game goes back to its normal look within a few seconds; matches that already run keep theirs.");

        return back();
    }

    public function saveMatchmaking(SaveMatchmakingConfigurationRequest $request)
    {
        $matchmakingConfig = MatchmakingSettings::get();

        try {
            $matchmakingConfig->matchWaitingTime = $request->matchmakingWaitingTime;
            $matchmakingConfig->save();

            Session::flash('alert-success', 'Matchmaking configuration saved successfully.');
        } catch (\Exception $e) {
            Session::flash('alert-error', 'Matchmaking configuration could not be saved, something went wrong: '.e($e->getMessage()));
        }

        return back();
    }
}
