<?php

namespace Modules\News\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Management\Models\Organisation;
use Modules\News\Content\PostContentNode;
use Modules\News\Models\Post;

abstract class UpsertPostRequest extends FormRequest
{
    public function organisation(): Organisation
    {
        return $this->route('organisation');
    }

    /**
     * The post being changed, or null while one is written: only the organisation's own.
     */
    public function ownPost(): ?Post
    {
        $id = $this->route('post');

        return $id === null
            ? null
            : once(fn (): Post => Post::query()->withNotPublished()->withArchived()->ownedBy($this->organisation())->findOrFail($id));
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:250'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'external_href' => ['nullable', 'url:http,https', 'max:2048'],
            'slug' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'feed_ids' => ['sometimes', 'array'],
            'feed_ids.*' => ['integer', Rule::exists('feeds', 'id')->where('organisation_id', $this->organisation()->id)],
            'content' => ['nullable', 'array'],
            'header_image' => ['nullable', 'image', 'max:10240'],
            'remove_header_image' => ['sometimes', 'boolean'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime', 'max:'.$this->maxVideoKilobytes()],
            'video_url' => ['nullable', 'url:http,https', 'max:2048', 'prohibits:video'],
            'video_width' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'video_height' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'video_duration' => ['nullable', 'numeric', 'min:0', 'max:86400'],
            'remove_video' => ['sometimes', 'boolean'],
            'video_poster' => ['nullable', 'image', 'max:10240'],
            'remove_video_poster' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Validates the attributes of the typed nodes (image, gallery, quote, link) at the top
     * level of the body. Pictures must belong to the post being edited.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $nodes = $this->input('content.content');

                if (! is_array($nodes)) {
                    return;
                }

                $contentImageIds = $this->contentImageIds();

                foreach ($nodes as $index => $node) {
                    $rules = is_array($node) ? $this->typedNodeRules((string) ($node['type'] ?? ''), $contentImageIds) : [];

                    if ($rules === []) {
                        continue;
                    }

                    $attributes = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
                    $nodeValidator = ValidatorFactory::make($attributes, $rules, $this->typedNodeMessages());

                    foreach ($nodeValidator->errors()->messages() as $field => $messages) {
                        foreach ($messages as $message) {
                            $validator->errors()->add("content.content.{$index}.attrs.{$field}", $message);
                        }
                    }
                }
            },
        ];
    }

    /**
     * @param  array<int, int>  $contentImageIds
     * @return array<string, array<int, mixed>>
     */
    private function typedNodeRules(string $type, array $contentImageIds): array
    {
        return match ($type) {
            PostContentNode::Image->value => [
                'mediaId' => ['required', 'integer', 'in:'.implode(',', $contentImageIds)],
                'caption' => ['nullable', 'string', 'max:500'],
            ],
            PostContentNode::Gallery->value => [
                'images' => ['required', 'array', 'min:2', 'max:30'],
                'images.*.mediaId' => ['required', 'integer', 'in:'.implode(',', $contentImageIds)],
            ],
            PostContentNode::Quote->value => [
                'text' => ['required', 'string', 'max:1000'],
                'source' => ['nullable', 'string', 'max:250'],
            ],
            PostContentNode::Link->value => [
                'url' => ['required', 'url:http,https', 'max:2048'],
                'title' => ['nullable', 'string', 'max:250'],
            ],
            PostContentNode::Video->value => [
                'url' => ['required', 'url:http,https', 'max:2048'],
                'caption' => ['nullable', 'string', 'max:500'],
                'width' => ['nullable', 'integer', 'min:1', 'max:10000'],
                'height' => ['nullable', 'integer', 'min:1', 'max:10000'],
                'duration' => ['nullable', 'numeric', 'min:0', 'max:86400'],
            ],
            default => [],
        };
    }

    /**
     * @return array<int, int>
     */
    private function contentImageIds(): array
    {
        $post = $this->ownPost();

        if ($post === null) {
            return [];
        }

        return $post->getMedia(Post::CONTENT_IMAGES_COLLECTION)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /**
     * @return array<string, string>
     */
    private function typedNodeMessages(): array
    {
        return [
            'mediaId.required' => 'Bitte lade fuer den Bildblock ein Bild hoch.',
            'mediaId.in' => 'Das Bild gehoert nicht zu diesem Post. Bitte lade es erneut hoch.',
            'images.required' => 'Eine Galerie braucht mindestens zwei Bilder.',
            'images.min' => 'Eine Galerie braucht mindestens zwei Bilder.',
            'images.max' => 'Eine Galerie darf hoechstens 30 Bilder enthalten.',
            'images.*.mediaId.in' => 'Ein Bild der Galerie gehoert nicht zu diesem Post. Bitte lade es erneut hoch.',
            'text.required' => 'Bitte gib den Text des Zitats an.',
            'url.required' => 'Bitte gib die URL an.',
            'url.url' => 'Bitte gib eine gueltige URL mit http oder https an.',
        ];
    }

    /**
     * The media library rejects larger files, so the form does too.
     */
    private function maxVideoKilobytes(): int
    {
        return (int) floor((int) config('media-library.max_file_size') / 1024);
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Bitte gib einen Titel fuer den Post an.',
            'external_href.url' => 'Bitte gib eine gueltige URL mit http oder https an.',
            'slug.regex' => 'Der Slug darf nur Kleinbuchstaben, Zahlen und Bindestriche enthalten.',
            'header_image.image' => 'Es koennen nur Bilddateien als Header verwendet werden.',
            'header_image.max' => 'Das Header-Bild darf maximal 10 MB gross sein.',
            'video.mimetypes' => 'Das Video muss eine MP4- oder MOV-Datei sein.',
            'video.max' => 'Das Video darf maximal '.(int) floor($this->maxVideoKilobytes() / 1024).' MB gross sein.',
            'video_url.url' => 'Bitte gib eine gueltige Video-URL mit http oder https an.',
            'video_url.prohibits' => 'Bitte gib entweder eine Videodatei oder eine Video-URL an.',
            'video_poster.image' => 'Es koennen nur Bilddateien als Vorschaubild verwendet werden.',
            'video_poster.max' => 'Das Vorschaubild darf maximal 10 MB gross sein.',
        ];
    }
}
