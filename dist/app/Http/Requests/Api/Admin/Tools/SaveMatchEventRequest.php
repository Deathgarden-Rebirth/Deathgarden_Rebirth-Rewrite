<?php

namespace App\Http\Requests\Api\Admin\Tools;

use App\Enums\Auth\Permissions;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

/**
 * One match event: name, experience and currency multipliers and when they end, saved together.
 */
class SaveMatchEventRequest extends FormRequest
{
    /** Experience sources the game shows bonuses for (MatchBonusesResponse) */
    public const EXPERIENCE_TYPES = [
        'ConstructDefeats' => 'Construct defeats',
        'Downing' => 'Downing',
        'Drones' => 'Drones',
        'Execution' => 'Executions',
        'GardenFinale' => 'Garden finale',
        'Hacking' => 'Hacking',
        'HunterClose' => 'Hunter close',
        'Resources' => 'Resources',
        'TeamActions' => 'Team actions',
    ];

    public const CURRENCIES = [
        'currencyA' => 'Iron',
        'currencyB' => 'Blood Cells',
        'currencyC' => 'Ink Cells',
    ];

    public const MAX_MULTIPLIER = 10;

    public ?string $eventName = null;

    /** @var array<string, float> ExperienceEventType value => multiplier */
    public array $experience = [];

    /** @var array<string, float> currencyA|currencyB|currencyC => multiplier */
    public array $currency = [];

    /** Unix timestamp, null for no end time */
    public ?int $endsAt = null;

    public function authorize(): bool
    {
        return Auth::check() && Auth::user()->can(Permissions::FILE_UPLOAD->value);
    }

    public function rules(): array
    {
        $multiplier = ['required', 'numeric', 'min:0', 'max:'.self::MAX_MULTIPLIER, 'decimal:0,2'];

        $rules = [
            'event_name' => ['nullable', 'string', 'max:64'],
            'no_end' => ['nullable', 'boolean'],
            'ends_at' => ['exclude_if:no_end,1', 'required', 'date', 'after:now'],
        ];

        foreach (array_keys(self::EXPERIENCE_TYPES) as $type) {
            $rules["xp.$type"] = $multiplier;
        }
        foreach (array_keys(self::CURRENCIES) as $currency) {
            $rules["currency.$currency"] = $multiplier;
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'ends_at.after' => 'The end time must be in the future.',
            'ends_at.required' => 'Pick an end time, or tick "No end time".',
            'xp.*.max' => 'Multipliers go up to '.self::MAX_MULTIPLIER.'.',
            'currency.*.max' => 'Multipliers go up to '.self::MAX_MULTIPLIER.'.',
        ];
    }

    protected function passedValidation(): void
    {
        $name = trim((string) $this->input('event_name'));
        $this->eventName = $name === '' ? null : $name;

        foreach (array_keys(self::EXPERIENCE_TYPES) as $type) {
            $this->experience[$type] = (float) $this->input("xp.$type");
        }
        foreach (array_keys(self::CURRENCIES) as $currency) {
            $this->currency[$currency] = (float) $this->input("currency.$currency");
        }

        // datetime-local has no time zone: it is entered in the app's time zone, the one the page shows it in
        $this->endsAt = $this->boolean('no_end') || ! $this->filled('ends_at')
            ? null
            : Carbon::parse($this->input('ends_at'), config('app.timezone'))->getTimestamp();
    }

    /**
     * True when at least one multiplier differs from 1.
     */
    public function hasBonus(): bool
    {
        foreach ([...$this->experience, ...$this->currency] as $value) {
            if (abs($value - 1.0) > 0.0001) {
                return true;
            }
        }

        return false;
    }
}
