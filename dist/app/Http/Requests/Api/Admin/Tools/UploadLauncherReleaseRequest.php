<?php

namespace App\Http\Requests\Api\Admin\Tools;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class UploadLauncherReleaseRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // CI zip: the exes, launcher-manifest.json and launcher-manifest.json.sig.
            'release' => ['required', File::types(['zip'])->max('500mb')],
        ];
    }
}
