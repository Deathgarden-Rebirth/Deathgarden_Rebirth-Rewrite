<?php

namespace App\Http\Requests\Api\Admin\Tools;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;

class SaveBonusScheduleRequest extends FormRequest
{
    /**
     * Unix timestamp of the end time, null to remove it.
     */
    public ?int $endsAt = null;

    public function rules(): array
    {
        return [
            'bonusEndsAt' => ['nullable', 'date', 'required_without:clearBonusEnd'],
            'clearBonusEnd' => ['nullable'],
        ];
    }

    protected function passedValidation()
    {
        // datetime-local has no time zone: it is entered in the app's time zone, the one the page shows it in
        $this->endsAt = $this->has('clearBonusEnd') || !$this->filled('bonusEndsAt')
            ? null
            : Carbon::parse($this->input('bonusEndsAt'), config('app.timezone'))->getTimestamp();
    }
}
