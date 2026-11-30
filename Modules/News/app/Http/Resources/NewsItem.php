<?php

namespace Modules\News\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Modules\News\Models\Post;

/**
 * A post as the apps show it in the news tab.
 *
 * @mixin Post
 */
class NewsItem extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $isInstagram = $this->extras?->get('type') === 'instagram';
        $video = NewsVideo::fromPost($this->resource);
        $title = trim((string) $this->title);
        $summary = trim((string) $this->summary);

        if ($isInstagram && str_ends_with($title, '...')) {
            $title = Str::of($title)->beforeLast('...')->append('…')->toString();
        }

        return [
            'id' => $this->id,
            'kind' => match (true) {
                $isInstagram => 'instagram',
                $video !== null => 'video',
                default => 'article',
            },
            'title' => $title,
            'summary' => $summary === '' ? null : $summary,
            'published_at' => $this->published_at?->toIso8601String(),
            'image' => NewsImage::fromMedia($this->getFirstMedia('header')),
            'video' => $video,
            'url' => $this->external_href ?: route('news.show', ['anypost' => $this->id]),
        ];
    }
}
