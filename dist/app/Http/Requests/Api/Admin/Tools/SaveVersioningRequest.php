<?php

namespace App\Http\Requests\Api\Admin\Tools;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveVersioningRequest extends FormRequest
{
    public string $gameVersion;

    public string $contentVersion;

    public string $catalogVersion;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'gameVersion' => 'required|string',
            'contentVersion' => 'required|string',
            'catalogVersion' => 'required|string',
        ];
    }

    protected function passedValidation()
    {
        $this->gameVersion = $this->input('gameVersion');
        $this->contentVersion = $this->input('contentVersion');
        $this->catalogVersion = $this->input('catalogVersion');
    }
}
