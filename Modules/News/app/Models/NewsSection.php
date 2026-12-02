<?php

namespace Modules\News\Models;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Management\Models\Concerns\BelongsToOrganisation;
use Modules\News\Database\Factories\NewsSectionFactory;
use Modules\News\NewsTab\NewsSectionLayout;
use Spatie\Translatable\HasTranslations;

/**
 * A section of an organisation's news tab: the posts of its feeds, drawn with its layout.
 * `key` is the id the apps receive. The title is the first feed's name unless a title is
 * given; `show_title` off shows none. Manual order (the feed's publications.order) applies
 * to sections with one feed.
 */
class NewsSection extends Model
{
    use BelongsToOrganisation;
    use HasFactory;
    use HasTranslations;

    /**
     * The most posts one section shows.
     */
    public const MAX_ITEMS = 50;

    protected $fillable = [
        'key', 'title', 'show_title', 'layout', 'item_limit', 'manual_order',
        'link_title', 'link_url', 'position', 'is_active',
    ];

    /**
     * @var list<string>
     */
    public array $translatable = ['title'];

    public static function newFactory(): NewsSectionFactory
    {
        return NewsSectionFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'layout' => NewsSectionLayout::class,
            'show_title' => 'boolean',
            'manual_order' => 'boolean',
            'is_active' => 'boolean',
            'item_limit' => 'integer',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsToMany<Feed, $this>
     */
    public function feeds(): BelongsToMany
    {
        return $this->belongsToMany(Feed::class, 'news_section_feed')
            ->withPivot('position')
            ->orderByPivot('position');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }

    public function scopeInTabOrder(Builder $query): Builder
    {
        return $query->orderBy($this->qualifyColumn('position'))->orderBy($this->qualifyColumn('id'));
    }

    /**
     * The title in the current language, else the first one given, else the first feed's name;
     * null when the section shows no title.
     */
    public function displayTitle(): ?string
    {
        if (! $this->show_title) {
            return null;
        }

        $titles = array_filter($this->getTranslations('title'), fn (mixed $title): bool => is_string($title) && $title !== '');

        if ($titles !== []) {
            return $titles[app()->getLocale()] ?? reset($titles);
        }

        $name = $this->feeds->first()?->name;

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * @return array{title: string, url: string}|null
     */
    public function link(): ?array
    {
        if ($this->link_title === null || $this->link_url === null) {
            return null;
        }

        return ['title' => $this->link_title, 'url' => $this->link_url];
    }
}
