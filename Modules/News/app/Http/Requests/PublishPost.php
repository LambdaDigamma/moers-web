<?php

namespace Modules\News\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\News\Models\Post;

/**
 * Publishing a post of the organisation now or at a time.
 */
class PublishPost extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('publish', $this->ownPost()) ?? false;
    }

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
            'published_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'published_at.date' => 'Bitte gib einen gültigen Zeitpunkt an.',
        ];
    }
}
