<?php

namespace App\Http\Responses\Api\Player;

use App\Enums\Game\ExperienceEventType;
use App\Models\Admin\CurrencyMultipliers;
use App\Models\Admin\ExperienceMultipliers;
use App\Models\Admin\MatchBonusSchedule;
use Carbon\Carbon;

class ModifiersMeResponse implements \JsonSerializable
{

    public function __construct(
        public ExperienceMultipliers $expMulti,
        public CurrencyMultipliers   $currMulti,
        public MatchBonusSchedule $matchBonus,
    )
    {
    }

    public function jsonSerialize(): mixed
    {
        $now = \Illuminate\Support\Carbon::now()->getTimestampMs();

        $data = [
            'id' => $this->matchBonus->eventName,
            'startDate' => $now,
            'endDate' => $this->matchBonus->endsAt,
            'duration' => $this->matchBonus->endsAt - $now,
            'repeatDelay' => 0,
            'effects' => []
        ];

        if($this->currMulti->anyMultiplierActive()) {
             if($this->currMulti->currencyA !== 1) {
                 $data['effects']['CurrencyListPercent']['currencyA'] = $this->currMulti->currencyA * 100 - 100;
             }
             if($this->currMulti->currencyB !== 1) {
                 $data['effects']['CurrencyListPercent']['currencyB'] = $this->currMulti->currencyB * 100 - 100;
             }
             if($this->currMulti->currencyC !== 1) {
                 $data['effects']['CurrencyListPercent']['currencyC'] = $this->currMulti->currencyC * 100 - 100;
             }
        }

        if($this->expMulti->anyModifierActive()) {
            foreach (ExperienceEventType::cases() as $type) {
                // Skip this type since we dont have a modifier for it
                if($type === ExperienceEventType::CompletedChallenges) {
                    continue;
                }

                $value = $this->expMulti->getEventTypeMultiplier($type);

                if($value !== 1.0) {
                    $data['effects']['ProgressionExperiencePerEventType'][$type->value] = $value * 100 - 100;
                }
            }
        }

        return ['modifiers' => [$data]];
    }
}
