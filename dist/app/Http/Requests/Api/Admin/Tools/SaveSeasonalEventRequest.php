<?php

namespace App\Http\Requests\Api\Admin\Tools;

use App\Enums\Auth\Permissions;
use App\Enums\Game\SeasonalEvent;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * The seasonal event switch: event, start, end and how often its map is played.
 */
class SaveSeasonalEventRequest extends FormRequest
{
    public ?SeasonalEvent $event = null;

    /** Unix timestamp, null to start right away */
    public ?int $startsAt = null;

    /** Unix timestamp, null for no end time */
    public ?int $endsAt = null;

    public int $mapShare = 0;

    public function authorize(): bool
    {
        return Auth::check() && Auth::user()->can(Permissions::FILE_UPLOAD->value);
    }

    public function rules(): array
    {
        return [
            'seasonal_event' => ['required', Rule::enum(SeasonalEvent::class)],
            'seasonal_starts_at' => ['nullable', 'date'],
            'seasonal_ends_at' => [
                'nullable',
                'date',
                'after:now',
                ...($this->filled('seasonal_starts_at') ? ['after:seasonal_starts_at'] : []),
            ],
            'seasonal_map_share' => ['required', 'integer', 'min:0', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'seasonal_ends_at.after' => 'The end time must be in the future and after the start time.',
        ];
    }

    protected function passedValidation(): void
    {
        // datetime-local has no time zone: it is entered in the app's time zone, the one the page shows it in
        $time = fn (string $field): ?int => $this->filled($field)
            ? Carbon::parse($this->input($field), config('app.timezone'))->getTimestamp()
            : null;

        $this->event = SeasonalEvent::from($this->input('seasonal_event'));
        $this->startsAt = $time('seasonal_starts_at');
        $this->endsAt = $time('seasonal_ends_at');
        $this->mapShare = $this->integer('seasonal_map_share');
    }
}
