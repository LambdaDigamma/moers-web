<?php

namespace Modules\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Content\Assets\AssetRepository;
use Modules\Management\Models\Organisation;

/**
 * A new file for an existing asset. It keeps the asset's path, so content using it shows the
 * new file.
 */
class ReplaceAssetRequest extends FormRequest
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
        ];
    }
}
