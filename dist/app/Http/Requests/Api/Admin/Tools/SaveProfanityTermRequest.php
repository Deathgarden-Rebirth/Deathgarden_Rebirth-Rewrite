<?php

namespace App\Http\Requests\Api\Admin\Tools;

use App\Models\Admin\ProfanityTerm;
use App\Services\Moderation\ProfanityCategory;
use App\Services\Moderation\ProfanityMatcher;
use Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveProfanityTermRequest extends FormRequest
{
    public string $term;

    public ProfanityCategory $category;

    public string $language;

    public ?string $notes;

    public bool $isActive;

    // Saved even though it blocks common words ("Save anyway" / known collision)
    public bool $allowCollision;

    public function authorize(): bool
    {
        return Auth::check();
    }

    public function rules(): array
    {
        return [
            'term' => 'required|string|max:191',
            'category' => ['required', Rule::enum(ProfanityCategory::class)],
            'language' => ['required', Rule::in(array_keys(ProfanityTerm::LANGUAGES))],
            'notes' => 'nullable|string|max:1000',
            'is_active' => 'nullable|boolean',
            'allow_collision' => 'nullable|boolean',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $term = trim($this->input('term'));
            $error = ProfanityMatcher::validateTerm($term);
            if ($error !== null) {
                $validator->errors()->add('term', $error);

                return;
            }

            $existing = ProfanityTerm::findEntry($term, $this->input('language'));
            $current = $this->route('profanityTerm');
            if ($existing !== null && (! $current instanceof ProfanityTerm || $existing->id !== $current->id)) {
                $validator->errors()->add('term', 'This entry already exists for this language.');
            }
        });
    }

    protected function passedValidation()
    {
        $this->term = trim($this->input('term'));
        $this->category = ProfanityCategory::from($this->input('category'));
        $this->language = $this->input('language');
        $this->notes = $this->input('notes');
        $this->isActive = $this->boolean('is_active', true);
        $this->allowCollision = $this->boolean('allow_collision');
    }
}
