<?php

namespace Melasistema\MelaCms\Site;

use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Melasistema\MelaCms\Filament\Forms\MediaPicker;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Models\Page;
use Throwable;

/**
 * The content of a site as mela:check reads it: the pages and the records
 * of the site's models, and the texts inside them.
 */
class Content
{
    public function __construct(private Inspector $inspector, private Languages $languages) {}

    /**
     * The models whose records are content: pages and the site's own, when
     * their table exists.
     *
     * @return list<class-string<Model>>
     */
    public function models(): array
    {
        $models = array_keys($this->inspector->models());

        return array_values(array_filter([Page::class, ...$models], $this->inspector->hasTable(...)));
    }

    /**
     * The records a visitor can see: the published ones of a model with drafts.
     *
     * @param  class-string<Model>  $model
     * @return iterable<Model>
     */
    public function published(string $model): iterable
    {
        $query = $model::query();

        if (method_exists($model, 'scopePublished')) {
            $query->scopes('published');
        }

        return $query->lazyById();
    }

    /**
     * Where a record is: its table and its key, `mela_pages#4`.
     */
    public static function place(Model $record): string
    {
        return $record->getTable().'#'.$record->getKey();
    }

    /**
     * A name for a record in a message: its title, or its place.
     */
    public static function name(Model $record): string
    {
        $title = $record->getAttribute('title') ?? $record->getAttribute('name');

        return is_string($title) && $title !== '' ? '"'.Str::limit($title, 60).'"' : self::place($record);
    }

    /**
     * The texts of a record, by where they are: `body.en` for a translation,
     * `fields.hero.link` inside a JSON column.
     *
     * @return array<string, string>
     */
    public function texts(Model $record): array
    {
        $texts = [];

        foreach (self::translatable($record) as $attribute) {
            // In the order of the site languages, whatever order the
            // database keeps the keys of a JSON column in (MySQL sorts them).
            $translations = self::translations($record, $attribute);
            $order = array_flip($this->languages->all());
            uksort($translations, fn ($a, $b): int => [$order[$a] ?? PHP_INT_MAX, (string) $a] <=> [$order[$b] ?? PHP_INT_MAX, (string) $b]);

            foreach ($translations as $locale => $value) {
                if (is_string($value)) {
                    $texts["{$attribute}.{$locale}"] = $value;
                }
            }
        }

        foreach ($this->jsonColumns($record) as $column) {
            $value = $record->getAttribute($column);

            foreach (is_array($value) ? Arr::dot($value) : [] as $path => $leaf) {
                if (is_string($leaf)) {
                    $texts["{$column}.{$path}"] = $leaf;
                }
            }
        }

        return $texts;
    }

    /**
     * The columns of a record cast to an array that are not translations.
     *
     * @return list<string>
     */
    public function jsonColumns(Model $record): array
    {
        $translatable = self::translatable($record);

        return array_values(array_filter(
            array_keys($record->getCasts()),
            fn (string $column): bool => $record->hasCast($column, ['array', 'json', 'object', 'collection']) && ! in_array($column, $translatable, true),
        ));
    }

    /**
     * The translated attributes of a record.
     *
     * @return list<string>
     */
    public static function translatable(Model $record): array
    {
        return method_exists($record, 'getTranslatableAttributes') ? array_values($record->getTranslatableAttributes()) : [];
    }

    /**
     * The translations of an attribute: [locale => value].
     *
     * @return array<string, mixed>
     */
    public static function translations(Model $record, string $attribute): array
    {
        return method_exists($record, 'getTranslations') ? $record->getTranslations($attribute) : [];
    }

    /**
     * Where the fields of a form that choose a file of the media library
     * are in its data: `cover_id`, `seo.image`.
     *
     * @return list<string>
     */
    public static function mediaFields(?Schema $form): array
    {
        if ($form === null) {
            return [];
        }

        try {
            $prefix = $form->getStatePath().'.';
            $fields = array_filter($form->getFlatFields(withHidden: true), fn (mixed $field): bool => $field instanceof MediaPicker);
        } catch (Throwable) {
            return [];
        }

        return array_values(array_map(fn (MediaPicker $field): string => Str::chopStart($field->getStatePath(), $prefix), $fields));
    }
}
