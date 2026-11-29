<?php

namespace Melasistema\MelaCms\Filament\Concerns;

use Filament\Forms\Components\Field;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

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

            $merged = $this->mergeValues($saved, $value);

            // What a field holds is taken as it is: a key removed from a
            // key-value field stays removed.
            foreach ($paths as $path) {
                if (str_starts_with($path, $column.'.') && Arr::has($data, $path)) {
                    Arr::set($merged, Str::after($path, '.'), Arr::get($data, $path));
                }
            }

            $data[$column] = $merged;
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
        $prefix = $this->form->getStatePath().'.';

        return array_values(array_map(
            fn (Field $field): string => Str::chopStart($field->getStatePath(), $prefix),
            $this->form->getFlatFields(withHidden: true),
        ));
    }

    /**
     * @param  array<mixed>  $saved
     * @param  array<mixed>  $new
     * @return array<mixed>
     */
    private function mergeValues(array $saved, array $new): array
    {
        // A list is replaced as a whole, so an item removed from it is gone.
        if (array_is_list($new) || array_is_list($saved)) {
            return $new;
        }

        foreach ($new as $key => $value) {
            $saved[$key] = is_array($value) && is_array($saved[$key] ?? null)
                ? $this->mergeValues($saved[$key], $value)
                : $value;
        }

        return $saved;
    }
}
