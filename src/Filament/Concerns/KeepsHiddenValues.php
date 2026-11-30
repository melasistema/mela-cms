<?php

namespace Melasistema\MelaCms\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;
use Melasistema\MelaCms\FormValues;

/**
 * For the edit page of a record with fields inside a JSON column, such as the
 * `seo` column of SeoFields. The form holds only the fields it shows, and
 * saving it would replace the whole column. With this trait a value the form
 * does not show is kept: a translation in a language that was removed from
 * the site, or a field of another template.
 */
trait KeepsHiddenValues
{
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return parent::handleRecordUpdate($record, $this->withHiddenValues($record, $data));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function withHiddenValues(Model $record, array $data): array
    {
        $paths = $this->fieldPaths();

        foreach ($data as $column => $value) {
            // A field that holds the whole column, such as a gallery, has no
            // hidden part.
            if (! is_array($value) || in_array($column, $paths, true)) {
                continue;
            }

            // spatie/laravel-translatable keeps the other languages by itself.
            if (method_exists($record, 'isTranslatableAttribute') && $record->isTranslatableAttribute($column)) {
                continue;
            }

            $saved = $record->getAttribute($column);

            if (! is_array($saved)) {
                continue;
            }

            $data[$column] = FormValues::merge([$column => $saved], [$column => $value], $paths)[$column];
        }

        return $data;
    }

    /**
     * The fields of the form by their place in the data: `seo.title.it`.
     *
     * @return list<string>
     */
    protected function fieldPaths(): array
    {
        return FormValues::paths($this->form);
    }
}
