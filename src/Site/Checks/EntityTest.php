<?php

namespace Melasistema\MelaCms\Site\Checks;

use Melasistema\MelaCms\Install\Project;
use Melasistema\MelaCms\Site\Finding;
use Melasistema\MelaCms\Site\Inspector;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A model of the site that an editor or a visitor reaches is named by a test.
 */
class EntityTest implements Check
{
    public function __construct(private Inspector $inspector, private Project $project) {}

    public function findings(): iterable
    {
        $tests = null;

        foreach ($this->inspector->models() as $class => $model) {
            $resource = $model['resource'];
            $reached = $model['sitemap'] || (is_string($resource) && ! str_starts_with($resource, 'Melasistema\\MelaCms\\Filament\\'));

            if (! $reached) {
                continue;
            }

            $tests ??= $this->tests();
            $name = class_basename($class);

            if (preg_match('/\b'.preg_quote($name, '/').'\b/', $tests) !== 1) {
                yield Finding::error(
                    'entity.test',
                    (string) $model['file'],
                    "No test in tests/ names {$name}: its address on the site and its form in the panel are not tested.",
                    Finding::guide('entity.md#8-test'),
                );
            }
        }
    }

    /**
     * The PHP of the site's tests, as one text.
     */
    private function tests(): string
    {
        $root = $this->project->path('tests');

        if (! is_dir($root)) {
            return '';
        }

        $code = '';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $code .= file_get_contents($file->getPathname())."\n";
            }
        }

        return $code;
    }
}
