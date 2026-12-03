<?php

namespace Melasistema\MelaCms\Site\Checks;

use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\RichContent;
use Melasistema\MelaCms\Site\Content;
use Melasistema\MelaCms\Site\Finding;

/**
 * A published record has each text of the default language in the other
 * site languages too.
 */
class ContentTranslation implements Check
{
    public function __construct(private Content $content, private Languages $languages) {}

    public function findings(): iterable
    {
        $default = $this->languages->default();

        foreach ($this->content->models() as $model) {
            if (! method_exists($model, 'getTranslatableAttributes')) {
                continue;
            }

            foreach ($this->content->published($model) as $record) {
                $missing = [];

                foreach (array_diff(Content::translatable($record), ['slug']) as $attribute) {
                    $translations = Content::translations($record, $attribute);

                    if (! $this->isText($translations[$default] ?? null)) {
                        continue;
                    }

                    foreach ($this->languages->translations() as $locale) {
                        if (! $this->isText($translations[$locale] ?? null)) {
                            $missing[$locale][] = $attribute;
                        }
                    }
                }

                if ($missing !== []) {
                    $where = implode('; ', array_map(
                        fn (string $locale, array $attributes): string => "in {$locale}: ".implode(', ', $attributes),
                        array_keys($missing),
                        $missing,
                    ));

                    yield Finding::warning(
                        'content.translation',
                        Content::place($record),
                        Content::name($record)." is published with texts missing {$where}. A visitor in that language reads them in another language.",
                    );
                }
            }
        }
    }

    private function isText(mixed $value): bool
    {
        return filled($value) && ! RichContent::isEmpty($value);
    }
}
