<?php

namespace Melasistema\MelaCms\RichText;

use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\RichEditor\TipTapExtensions\ImageExtension as BaseImageExtension;
use Illuminate\Database\Eloquent\Collection;
use Melasistema\MelaCms\Models\Media;
use Tiptap\Editor;

/**
 * Prints a text with its images in the sizes of the media library, loaded
 * when the visitor comes near them.
 */
class Renderer extends RichContentRenderer
{
    protected ?string $sizes = null;

    /**
     * How wide the images are in the layout: the `sizes` attribute.
     */
    public function sizes(?string $sizes): static
    {
        $this->sizes = $sizes;

        return $this;
    }

    public function getTipTapPhpExtensions(): array
    {
        return array_map(
            fn (object $extension): object => $extension instanceof BaseImageExtension ? app(ImageExtension::class) : $extension,
            parent::getTipTapPhpExtensions(),
        );
    }

    protected function processFileAttachments(Editor $editor): void
    {
        parent::processFileAttachments($editor);

        $paths = [];

        $editor->descendants(function (object &$node) use (&$paths): void {
            if ($node->type === 'image') {
                $paths[] = $node->attrs->id ?? null;
            }
        });

        $files = $this->files(array_filter($paths, is_string(...)));

        $editor->descendants(function (object &$node) use ($files): void {
            if ($node->type === 'image') {
                $this->processImage($node, $files);
            }
        });
    }

    /**
     * @param  array<string>  $paths
     * @return Collection<string, Media>
     */
    protected function files(array $paths): Collection
    {
        return $paths === [] ? new Collection : Media::query()
            ->where('disk', $this->fileAttachmentsDiskName)
            ->whereIn('path', array_unique($paths))
            ->get()
            ->keyBy('path');
    }

    /**
     * @param  Collection<string, Media>  $files
     */
    protected function processImage(object $node, Collection $files): void
    {
        $attributes = $node->attrs ??= (object) [];

        unset($attributes->srcset, $attributes->sizes, $attributes->proportions);

        if (($attributes->loading ?? null) !== 'eager') {
            $attributes->loading = 'lazy';
        }

        $media = is_string($attributes->id ?? null) ? $files->get($attributes->id) : null;

        // Without an address the file is gone, whatever the library says.
        if ($media === null || blank($attributes->src ?? null)) {
            return;
        }

        if ($srcset = $media->srcset()) {
            $attributes->srcset = $srcset;
            $attributes->sizes = $this->sizesOf($media, $attributes->width ?? null);
        }

        if (blank($attributes->width ?? null) && blank($attributes->height ?? null) && $media->width && $media->height) {
            $attributes->proportions = (object) ['width' => $media->width, 'height' => $media->height];
        }
    }

    /**
     * A width in pixels that an editor gave to the image is known. Otherwise
     * the view says how wide the text is, or it is as wide as the window.
     */
    protected function sizesOf(Media $media, mixed $width): string
    {
        $pixels = is_scalar($width) && preg_match('/^(\d+(?:\.\d+)?)(?:px)?$/i', trim((string) $width), $match)
            ? $match[1]
            : null;

        $pixels ??= $this->sizes === null ? $media->width : null;

        return $pixels ? "(min-width: {$pixels}px) {$pixels}px, 100vw" : $this->sizes ?? '100vw';
    }
}
