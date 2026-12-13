<?php

namespace App\Http\Requests\Api\Admin\Tools;

use App\Models\Admin\BadChatMessage;
use Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HandleChatMessageRequest extends FormRequest
{
    public string $consequence;

    public ?string $consequences;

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
            'allow' => 'nullable|array',
            'allow.*' => 'string|max:250',
            'disable' => 'nullable|array',
            'disable.*' => 'string|max:250',
        ];
    }

    protected function passedValidation()
    {
        $this->consequence = $this->input('consequence');
        $this->consequences = $this->input('consequences');

        // Checkbox values are "language|text"
        $split = fn (string $value) => str_contains($value, '|') ? explode('|', $value, 2) : null;
        $this->allow = array_values(array_filter(array_map($split, $this->input('allow', []))));
        $this->disable = array_values(array_filter(array_map($split, $this->input('disable', []))));
    }
}
