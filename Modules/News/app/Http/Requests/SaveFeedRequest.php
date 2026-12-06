<?php

namespace Modules\News\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Management\Models\Organisation;
use Modules\News\Models\Feed;
use Modules\News\Models\Post;

/**
 * A feed of the organisation, created or changed by a member, with its posts in order. A feed
 * takes the organisation's own posts; posts of others it already has may stay. The identifier
 * is set once, when the feed is created.
 */
class SaveFeedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('arrangeNews', $this->organisation()) ?? false;
    }

    public function organisation(): Organisation
    {
        return $this->route('organisation');
    }

    /**
     * The feed being changed, or null while one is created.
     */
    public function feed(): ?Feed
    {
        $feed = $this->route('feed');

        return $feed === null ? null : Feed::query()->withTrashed()->ownedBy($this->organisation())->findOrFail($feed);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $feed = $this->feed();

        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            ...($feed === null ? [
                'identifier' => ['required', 'string', 'min:2', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('feeds', 'identifier')],
            ] : []),
            'posts' => ['sometimes', 'array'],
            'posts.*.id' => [
                'required', 'integer',
                Rule::in(Post::query()
                    ->withNotPublished()
                    ->withArchived()
                    ->where(fn ($posts) => $posts
                        ->where('organisation_id', $this->organisation()->id)
                        ->when($feed, fn ($posts) => $posts->orWhereHas('feeds', fn ($feeds) => $feeds->whereKey($feed->id))))
                    ->pluck('id')
                    ->all()),
            ],
            'posts.*.order' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Bitte gib einen Namen an.',
            'name.min' => 'Der Name muss mindestens 2 Zeichen lang sein.',
            'name.max' => 'Der Name darf höchstens 255 Zeichen lang sein.',
            'identifier.required' => 'Bitte gib eine Kennung an.',
            'identifier.regex' => 'Die Kennung besteht aus Kleinbuchstaben, Ziffern und Bindestrichen.',
            'identifier.unique' => 'Diese Kennung hat schon ein anderer Feed.',
            'posts.*.id.in' => 'Ein Feed nimmt nur Beiträge dieser Organisation auf.',
        ];
    }
}
