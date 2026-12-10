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

    public function messages(): array
    {
        return ['bonusEndsAt.after' => 'The bonus end time must be in the future.'];
    }

    public function rules(): array
    {
        return [
            'bonusEndsAt' => ['exclude_with:clearBonusEnd', 'nullable', 'date', 'after:now', 'required_without:clearBonusEnd'],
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
