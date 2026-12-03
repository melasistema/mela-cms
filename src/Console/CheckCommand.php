<?php

namespace Melasistema\MelaCms\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Melasistema\MelaCms\Site\Checker;
use Melasistema\MelaCms\Site\Finding;

class CheckCommand extends Command
{
    protected $signature = 'mela:check
        {--json : Print JSON, for a coding agent}';

    protected $description = 'Find what is wrong with this site, and the recipe that fixes it: errors in its structure, warnings in its content';

    /**
     * Reads only, so it is safe on any site and before the migrations. Fails
     * on an error, never on a warning.
     */
    public function handle(Checker $checker): int
    {
        $findings = $checker->check();
        $errors = count(array_filter($findings, fn (Finding $finding): bool => $finding->level === Finding::ERROR));
        $warnings = count($findings) - $errors;

        if ($this->option('json')) {
            $this->line((string) json_encode(
                array_map(fn (Finding $finding): array => $finding->toArray(), $findings),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ));
        } else {
            // One finding per line, whole: tools that shorten the output for a
            // coding agent (laravel/pao) remove indentation.
            foreach ($findings as $finding) {
                $this->line("{$finding->level} {$finding->code} {$finding->place}: {$finding->message}".($finding->recipe === null ? '' : " Recipe: {$finding->recipe}"));
            }

            $this->line($findings === []
                ? 'No problems found.'
                : $errors.' '.Str::plural('error', $errors).', '.$warnings.' '.Str::plural('warning', $warnings));
        }

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
