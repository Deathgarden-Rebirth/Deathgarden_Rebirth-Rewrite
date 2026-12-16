<?php

namespace App\Http\Requests\Api\Admin\Tools;

use Illuminate\Validation\Rule;

/**
 * Handles a player report with the same consequence presets as the Chat Profanity Alarm,
 * without the false positive option (reports have no filter words).
 */
class HandleReportRequest extends HandleChatMessageRequest
{
    public const CONSEQUENCES = [
        'none' => 'No action',
        'warning' => 'Warning',
        'chat-mute' => 'Chat mute',
        'temporary-ban' => 'Temporary ban',
        'permanent-ban' => 'Permanent ban',
    ];

    /** Close the player's other open reports with the same consequence */
    public bool $closeOthers = false;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'consequence' => ['required', 'string', Rule::in(array_keys(self::CONSEQUENCES))],
            'close_others' => 'nullable|boolean',
        ];
    }

    protected function passedValidation()
    {
        parent::passedValidation();

        $this->closeOthers = $this->boolean('close_others');
    }
}
