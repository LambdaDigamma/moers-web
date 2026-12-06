<?php

namespace Modules\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Content\Models\Entry;
use Modules\Content\Screens\FixedScreens;
use Modules\Management\Models\Organisation;

/**
 * Choosing the page an app screen shows (`page`), or none (null).
 */
class AssignScreenRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organisation $organisation */
        $organisation = $this->route('organisation');

        return $this->user()?->can('assignScreens', [Entry::class, $organisation]) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'screen' => ['required', 'string', Rule::in(app(FixedScreens::class)->handles())],
            'page' => ['nullable', 'string', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'screen.required' => 'Wähle einen Bildschirm der Apps.',
            'screen.in' => 'Wähle einen Bildschirm der Apps.',
            'page.uuid' => 'Wähle eine Seite dieser Organisation.',
        ];
    }
}
