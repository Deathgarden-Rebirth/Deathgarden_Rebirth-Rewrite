<?php

namespace App\Http\Requests\Api\Admin\Tools;

use App\Classes\Config\EventChallengeConfig;
use App\Enums\Auth\Permissions;
use App\Enums\Game\Characters;
use App\Enums\Game\GameEventType;
use App\Enums\Game\RewardType;
use App\Enums\Game\SeasonalEvent;
use App\Services\Events\GameEventValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * The whole event editor in one go, as JSON. Only the form of the data is checked here; whether the event is complete
 * is checked by GameEventValidator, so a half finished draft can be saved.
 */
class SaveGameEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check() && Auth::user()->can(Permissions::GAME_EVENTS->value);
    }

    public function rules(): array
    {
        $currency = Rule::in(array_keys(GameEventValidator::CURRENCIES));

        return [
            'version' => ['required', 'integer'],
            'type' => ['required', Rule::enum(GameEventType::class)],
            'name' => ['required', 'array'],
            'name.*' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'array'],
            'description.*' => ['nullable', 'string', 'max:300'],
            'theme' => ['nullable', 'array:accent'],
            'theme.accent' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'characters' => ['nullable', 'array'],
            'characters.*' => ['distinct', Rule::enum(Characters::class)],
            'decoration' => ['nullable', Rule::enum(SeasonalEvent::class)],
            'compensation' => ['nullable', 'array'],
            'compensation.*' => ['array:currency,amount'],
            'compensation.*.currency' => ['required', $currency],
            'compensation.*.amount' => ['required', 'integer', 'min:1', 'max:50000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'claim_days' => ['required', 'integer', 'min:0', 'max:60'],

            'pages' => ['nullable', 'array', 'max:50'],
            'pages.*.id' => ['nullable', 'integer'],
            'pages.*.set_item_id' => ['nullable', 'uuid'],
            'pages.*.character' => ['nullable', Rule::enum(Characters::class)],
            'pages.*.title' => ['nullable', 'array'],
            'pages.*.title.*' => ['nullable', 'string', 'max:60'],
            'pages.*.tiers' => ['nullable', 'array', 'max:50'],
            'pages.*.tiers.*.id' => ['nullable', 'integer'],
            'pages.*.tiers.*.reward_type' => ['required', Rule::in([RewardType::Currency->value, RewardType::Inventory->value])],
            // The matching check of the id against the type is below
            'pages.*.tiers.*.reward_id' => ['required', 'string', 'max:36'],
            'pages.*.tiers.*.amount' => ['required', 'integer', 'min:1', 'max:50000'],
            'pages.*.tiers.*.required_xp' => ['required', 'integer', 'min:0', 'max:1000000'],

            'challenges' => ['nullable', 'array', 'max:50'],
            'challenges.*.id' => ['nullable', 'integer'],
            'challenges.*.blueprint_path' => ['required', 'string', Rule::in(array_keys(EventChallengeConfig::CHALLENGES))],
            'challenges.*.faction' => ['required', Rule::in(['Hunter', 'Runner'])],
            'challenges.*.completion_value' => ['required', 'integer', 'min:1', 'max:10000000'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                foreach ($this->input('pages') ?? [] as $page) {
                    foreach ($page['tiers'] ?? [] as $tier) {
                        $id = (string) ($tier['reward_id'] ?? '');
                        $valid = ($tier['reward_type'] ?? null) === RewardType::Inventory->value
                            ? preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $id) === 1
                            : isset(GameEventValidator::CURRENCIES[$id]);
                        if (! $valid) {
                            $validator->errors()->add('pages', "\"$id\" is no valid reward.");

                            return;
                        }
                    }
                }

                foreach ($this->input('challenges') ?? [] as $index => $challenge) {
                    $allowed = array_column(EventChallengeConfig::factions($challenge['blueprint_path'] ?? ''), 'value');
                    if (! in_array($challenge['faction'] ?? null, $allowed, true))
                        $validator->errors()->add('challenges', 'Challenge '.($index + 1).' belongs to the other faction.');
                }
            },
        ];
    }
}
