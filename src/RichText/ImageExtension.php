<?php

namespace Melasistema\MelaCms\RichText;

use Filament\Forms\Components\RichEditor\TipTapExtensions\ImageExtension as BaseImageExtension;

/**
 * The image of a text with what Renderer adds to it. Renderer
 * also drops what a saved text claims for them.
 */
class ImageExtension extends BaseImageExtension
{
    public function addAttributes(): array
    {
        return [
            ...parent::addAttributes(),
            'srcset' => [],
            'sizes' => [],
            // The proportions of the file, so that the page does not jump when
            // it loads. Not `width` and `height`, which are the size an editor
            // chose and are also written as a style, stronger than the CSS.
            'proportions' => [
                'renderHTML' => fn (object $attributes): ?array => isset($attributes->proportions)
                    ? ['width' => $attributes->proportions->width, 'height' => $attributes->proportions->height]
                    : null,
            ],
        ];
    }
}
