<?php

namespace Melasistema\MelaCms\Install;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Composer;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * The MelaCMS version a site has, the newest one released, and the Composer
 * call that moves the site from one to the other.
 */
final readonly class CoreVersion
{
    public const string PACKAGE = 'melasistema/mela-cms';

    public function __construct(private Project $project, private Filesystem $files) {}

    /**
     * The release in vendor/, as Composer installed it. Null for a copy that
     * is not a release (a path repository or a branch) or no Composer install.
     */
    public function installed(): ?string
    {
        $path = $this->installedPath();

        if (! $this->files->exists($path)) {
            return null;
        }

        // Read on every panel page: PHP keeps this file compiled, and Composer
        // writes the same in installed.json, which is several times larger.
        return $this->release((require $path)['versions'][self::PACKAGE]['pretty_version'] ?? '');
    }

    /**
     * The newest release, whatever the constraint in composer.json allows.
     *
     * @throws RuntimeException when Composer cannot be run or cannot read the repository
     */
    public function latest(): ?string
    {
        $result = $this->composer(['show', self::PACKAGE, '--latest', '--format=json']);

        if ($result->failed()) {
            throw new RuntimeException(trim($result->errorOutput()) ?: 'Composer failed without a message.');
        }

        return $this->release(json_decode($result->output(), true)['latest'] ?? '');
    }

    /**
     * Require the release with a constraint that allows it. Below 1.0 a new
     * minor version is outside `^0.5`, so the constraint is raised rather than
     * the package only updated.
     */
    public function update(string $version): ProcessResult
    {
        [$major, $minor] = explode('.', $version);

        $result = $this->composer(['require', self::PACKAGE.":^{$major}.{$minor}", '--with-all-dependencies']);

        // With opcache on the command line, this process would go on reading
        // the version it had before.
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($this->installedPath(), force: true);
        }

        return $result;
    }

    private function installedPath(): string
    {
        return $this->project->path('vendor/composer/installed.php');
    }

    /**
     * @param  list<string>  $arguments
     */
    private function composer(array $arguments): ProcessResult
    {
        $composer = (new Composer($this->files, $this->project->path()))->findComposer($this->composerScript());

        return Process::path($this->project->path())
            ->forever()
            ->run([...$composer, ...$arguments, '--no-interaction', '--no-ansi']);
    }

    /**
     * The `composer` on the PATH when it is a PHP script, so it runs on the PHP
     * that runs artisan. Its own `#!/usr/bin/env php` can find an older PHP
     * (shared hosts keep one as `php` and offer `php84` beside it), and the
     * scripts Composer runs after an install would then fail its platform check.
     */
    private function composerScript(): ?string
    {
        $path = (new ExecutableFinder)->find('composer');

        if ($path === null || ($handle = @fopen($path, 'r')) === false) {
            return null;
        }

        $start = (string) fgets($handle);
        fclose($handle);

        return preg_match('/^(#!.*\bphp\b|<\?php)/', $start) === 1 ? (realpath($path) ?: $path) : null;
    }

    private function release(string $version): ?string
    {
        return preg_match('/^v?(\d+\.\d+\.\d+)$/', $version, $matches) === 1 ? $matches[1] : null;
    }
}
