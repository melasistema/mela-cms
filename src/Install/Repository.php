<?php

namespace Melasistema\MelaCms\Install;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Process;

/**
 * The git repository of the client project, read only: the commands that
 * change it are printed for the developer, never run. Everything is empty or
 * null when the project is not the root of a repository or git is missing.
 */
final readonly class Repository
{
    /**
     * What a core update can change, besides the agent guides and the files
     * made from the core templates. Filament's assets come with its version.
     */
    private const array UPDATED = ['composer.json', 'composer.lock', ...AgentGuide::FILES, StubPublisher::RECORD];

    private const array UPDATED_DIRECTORIES = ['public/css/filament', 'public/js/filament', 'public/fonts/filament', 'public/vendor'];

    public function __construct(private Project $project, private Filesystem $files) {}

    public function branch(): ?string
    {
        return $this->git('symbolic-ref', '--quiet', '--short', 'HEAD');
    }

    /**
     * Files that differ from the last commit, new ones included.
     *
     * @return list<string>
     */
    public function changed(): array
    {
        $files = [];

        foreach (explode("\0", $this->git('status', '--porcelain', '-z', '--no-renames', '--untracked-files=all') ?? '') as $entry) {
            if ($entry !== '') {
                $files[] = substr($entry, 3);
            }
        }

        return $files;
    }

    /**
     * The commits the branch lacks, as far as the last `git fetch` knows.
     */
    public function behind(): int
    {
        return (int) $this->git('rev-list', '--count', 'HEAD..@{upstream}');
    }

    /**
     * The changed files split into what a core update writes, as arguments
     * for `git add`, and the rest.
     *
     * @return array{list<string>, list<string>}
     */
    public function split(): array
    {
        $changed = $this->changed();
        $known = array_values(array_intersect([...self::UPDATED, ...array_values(StubPublisher::FILES)], $changed));
        $rest = array_values(array_diff($changed, $known));

        foreach (self::UPDATED_DIRECTORIES as $directory) {
            $other = array_values(array_filter($rest, fn (string $file) => ! str_starts_with($file, $directory.'/')));

            if ($other !== $rest) {
                $known[] = $directory;
                $rest = $other;
            }
        }

        return [$known, $rest];
    }

    /**
     * The core release in composer.lock: the file, or the one last committed.
     */
    public function lockedCore(bool $committed = false): ?string
    {
        $path = $this->project->path('composer.lock');

        $lock = match (true) {
            $committed => $this->git('cat-file', '-p', 'HEAD:composer.lock'),
            $this->files->exists($path) => $this->files->get($path),
            default => null,
        };

        foreach (json_decode($lock ?? '', true)['packages'] ?? [] as $package) {
            if (($package['name'] ?? null) === CoreVersion::PACKAGE) {
                return ltrim($package['version'] ?? '', 'v');
            }
        }

        return null;
    }

    private function git(string ...$arguments): ?string
    {
        // Without this, git would answer for a repository around the project.
        if (! $this->files->exists($this->project->path('.git'))) {
            return null;
        }

        $result = Process::path($this->project->path())->run(['git', '--no-optional-locks', ...$arguments]);

        return $result->successful() ? rtrim($result->output(), "\r\n") : null;
    }
}
