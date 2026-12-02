<?php

namespace Modules\News\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\News\Models\Post;

class StorePostContentImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->ownPost()) ?? false;
    }

    /**
     * The post of the organisation in the URL that takes the picture.
     */
    public function ownPost(): Post
    {
        return once(fn (): Post => Post::query()->withNotPublished()->withArchived()->ownedBy($this->route('organisation'))->findOrFail($this->route('post')));
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'image' => ['required', 'image', 'mimetypes:'.implode(',', Post::CONTENT_IMAGE_MIME_TYPES), 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.required' => 'Bitte waehle ein Bild aus.',
            'image.image' => 'Es koennen nur Bilddateien eingefuegt werden.',
            'image.mimetypes' => 'Erlaubt sind JPEG, PNG, WebP und GIF.',
            'image.max' => 'Das Bild darf maximal 10 MB gross sein.',
        ];
    }
}
