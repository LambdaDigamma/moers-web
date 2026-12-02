<?php

namespace Modules\News\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Management\Models\Organisation;
use Modules\News\Models\NewsSection;

/**
 * The new order of all sections of the organisation's news tab, top to bottom.
 */
class ReorderNewsSectionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('arrangeNews', $this->organisation()) ?? false;
    }

    public function organisation(): Organisation
    {
        return $this->route('organisation');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'section_ids' => ['required', 'array'],
            'section_ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'section_ids.required' => 'Die Reihenfolge fehlt.',
            'section_ids.*.distinct' => 'Jeder Bereich kommt nur einmal vor.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $given = collect((array) $this->input('section_ids', []))->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();
                $existing = NewsSection::query()->ownedBy($this->organisation())->orderBy('id')->pluck('id')->all();

                if ($given !== $existing) {
                    $validator->errors()->add('section_ids', 'Die Reihenfolge muss alle Bereiche dieser Organisation nennen. Lade die Seite neu.');
                }
            },
        ];
    }
}
