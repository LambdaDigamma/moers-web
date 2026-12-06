<?php

namespace Modules\Content\Http\Requests;

/**
 * Saving the editor's `values` of one site of a page. A localization sends only the fields it
 * overrides; leaving one out inherits it from the origin again. The values themselves are
 * checked by the page's blueprint, with errors keyed by their path (`blocks.2.title`).
 */
class SavePageRequest extends PageActionRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'values' => ['present', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'values.present' => 'Die Seite hat keine Werte geschickt.',
            'values.array' => 'Die Seite hat keine Werte geschickt.',
        ];
    }
}
