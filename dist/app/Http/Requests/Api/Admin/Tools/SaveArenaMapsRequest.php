<?php

namespace App\Http\Requests\Api\Admin\Tools;

use App\Enums\Game\Matchmaking\MapTag;
use App\Models\Game\Matchmaking\ArenaMap;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The maps of the map vote: name, tag and bonus per map, and how often each map is offered per match configuration.
 */
class SaveArenaMapsRequest extends FormRequest
{
    public const MAX_BONUS = 100000;

    public const MAX_WEIGHT = 100;

    public function rules(): array
    {
        return [
            'maps' => ['required', 'array'],
            'maps.*.name' => ['required', 'string', 'max:80'],
            'maps.*.tag' => ['nullable', Rule::enum(MapTag::class)],
            'maps.*.bonus_currency' => ['nullable', Rule::in(array_keys(ArenaMap::CURRENCIES))],
            'maps.*.bonus_amount' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_BONUS],
            'weights' => ['nullable', 'array'],
            'weights.*' => ['required', 'integer', 'min:0', 'max:'.self::MAX_WEIGHT],
        ];
    }

    public function attributes(): array
    {
        return [
            'maps.*.name' => 'name',
            'maps.*.tag' => 'tag',
            'maps.*.bonus_currency' => 'bonus currency',
            'maps.*.bonus_amount' => 'bonus',
            'weights.*' => 'weight',
        ];
    }

    /**
     * The vote card of a tagged map always shows a bonus, so a tag needs one.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ((array) $this->input('maps', []) as $id => $map) {
                    if (($map['tag'] ?? '') === '')
                        continue;
                    if ((int) ($map['bonus_amount'] ?? 0) < 1 || ($map['bonus_currency'] ?? '') === '')
                        $validator->errors()->add("maps.$id.bonus_amount", 'A tagged map needs a bonus: an amount and a currency.');
                }
            },
        ];
    }
}
