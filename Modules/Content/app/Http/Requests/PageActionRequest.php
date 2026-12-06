<?php

namespace Modules\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * An action on one site of a page: the `version` the editor loaded (a stale one is refused), the
 * `site` (the page's origin site without one) and, for publishing and revisions, a `message`.
 * Who may take the action is decided by PagePolicy in the controller.
 */
class PageActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'site' => ['nullable', 'string', 'max:20'],
            'message' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'version.required' => 'Lade die Seite neu und versuche es noch einmal.',
            'version.integer' => 'Lade die Seite neu und versuche es noch einmal.',
            'version.min' => 'Lade die Seite neu und versuche es noch einmal.',
            'message.max' => 'Die Notiz darf höchstens 500 Zeichen lang sein.',
        ];
    }
}
