<?php

namespace Modules\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Content\Assets\AssetRepository;
use Modules\Management\Models\Organisation;

/**
 * What every request on an organisation's assets shares: the OrganisationPolicy ability it
 * needs, the rules for an image file and for the editor data, and their messages.
 */
abstract class OrganisationAssetRequest extends FormRequest
{
    /**
     * The OrganisationPolicy ability the request needs, such as `createContent`.
     */
    abstract protected function ability(): string;

    public function authorize(): bool
    {
        return $this->user()?->can($this->ability(), $this->organisation()) ?? false;
    }

    public function organisation(): Organisation
    {
        return $this->route('organisation');
    }

    /**
     * The validated values among the keys that were sent and are not null.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public function presentValues(array $keys): array
    {
        return array_filter($this->safe()->only($keys), fn (mixed $value): bool => $value !== null);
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
            'focus.regex' => 'Der Fokuspunkt hat das Format x-y-zoom, etwa 50-50-1.',
        ];
    }

    /**
     * @return list<string>
     */
    protected function fileRules(): array
    {
        return ['required', 'file', 'image', 'mimetypes:'.implode(',', array_keys(AssetRepository::MIME_TYPES)), 'max:'.config('content.max_upload_kilobytes')];
    }

    /**
     * @return array<string, list<string>>
     */
    protected function dataRules(): array
    {
        return [
            'alt' => ['nullable', 'string', 'max:500'],
            'credits' => ['nullable', 'string', 'max:300'],
        ];
    }
}
