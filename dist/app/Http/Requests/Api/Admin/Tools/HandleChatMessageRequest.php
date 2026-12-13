<?php

namespace App\Http\Requests\Api\Admin\Tools;

use App\Enums\Auth\Permissions;
use App\Models\Admin\BadChatMessage;
use Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class HandleChatMessageRequest extends FormRequest
{
    public const MUTE_DURATIONS = [
        '1h' => '1 hour',
        '24h' => '24 hours',
        '7d' => '7 days',
        'custom' => 'Custom',
    ];

    public const BAN_DURATIONS = [
        '1d' => '1 day',
        '3d' => '3 days',
        '7d' => '7 days',
        '30d' => '30 days',
        'custom' => 'Custom',
    ];

    public const BAN_CONSEQUENCES = ['temporary-ban', 'permanent-ban'];

    public string $consequence;

    public ?string $consequences;

    /** End of a chat mute or temporary ban */
    public ?Carbon $until = null;

    public ?string $banReason = null;

    /** @var list<array{0: string, 1: string}> Language and word to add to the allowlist. */
    public array $allow = [];

    /** @var list<array{0: string, 1: string}> Language and entry to disable. */
    public array $disable = [];

    public function authorize(): bool
    {
        return Auth::check();
    }

    public function rules(): array
    {
        return [
            'consequence' => ['required', 'string', Rule::in(array_keys(BadChatMessage::CONSEQUENCES))],
            'consequences' => 'nullable|string|max:2000',
            'mute_duration' => ['required_if:consequence,chat-mute', 'nullable', Rule::in(array_keys(self::MUTE_DURATIONS))],
            'ban_duration' => ['required_if:consequence,temporary-ban', 'nullable', Rule::in(array_keys(self::BAN_DURATIONS))],
            'mute_until' => 'nullable|date',
            'ban_until' => 'nullable|date',
            'ban_reason' => ['nullable', 'string', 'max:255', Rule::requiredIf(fn () => in_array($this->input('consequence'), self::BAN_CONSEQUENCES, true))],
            'confirm_ban' => 'nullable',
            'allow' => 'nullable|array',
            'allow.*' => 'string|max:250',
            'disable' => 'nullable|array',
            'disable.*' => 'string|max:250',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $consequence = $this->input('consequence');

            if (in_array($consequence, self::BAN_CONSEQUENCES, true)) {
                if (! Auth::user()->can(Permissions::USER_BANS->value)) {
                    $validator->errors()->add('consequence', 'Banning needs the user bans permission.');
                }
                if (! $this->boolean('confirm_ban')) {
                    $validator->errors()->add('confirm_ban', 'Confirm the ban before saving it.');
                }
            }

            $duration = match ($consequence) {
                'chat-mute' => $this->input('mute_duration'),
                'temporary-ban' => $this->input('ban_duration'),
                default => null,
            };

            if ($duration === 'custom') {
                $field = $consequence === 'chat-mute' ? 'mute_until' : 'ban_until';
                $until = $this->input($field) === null ? null : Carbon::parse($this->input($field), config('app.timezone'));
                if ($until === null || $until->isPast()) {
                    $validator->errors()->add($field, 'Pick an end date in the future.');
                }
            }
        });
    }

    protected function passedValidation()
    {
        $this->consequence = $this->input('consequence');
        $this->consequences = $this->input('consequences');
        $this->banReason = $this->input('ban_reason');

        $duration = match ($this->consequence) {
            'chat-mute' => $this->input('mute_duration'),
            'temporary-ban' => $this->input('ban_duration'),
            default => null,
        };

        $this->until = match ($duration) {
            null => null,
            'custom' => Carbon::parse($this->input($this->consequence === 'chat-mute' ? 'mute_until' : 'ban_until'), config('app.timezone')),
            '1h' => Carbon::now()->addHour(),
            '24h' => Carbon::now()->addDay(),
            '1d' => Carbon::now()->addDay(),
            '3d' => Carbon::now()->addDays(3),
            '7d' => Carbon::now()->addWeek(),
            '30d' => Carbon::now()->addDays(30),
        };

        // Checkbox values are "language|text"
        $split = fn (string $value) => str_contains($value, '|') ? explode('|', $value, 2) : null;
        $this->allow = array_values(array_filter(array_map($split, $this->input('allow', []))));
        $this->disable = array_values(array_filter(array_map($split, $this->input('disable', []))));
    }
}
