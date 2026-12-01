<?php

namespace Melasistema\MelaCms\Console\Concerns;

use Melasistema\MelaCms\Media\Conversions;

/**
 * Warns when the image sizes cannot be made. Never stops a command: a site
 * works without them, with the originals only, and the PHP of the command
 * line can differ from the one that serves the site.
 */
trait ChecksImages
{
    protected function warnAboutImages(): void
    {
        $missing = $this->laravel->make(Conversions::class)->missing();

        if ($missing === null) {
            return;
        }

        $this->components->warn("{$missing} Until then an uploaded image has no image sizes, only its original.");
        $this->components->bulletList([
            'This is the PHP of the command line. Check the one that serves the site too, if it is another.',
            'When it is solved, run `php artisan mela:media-regenerate` for the images already uploaded.',
        ]);
    }
}
