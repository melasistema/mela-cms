<?php

namespace Melasistema\MelaCms\Console;

use Illuminate\Console\Command;
use Melasistema\MelaCms\Site\Inspector;

class InspectCommand extends Command
{
    protected $signature = 'mela:inspect
        {section?* : Only these sections: core, languages, pages, models, routes, panel, media, settings, guides}
        {--json : Print JSON, for a coding agent}';

    protected $description = 'Show what this site is made of: languages, page templates, models, routes, panel screens, media sizes, settings, guides';

    /**
     * Reads only, so it is safe on any site and before the migrations.
     */
    public function handle(Inspector $inspector): int
    {
        $sections = array_values($this->argument('section'));
        $unknown = array_diff($sections, Inspector::SECTIONS);

        if ($unknown !== []) {
            $this->components->error('Unknown section: '.implode(', ', $unknown).'. The sections are: '.implode(', ', Inspector::SECTIONS).'.');

            return self::FAILURE;
        }

        $facts = $inspector->inspect($sections);

        if ($this->option('json')) {
            $this->line((string) json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        // One fact per line with its whole path: tools that shorten the output
        // for a coding agent (laravel/pao) remove indentation.
        foreach ($facts as $section => $values) {
            $this->newLine();
            $this->line('<options=bold>'.ucfirst($section).'</>');

            foreach ($this->lines($this->compact($section, $values), $section) as $line) {
                $this->line($line);
            }
        }

        $this->newLine();

        return self::SUCCESS;
    }

    /**
     * Rows that read better on one line: a column, a route.
     */
    private function compact(string $section, mixed $values): mixed
    {
        if ($section === 'routes' && is_array($values)) {
            return array_map(fn (array $route): string => implode(' ', array_filter([
                implode('|', $route['methods']),
                $route['uri'],
                $route['name'] === null ? null : "({$route['name']})",
                $route['action'],
                $route['fallback'] ? '[fallback]' : null,
                $route['core'] ? '[core]' : null,
            ])), $values);
        }

        if ($section === 'models' && is_array($values)) {
            return array_map(fn (array $model): array => [
                ...$model,
                'columns' => $model['columns'] === null ? null : array_map(
                    fn (array $column): string => $column['name'].' '.$column['type'].($column['nullable'] ? '?' : ''),
                    $model['columns'],
                ),
            ], $values);
        }

        return $values;
    }

    /**
     * @return list<string>
     */
    private function lines(mixed $values, string $path): array
    {
        // A route is a row of its own.
        if ($path === 'routes' && is_array($values) && $values !== []) {
            return array_map(fn (string $route): string => "routes: {$route}", $values);
        }

        if (! is_array($values) || $values === [] || $this->flat($values)) {
            return ["{$path}: ".$this->scalar($values)];
        }

        if (array_is_list($values) && array_all($values, fn (mixed $item): bool => is_string($item))) {
            return array_map(fn (string $item): string => "{$path}: {$item}", $values);
        }

        $lines = [];

        foreach ($values as $key => $value) {
            array_push($lines, ...$this->lines($value, "{$path}.{$key}"));
        }

        return $lines;
    }

    /**
     * A short list of plain values goes on one line.
     *
     * @param  array<mixed>  $value
     */
    private function flat(array $value): bool
    {
        return array_is_list($value) && array_all($value, fn (mixed $item): bool => ! is_array($item)) && count($value) <= 20;
    }

    private function scalar(mixed $value): string
    {
        return match (true) {
            $value === null => 'none',
            is_bool($value) => $value ? 'yes' : 'no',
            is_array($value) => $value === [] ? 'none' : implode(', ', array_map(fn (mixed $item): string => (string) $item, $value)),
            default => (string) $value,
        };
    }
}
