<?php

namespace Modules\News\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Management\Models\Organisation;
use Modules\News\Models\NewsSection;
use Modules\News\NewsTab\NewsSectionLayout;

/**
 * A section of the organisation's news tab, created or changed in the CMS. Its feeds must be
 * the organisation's own.
 */
class SaveNewsSectionRequest extends FormRequest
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
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'key' => [
                'required', 'string', 'max:64', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('news_sections', 'key')
                    ->where('organisation_id', $this->organisation()->id)
                    ->ignore($this->route('section')),
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'show_title' => ['required', 'boolean'],
            'layout' => ['required', Rule::enum(NewsSectionLayout::class)],
            'item_limit' => ['required', 'integer', 'min:1', 'max:'.NewsSection::MAX_ITEMS],
            'manual_order' => ['required', 'boolean'],
            'link_title' => ['nullable', 'required_with:link_url', 'string', 'max:255'],
            'link_url' => ['nullable', 'required_with:link_title', 'url:http,https', 'max:2048'],
            'is_active' => ['required', 'boolean'],
            'feed_ids' => ['required', 'array', 'min:1', 'max:10'],
            'feed_ids.*' => [
                'integer', 'distinct',
                Rule::exists('feeds', 'id')
                    ->where('organisation_id', $this->organisation()->id)
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'key.required' => 'Bitte gib eine Kennung an.',
            'key.regex' => 'Die Kennung besteht aus Kleinbuchstaben, Ziffern und Bindestrichen, z. B. „neuigkeiten“.',
            'key.unique' => 'Diese Kennung hat schon ein anderer Bereich.',
            'key.max' => 'Die Kennung darf höchstens 64 Zeichen lang sein.',
            'title.max' => 'Der Titel darf höchstens 255 Zeichen lang sein.',
            'layout.required' => 'Bitte wähle eine Darstellung.',
            'layout.enum' => 'Bitte wähle eine der angebotenen Darstellungen.',
            'item_limit.required' => 'Bitte gib an, wie viele Beiträge der Bereich zeigt.',
            'item_limit.min' => 'Ein Bereich zeigt mindestens einen Beitrag.',
            'item_limit.max' => 'Ein Bereich zeigt höchstens '.NewsSection::MAX_ITEMS.' Beiträge.',
            'link_title.required_with' => 'Ein Link braucht einen Text.',
            'link_url.required_with' => 'Ein Link braucht eine Adresse.',
            'link_url.url' => 'Bitte gib eine Adresse mit http oder https an.',
            'feed_ids.required' => 'Bitte wähle mindestens einen Feed.',
            'feed_ids.min' => 'Bitte wähle mindestens einen Feed.',
            'feed_ids.max' => 'Ein Bereich zeigt höchstens 10 Feeds.',
            'feed_ids.*.exists' => 'Wähle nur Feeds dieser Organisation.',
            'feed_ids.*.distinct' => 'Jeder Feed kommt nur einmal vor.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->boolean('manual_order') && count((array) $this->input('feed_ids', [])) > 1) {
                    $validator->errors()->add('manual_order', 'Die eigene Reihenfolge gibt es nur für Bereiche mit einem Feed.');
                }
            },
        ];
    }

    /**
     * Writes the validated fields into the section; the title is kept per language.
     */
    public function fill(NewsSection $section): void
    {
        $section->fill($this->safe()->only([
            'key', 'show_title', 'layout', 'item_limit', 'manual_order', 'link_title', 'link_url', 'is_active',
        ]));

        $title = $this->validated('title');
        if (is_string($title) && $title !== '') {
            $section->setTranslation('title', app()->getLocale(), $title);
        } else {
            $section->forgetTranslations('title', asNull: true);
        }
    }

    /**
     * @return list<int>
     */
    public function feedIds(): array
    {
        return array_map('intval', $this->validated('feed_ids'));
    }
}
