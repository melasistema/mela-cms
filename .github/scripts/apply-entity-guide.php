<?php

/**
 * Applies docs/entity.md to a site, as a coding agent following it would: the
 * file blocks are written, and the two blocks that add to a file the site
 * already has (routes/web.php, config/mela-cms.php) are merged into it.
 *
 * Used by the smoke job of ci.yml: php apply-entity-guide.php <guide> <site>
 *
 * It stops with an error when the guide or the site no longer has the shape
 * it expects, so a change to either cannot make the job pass without the
 * entity.
 */
[, $guide, $site] = $argv + [null, null, null];

if (! is_file((string) $guide) || ! is_dir((string) $site)) {
    fail('Usage: php apply-entity-guide.php <guide> <site>');
}

/** The same format EntityGuideTest reads: a path in bold, then a code block. */
preg_match_all(
    '/^\*\*`([^`]+)`\*\*(, add[^\n]*)?\n\n```(\w+)\n(.*?)\n```$/ms',
    file_get_contents($guide),
    $matches,
    PREG_SET_ORDER,
);

$added = [];

foreach ($matches as [, $path, $add, $language, $code]) {
    $target = "{$site}/{$path}";

    if ($add === '') {
        is_dir(dirname($target)) || mkdir(dirname($target), 0777, true);
        file_put_contents($target, $code."\n");
        echo "Wrote {$path}\n";

        continue;
    }

    if (! is_file($target)) {
        fail("The guide adds to {$path}, which the site does not have.");
    }

    file_put_contents($target, match ($path) {
        'routes/web.php' => addRoutes(file_get_contents($target), $code),
        'config/mela-cms.php' => addToConfig(file_get_contents($target), $code),
        default => fail("The guide adds to {$path}, which this script does not know how to merge."),
    });

    $added[] = $path;
    echo "Added to {$path}\n";
}

foreach (['routes/web.php', 'config/mela-cms.php'] as $path) {
    in_array($path, $added, true) || fail("The guide no longer adds to {$path}.");
}

/**
 * The imports go after the site's own, the routes at the end of the file.
 */
function addRoutes(string $source, string $code): string
{
    preg_match_all('/^use [^;]+;\n/m', $code, $imports);
    $routes = trim(preg_replace('/^use [^;]+;\n/m', '', $code));
    $imports = array_filter($imports[0], fn (string $line) => ! str_contains($source, $line));

    if ($imports !== []) {
        $source = preg_match('/^(?:use [^;]+;\n)+/m', $source, $existing, PREG_OFFSET_CAPTURE)
            ? substr_replace($source, implode('', $imports), $existing[0][1] + strlen($existing[0][0]), 0)
            : preg_replace('/^<\?php\n\n?/', "<?php\n\n".implode('', $imports)."\n", $source, 1);
    }

    return rtrim($source)."\n\n".$routes."\n";
}

/**
 * The block of the guide replaces the key it names in the published config.
 */
function addToConfig(string $source, string $code): string
{
    preg_match('/^\'(\w+)\' => \[/', $code, $key) || fail('The config block of the guide does not start with a key.');

    $block = preg_replace('/^(?=.)/m', '    ', $code);
    $pattern = '/^    \''.$key[1].'\' => \[\n.*?^    \],\n/ms';

    preg_match($pattern, $source) || fail("config/mela-cms.php has no '{$key[1]}' key.");

    return preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $block)."\n", $source, 1);
}

function fail(string $message): never
{
    fwrite(STDERR, $message."\n");

    exit(1);
}
