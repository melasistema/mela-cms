<?php

namespace Melasistema\MelaCms;

use Filament\Forms\Components\Field;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Saves what a form holds over an array that may hold more than the form
 * shows, such as a JSON column or the settings of the site.
 */
class FormValues
{
    /**
     * The fields of a form by their place in its data: `seo.title.it`.
     *
     * @return list<string>
     */
    public static function paths(Schema $form): array
    {
        $prefix = $form->getStatePath().'.';

        return array_values(array_map(
            fn (Field $field): string => Str::chopStart($field->getStatePath(), $prefix),
            $form->getFlatFields(withHidden: true),
        ));
    }

    /**
     * What the new array does not mention is kept. What a field holds is taken
     * as it is: a key removed from a key-value field stays removed.
     *
     * @param  array<mixed>  $saved
     * @param  array<mixed>  $new
     * @param  list<string>  $fields  Where the fields are in the new array.
     * @return array<mixed>
     */
    public static function merge(array $saved, array $new, array $fields = []): array
    {
        $merged = static::mergeKeys($saved, $new);

        foreach ($fields as $path) {
            if (Arr::has($new, $path)) {
                Arr::set($merged, $path, Arr::get($new, $path));
            }
        }

        return $merged;
    }

    /**
     * @param  array<mixed>  $saved
     * @param  array<mixed>  $new
     * @return array<mixed>
     */
    private static function mergeKeys(array $saved, array $new): array
    {
        // A list is replaced as a whole, so an item removed from it is gone.
        if (array_is_list($new) || array_is_list($saved)) {
            return $new;
        }

        foreach ($new as $key => $value) {
            $saved[$key] = is_array($value) && is_array($saved[$key] ?? null)
                ? static::mergeKeys($saved[$key], $value)
                : $value;
        }

        return $saved;
    }
}
