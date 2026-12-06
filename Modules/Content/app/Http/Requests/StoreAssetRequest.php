<?php

namespace Modules\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Content\Assets\AssetRepository;
use Modules\Management\Models\Organisation;

/**
 * An image a member uploads into one of the organisation's asset containers, with its alt text
 * and credits.
 */
class StoreAssetRequest extends FormRequest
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
            'file' => ['required', 'file', 'image', 'mimetypes:'.implode(',', array_keys(AssetRepository::MIME_TYPES)), 'max:'.config('content.max_upload_kilobytes')],
            'alt' => ['nullable', 'string', 'max:500'],
            'credits' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Bitte wähle ein Bild aus.',
            'file.image' => 'Es können nur Bilder hochgeladen werden.',
            'file.mimetypes' => 'Erlaubt sind JPEG, PNG, WebP und GIF.',
            'file.max' => 'Das Bild darf höchstens '.intdiv((int) config('content.max_upload_kilobytes'), 1024).' MB groß sein.',
            'alt.max' => 'Der Alternativtext darf höchstens 500 Zeichen lang sein.',
            'credits.max' => 'Die Bildrechte dürfen höchstens 300 Zeichen lang sein.',
        ];
    }
}
