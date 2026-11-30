<?php

namespace Modules\News\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\Validator;
use Modules\News\Actions\BuildPostBlocks;
use Modules\News\Models\Post;

class UpsertPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:2', 'max:250'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'external_href' => ['nullable', 'url:http,https', 'max:2048'],
            'slug' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'feed_ids' => ['sometimes', 'array'],
            'feed_ids.*' => ['integer', 'exists:feeds,id'],
            'content' => ['nullable', 'array'],
            'header_image' => ['nullable', 'image', 'max:10240'],
            'remove_header_image' => ['sometimes', 'boolean'],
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
            BuildPostBlocks::IMAGE_NODE => [
                'mediaId' => ['required', 'integer', 'in:'.implode(',', $contentImageIds)],
                'caption' => ['nullable', 'string', 'max:500'],
            ],
            BuildPostBlocks::GALLERY_NODE => [
                'images' => ['required', 'array', 'min:2', 'max:30'],
                'images.*.mediaId' => ['required', 'integer', 'in:'.implode(',', $contentImageIds)],
            ],
            BuildPostBlocks::QUOTE_NODE => [
                'text' => ['required', 'string', 'max:1000'],
                'source' => ['nullable', 'string', 'max:250'],
            ],
            BuildPostBlocks::LINK_NODE => [
                'url' => ['required', 'url:http,https', 'max:2048'],
                'title' => ['nullable', 'string', 'max:250'],
            ],
            default => [],
        };
    }

    /**
     * @return array<int, int>
     */
    private function contentImageIds(): array
    {
        $post = $this->route('anypost');

        if (! $post instanceof Post) {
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
            'url.required' => 'Bitte gib die URL des Links an.',
            'url.url' => 'Bitte gib eine gueltige URL mit http oder https an.',
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Bitte gib einen Titel fuer den Post an.',
            'external_href.url' => 'Bitte gib eine gueltige URL mit http oder https an.',
            'slug.regex' => 'Der Slug darf nur Kleinbuchstaben, Zahlen und Bindestriche enthalten.',
            'header_image.image' => 'Es koennen nur Bilddateien als Header verwendet werden.',
            'header_image.max' => 'Das Header-Bild darf maximal 10 MB gross sein.',
        ];
    }
}
