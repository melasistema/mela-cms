<?php

namespace Melasistema\MelaCms\Site\Checks;

use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Models\Media;
use Melasistema\MelaCms\Site\Content;
use Melasistema\MelaCms\Site\Finding;
use Melasistema\MelaCms\Site\Inspector;

/**
 * Every image has a text for who cannot see it, in every site language.
 */
class ContentAlt implements Check
{
    public function __construct(private Inspector $inspector, private Content $content, private Languages $languages) {}

    public function findings(): iterable
    {
        if ($this->inspector->hasTable(Media::class)) {
            foreach (Media::query()->where('mime_type', 'like', 'image/%')->lazyById() as $media) {
                $missing = array_filter($this->languages->all(), fn (string $locale): bool => blank($media->getTranslation('alt', $locale, false)));

                if ($missing !== []) {
                    yield Finding::warning(
                        'content.alt',
                        Content::place($media),
                        "The image {$media->name} has no alt text in ".implode(', ', $missing).'. Write it in the media library.',
                    );
                }
            }
        }

        foreach ($this->content->models() as $model) {
            foreach ($this->content->published($model) as $record) {
                foreach ($this->content->texts($record) as $path => $text) {
                    preg_match_all('/<img\b[^>]*>/i', $text, $images);

                    $bare = array_filter($images[0], fn (string $image): bool => preg_match('/\salt\s*=\s*("\s*[^"\s][^"]*"|\'\s*[^\'\s][^\']*\')/i', $image) !== 1);

                    if ($bare !== []) {
                        yield Finding::warning(
                            'content.alt',
                            Content::place($record),
                            count($bare).' image(s) in '.$path.' of '.Content::name($record).' have no alt text.',
                        );
                    }
                }
            }
        }
    }
}
