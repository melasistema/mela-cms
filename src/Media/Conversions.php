<?php

namespace Melasistema\MelaCms\Media;

use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Exceptions\MissingDependencyException;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Melasistema\MelaCms\Models\Media;
use RuntimeException;
use Throwable;

/**
 * Makes the sizes of an image listed under `media.conversions` in the config,
 * as WebP files next to the original. The original is never changed.
 */
class Conversions
{
    /**
     * The formats a size is made from. An SVG has no pixels to resize.
     */
    protected const array CONVERTIBLE = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];

    /**
     * What GD takes for one pixel of a decoded image: four bytes of colour,
     * with room for its own bookkeeping.
     */
    protected const int BYTES_PER_PIXEL = 5;

    /**
     * Read the dimensions of the image and write its sizes. Sets `width`,
     * `height` and `conversions` on the model without saving it.
     *
     * A file that cannot be read as an image, or an image too large for the
     * memory limit, is left with what it had: an upload does not fail because
     * of it.
     */
    public function generate(Media $media): void
    {
        $old = $media->conversions ?? [];

        try {
            foreach ($this->make($media) as $problem) {
                report($problem);
            }

            $this->removeObsolete($media, $old);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Make the sizes of a file of the library again and save it. The sizes
     * that are no longer used are deleted last, when nothing points to them.
     *
     * @return array<Throwable> What went wrong. A size that could not be made is kept as it was.
     */
    public function regenerate(Media $media): array
    {
        $problems = [];

        try {
            $old = $media->conversions ?? [];
            $problems = $this->make($media);

            $media->save();

            $this->removeObsolete($media, $old);
        } catch (Throwable $exception) {
            $problems[] = $exception;
        }

        return $problems;
    }

    /**
     * What this PHP lacks to make the sizes, or null when it can.
     */
    public function missing(): ?string
    {
        try {
            $driver = $this->manager()->driver;

            return $driver->supports(Format::WEBP)
                ? null
                : "The PHP extension {$driver->id()} cannot write WebP. MelaCMS needs GD or Imagick with WebP.";
        } catch (MissingDependencyException) {
            return 'MelaCMS needs the GD or Imagick extension of PHP, with WebP.';
        } catch (Throwable $exception) {
            return "The image extension of PHP does not work: {$exception->getMessage()}.";
        }
    }

    /**
     * Write the sizes and set them on the model. Deletes nothing that is in
     * use: what cannot be made stays as it was.
     *
     * @return array<Throwable> What went wrong.
     */
    protected function make(Media $media): array
    {
        if (! in_array($media->mime_type, static::CONVERTIBLE, true)) {
            $media->conversions = null;

            return [];
        }

        try {
            $binary = $media->storage()->get($media->path)
                ?? throw new RuntimeException("The file [{$media->path}] cannot be read.");

            // A fatal error for exceeding the memory limit cannot be caught,
            // so an image too large to decode is not decoded at all.
            [$width, $height] = getimagesizefromstring($binary) ?: [0, 0];

            if (! $this->fitsInMemory($width, $height)) {
                $media->width = $width;
                $media->height = $height;

                throw new RuntimeException("The image [{$media->path}] of {$width}x{$height} pixels needs more memory than the PHP memory limit allows. Its sizes are not made.");
            }

            $image = $this->manager()->decodeBinary($binary);
        } catch (Throwable $exception) {
            return [$exception];
        }

        $media->width = $image->width();
        $media->height = $image->height();

        // Resizing would keep the first frame only. The original still moves.
        if ($image->isAnimated()) {
            $media->conversions = null;

            return [];
        }

        $conversions = [];
        $problems = [];

        foreach (config('mela-cms.media.conversions') as $name => $size) {
            $old = $media->conversions[$name] ?? null;

            try {
                $resized = clone $image;

                isset($size['width'], $size['height'])
                    ? $resized->coverDown($size['width'], $size['height'])
                    : $resized->scaleDown($size['width'] ?? null, $size['height'] ?? null);

                $path = $this->path($media, $name);
                $contents = (string) $resized->encode(new WebpEncoder(config('mela-cms.media.quality')));
            } catch (Throwable $exception) {
                $problems[] = $exception;
                $conversions[$name] = $old;

                continue;
            }

            try {
                $this->write($media, $path, $contents);

                $conversions[$name] = ['path' => $path, 'width' => $resized->width(), 'height' => $resized->height()];
            } catch (Throwable $exception) {
                $problems[] = $exception;
                $conversions[$name] = $old !== null && $media->storage()->exists($old['path']) ? $old : null;
            }
        }

        $media->conversions = array_filter($conversions) ?: null;

        return $problems;
    }

    /**
     * Write a size over the one that may be there. When the disk stops half
     * way, what it left is deleted, so that nothing points to a broken image.
     * A file it did not touch (no permission, no connection) stays.
     */
    protected function write(Media $media, string $path, string $contents): void
    {
        $before = $this->size($media, $path);

        try {
            $written = $media->storage()->put($path, $contents);
        } catch (Throwable $exception) {
            $written = false;
        }

        if ($written) {
            return;
        }

        if ($this->size($media, $path) !== $before) {
            $media->storage()->delete($path);
        }

        throw new RuntimeException("The size [{$path}] could not be written.", previous: $exception ?? null);
    }

    protected function size(Media $media, string $path): ?int
    {
        clearstatcache();

        return $media->storage()->exists($path) ? $media->storage()->size($path) : null;
    }

    /**
     * Whether GD can hold the image, a copy of it and a size in what is left
     * of the memory limit. Imagick allocates outside of the PHP limit and
     * has limits of its own.
     */
    protected function fitsInMemory(int $width, int $height): bool
    {
        $limit = ini_parse_quantity(ini_get('memory_limit'));

        if ($limit <= 0 || extension_loaded('imagick')) {
            return true;
        }

        return $width * $height * static::BYTES_PER_PIXEL * 3 < $limit - memory_get_usage();
    }

    /**
     * @param  array<string, array{path: string, width: int, height: int}>  $old
     */
    protected function removeObsolete(Media $media, array $old): void
    {
        $obsolete = array_diff(array_column($old, 'path'), array_column($media->conversions ?? [], 'path'));

        if ($obsolete !== [] && ! $media->storage()->delete(array_values($obsolete))) {
            throw new RuntimeException('These sizes are no longer used and could not be deleted: '.implode(', ', $obsolete));
        }
    }

    protected function path(Media $media, string $conversion): string
    {
        $directory = trim(dirname($media->path), './');

        return ltrim($directory.'/conversions/', '/').pathinfo($media->path, PATHINFO_FILENAME).'-'.$conversion.'.webp';
    }

    protected function manager(): ImageManager
    {
        return new ImageManager(extension_loaded('imagick') ? ImagickDriver::class : GdDriver::class);
    }
}
