<?php

namespace Melasistema\MelaCms\Concerns;

use Illuminate\Support\Arr;
use Melasistema\MelaCms\Languages;

/**
 * For a model with a nullable JSON `seo` column, filled by the SeoFields of
 * its form: a title and a description for search engines in each language,
 * an image for social networks, and whether the record is kept out of search
 * engines.
 *
 * Seo::for($model) reads these, with the title, the excerpt and the cover of
 * the record as fallbacks.
 */
trait HasSeo
{
    public function initializeHasSeo(): void
    {
        $this->mergeCasts(['seo' => 'array']);
    }

    /**
     * The title for search engines: the one written for them, or the title
     * of the record.
     */
    public function seoTitle(): ?string
    {
        return $this->seoText('title', ['title', 'name']);
    }

    /**
     * The description for search engines: the one written for them, or the
     * excerpt of the record when it has one.
     */
    public function seoDescription(): ?string
    {
        return $this->seoText('description', ['excerpt']);
    }

    /**
     * The id of the image shown when the record is shared: the one chosen
     * for that, or the cover of the record.
     */
    public function seoImageId(): int|string|null
    {
        return Arr::get($this->seo ?? [], 'image') ?: $this->getAttribute('cover_id');
    }

    public function seoNoindex(): bool
    {
        return (bool) Arr::get($this->seo ?? [], 'noindex', false);
    }

    /**
     * Language by language: what was written for search engines, then the
     * record's own text. So what was written in another language never comes
     * before a text in the language of the page.
     *
     * @param  list<string>  $attributes
     */
    protected function seoText(string $key, array $attributes): ?string
    {
        $written = Arr::get($this->seo ?? [], $key);

        foreach (app(Languages::class)->fallbacks(app()->getLocale()) as $language) {
            if (is_array($written) && filled($written[$language] ?? null)) {
                return $written[$language];
            }

            foreach ($attributes as $attribute) {
                if (method_exists($this, 'isTranslatableAttribute')
                    && $this->isTranslatableAttribute($attribute)
                    && $this->hasTranslation($attribute, $language)) {
                    return $this->getTranslation($attribute, $language, false);
                }
            }
        }

        return array_find(
            array_map($this->getAttribute(...), $attributes),
            fn (mixed $text): bool => filled($text),
        );
    }
}
