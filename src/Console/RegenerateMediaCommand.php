<?php

namespace Melasistema\MelaCms\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Melasistema\MelaCms\Media\Conversions;
use Melasistema\MelaCms\Models\Media;

class RegenerateMediaCommand extends Command
{
    protected $signature = 'mela:media-regenerate';

    protected $description = 'Make the image sizes of every file in the media library again, after `media.conversions` changed in the config';

    public function handle(Conversions $conversions): int
    {
        $count = 0;
        $failed = 0;

        Media::query()->lazyById()->each(function (Media $media) use ($conversions, &$count, &$failed) {
            $problems = $conversions->regenerate($media);

            foreach ($problems as $problem) {
                report($problem);

                $this->components->error("[{$media->getKey()}] {$media->name}: {$problem->getMessage()}");
            }

            $problems === [] ? $count++ : $failed++;
        });

        $this->components->info("Image sizes made again for {$count} ".Str::plural('file', $count).'.');

        if ($failed > 0) {
            $this->components->error("{$failed} ".Str::plural('file', $failed).' had a problem, listed above. A size that could not be made again was not replaced. Fix the cause and run the command again.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
