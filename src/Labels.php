<?php

namespace Melasistema\MelaCms;

use Illuminate\Support\Facades\Lang;

/**
 * The texts the core shows, in the language of the request: the admin language
 * in the panel. They are in resources/lang, and a site changes a text or adds
 * a language in its own lang/vendor/mela-cms/{locale}/panel.php.
 */
class Labels
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public static function get(string $key, array $replace = []): string
    {
        [$key, $locale] = static::find($key);

        return Lang::get($key, $replace, $locale);
    }

    public static function choice(string $key, int $number): string
    {
        [$key, $locale] = static::find($key);

        return Lang::choice($key, $number, [], $locale);
    }

    /**
     * English when neither the language nor the fallback locale of the app has
     * the text: an admin language can be any that Filament has.
     *
     * @return array{string, string|null}
     */
    protected static function find(string $key): array
    {
        $key = "mela-cms::panel.{$key}";

        return [$key, Lang::has($key) ? null : 'en'];
    }
}
