<?php

namespace Modules\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Content\Assets\AssetRepository;
use Modules\Management\Models\Organisation;

/**
 * The alt text, credits and focus point of an asset. The container's blueprint checks the
 * fields once more when they are stored.
 */
class UpdateAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('createContent', $this->organisation()) ?? false;
    }

    public function organisation(): Organisation
    {
        return $this->route('organisation');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'alt' => ['nullable', 'string', 'max:500'],
            'credits' => ['nullable', 'string', 'max:300'],
            'focus' => ['nullable', 'string', 'regex:'.AssetRepository::FOCUS],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'alt.max' => 'Der Alternativtext darf höchstens 500 Zeichen lang sein.',
            'credits.max' => 'Die Bildrechte dürfen höchstens 300 Zeichen lang sein.',
            'focus.regex' => 'Der Fokuspunkt hat das Format x-y-zoom, etwa 50-50-1.',
        ];
    }
}
