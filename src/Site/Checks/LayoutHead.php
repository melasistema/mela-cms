<?php

namespace Melasistema\MelaCms\Site\Checks;

use Illuminate\Support\Str;
use Melasistema\MelaCms\Install\Project;
use Melasistema\MelaCms\Site\Finding;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A view with a <head> prints the tags of the core and writes none of them
 * by hand.
 */
class LayoutHead implements Check
{
    /**
     * Tags @seo prints, [pattern => as written in a message].
     */
    private const array SEO_TAGS = [
        '/<title[\s>]/i' => '<title>',
        '/<meta\s[^>]*name\s*=\s*["\']description["\']/i' => '<meta name="description">',
        '/<link\s[^>]*rel\s*=\s*["\']canonical["\']/i' => '<link rel="canonical">',
        '/<meta\s[^>]*name\s*=\s*["\']robots["\']/i' => '<meta name="robots">',
        '/<meta\s[^>]*property\s*=\s*["\']og:/i' => '<meta property="og:...">',
    ];

    public function __construct(private Project $project) {}

    public function findings(): iterable
    {
        $root = $this->project->path('resources/views');

        if (! is_dir($root)) {
            return;
        }

        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = Str::after($file->getPathname(), $root.'/');
            }
        }

        sort($files);

        foreach ($files as $view) {
            if (! $this->isShown($view)) {
                continue;
            }

            $html = (string) file_get_contents("{$root}/{$view}");

            if (preg_match('/<head[\s>]/i', $html) !== 1) {
                continue;
            }

            $place = "resources/views/{$view}";
            $missing = array_values(array_filter(['@seo', '@hreflang'], fn (string $directive): bool => preg_match('/'.$directive.'\b/', $html) !== 1));

            if ($missing !== []) {
                yield Finding::error(
                    'layout.head',
                    $place,
                    'The <head> does not print '.implode(' and ', $missing).': the pages shown with it miss the title, description, canonical or language links the core makes for them.',
                    Finding::guide('entity.md#6-views'),
                );
            }

            $written = array_values(array_filter(self::SEO_TAGS, fn (string $tag, string $pattern): bool => preg_match($pattern, $html) === 1, ARRAY_FILTER_USE_BOTH));

            if ($written !== []) {
                yield Finding::error(
                    'layout.head',
                    $place,
                    'The <head> writes '.implode(', ', $written).' by hand: @seo prints them from the page and the Settings page. Remove them.',
                    Finding::guide('entity.md#6-views'),
                );
            }
        }
    }

    /**
     * Whether a visitor can get the view: not a mail, not a published view
     * of a package, and not Laravel's welcome view after no route shows it.
     */
    private function isShown(string $view): bool
    {
        $directories = explode('/', dirname($view));

        if (array_intersect($directories, ['vendor', 'mail', 'emails']) !== []) {
            return false;
        }

        return $view !== 'welcome.blade.php' || $this->routesName('welcome');
    }

    private function routesName(string $view): bool
    {
        foreach (glob($this->project->path('routes/*.php')) ?: [] as $file) {
            if (preg_match('/[\'"]'.preg_quote($view, '/').'[\'"]/', (string) file_get_contents($file)) === 1) {
                return true;
            }
        }

        return false;
    }
}
