<?php

namespace Modules\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Content\Models\Entry;
use Modules\Management\Models\Organisation;

/**
 * A new page: its title and, optionally, its URL slug. Everything else is set in the editor.
 */
class StorePageRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organisation $organisation */
        $organisation = $this->route('organisation');

        return $this->user()?->can('create', [Entry::class, $organisation]) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Gib der Seite einen Titel.',
            'title.max' => 'Der Titel darf höchstens 200 Zeichen lang sein.',
            'slug.max' => 'Das URL-Kürzel darf höchstens 200 Zeichen lang sein.',
        ];
    }
}
