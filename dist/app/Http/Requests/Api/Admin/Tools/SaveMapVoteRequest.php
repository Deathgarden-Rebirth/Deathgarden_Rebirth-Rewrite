<?php

namespace App\Http\Requests\Api\Admin\Tools;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The map vote settings of the Match Configuration page.
 */
class SaveMapVoteRequest extends FormRequest
{
    public const MAX_DURATION = 120;

    public const MAX_HUNTER_WEIGHT = 5;

    public const MAX_RESULT_TIME = 30;

    public function rules(): array
    {
        return [
            'mapVoteEnabled' => ['nullable', 'boolean'],
            'mapVoteDuration' => ['required', 'integer', 'min:5', 'max:'.self::MAX_DURATION],
            'mapVoteHunterWeight' => ['required', 'numeric', 'min:1', 'max:'.self::MAX_HUNTER_WEIGHT],
            'mapVoteResultTime' => ['required', 'integer', 'min:0', 'max:'.self::MAX_RESULT_TIME],
        ];
    }

    public function attributes(): array
    {
        return [
            'mapVoteDuration' => 'voting time',
            'mapVoteHunterWeight' => 'weight of the Hunter\'s vote',
            'mapVoteResultTime' => 'result time',
        ];
    }
}
