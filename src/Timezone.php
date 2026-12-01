<?php

namespace Melasistema\MelaCms;

use DateTimeInterface;
use DateTimeZone;
use Exception;
use Illuminate\Support\Carbon;

/**
 * The timezone of the site: the one editors write dates in, and the one
 * visitors read them in. Dates are stored in the timezone of the app, which
 * stays as it is: changing it would move every date already saved.
 *
 * What an admin chose on the Settings page wins, then the config.
 */
class Timezone
{
    public static function name(): string
    {
        return static::chosen() ?? static::default();
    }

    /**
     * The one used until an admin chooses.
     */
    public static function default(): string
    {
        return static::valid(config('mela-cms.timezone')) ?? config('app.timezone');
    }

    /**
     * The one an admin chose. Null when there is none, or it does not exist.
     */
    public static function chosen(): ?string
    {
        return static::valid(app(Settings::class)->get('site.timezone'));
    }

    /**
     * A date as the site shows it, in the language of the request. The given
     * one is not changed.
     *
     *     {{ Timezone::local($post->published_at)?->isoFormat('LL') }}
     */
    public static function local(?DateTimeInterface $date): ?Carbon
    {
        return $date === null ? null : Carbon::instance($date)->setTimezone(static::name())->locale(app()->getLocale());
    }

    /**
     * The timezones an admin can choose: [name => name].
     *
     * @return array<string, string>
     */
    public static function available(): array
    {
        // One PHP accepts but does not list, such as +02:00, stays once saved.
        $names = array_filter([...DateTimeZone::listIdentifiers(), static::chosen()]);

        return array_combine($names, array_map(fn (string $name) => str_replace('_', ' ', $name), $names));
    }

    private static function valid(mixed $name): ?string
    {
        if (! is_string($name)) {
            return null;
        }

        try {
            new DateTimeZone($name);
        } catch (Exception) {
            return null;
        }

        return $name;
    }
}
