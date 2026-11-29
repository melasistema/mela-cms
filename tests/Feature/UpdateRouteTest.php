<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Process;
use Melasistema\MelaCms\Install\Project;
use Melasistema\MelaCms\Install\Repository;
use Melasistema\MelaCms\Install\StubPublisher;
use Symfony\Component\Process\Process as SymfonyProcess;

/**
 * What mela:update says about git, on a real repository. Composer and the
 * fresh artisan process are faked; git is not.
 */
beforeEach(function () {
    $this->install();
    siteFile('.gitignore', "/vendor\n");
    siteFile('routes/web.php', "<?php\n");
    siteFile('public/js/filament/app.js', 'old');
    siteCore('v0.5.1');
    siteLock('v0.5.1');
    siteGit('init --quiet --initial-branch=development');
    siteGit('add .');
    siteGit('commit --quiet -m start');
});

function siteGit(string $command): string
{
    return trim(SymfonyProcess::fromShellCommandline(
        'git -c user.name=Test -c user.email=test@example.com -c commit.gpgsign=false -c core.hooksPath=/dev/null '.$command,
        test()->projectFile(''),
    )->mustRun()->getOutput());
}

function siteFile(string $file, string $contents): void
{
    @mkdir(dirname(test()->projectFile($file)), 0777, true);
    file_put_contents(test()->projectFile($file), $contents);
}

function siteCore(string $version): void
{
    siteFile('vendor/composer/installed.json', json_encode(['packages' => [['name' => 'melasistema/mela-cms', 'version' => $version]]]));
}

function siteLock(string $version): void
{
    siteFile('composer.lock', json_encode(['packages' => [['name' => 'melasistema/mela-cms', 'version' => $version]]]));
}

/** Update to v0.5.4 and return the exit code and what was printed. */
function update(?Closure $apply = null, array $options = ['--no-interaction' => true], int $applied = 0): array
{
    Process::fake([
        '*--latest*' => Process::result(json_encode(['latest' => 'v0.5.4'])),
        '*--with-all-dependencies*' => function () {
            siteCore('v0.5.4');
            siteLock('v0.5.4');

            return Process::result();
        },
        '*mela:update*' => function () use ($apply, $applied) {
            $apply && $apply();

            return Process::result(exitCode: $applied);
        },
    ]);

    return [Artisan::call('mela:update', $options), preg_replace('/ +$/m', '', Artisan::output())];
}

it('prints every command from the update to the live site, in order', function () {
    [$exit, $output] = update();

    expect($exit)->toBe(0)->and($output)->toContain(implode("\n", [
        '  php artisan test',
        '  git add composer.lock',
        '  git commit -m "fix: update MelaCMS to 0.5.4"',
        '  git push',
        '  git checkout master',
        '  git pull --ff-only',
        '  git merge development',
        '  git push',
        '  git checkout development',
        '',
    ]));
});

it('adds exactly what the update changed', function () {
    [, $output] = update(function () {
        siteFile('AGENTS.md', 'new');
        siteFile('.github/workflows/release.yml', 'new');
        siteFile(StubPublisher::RECORD, '{}');
        siteFile('public/js/filament/app.js', 'new');
        siteFile('public/js/filament/forms/repeater.js', 'new file');
        unlink(test()->projectFile('.github/dependabot.yml'));
    });

    expect($output)->toContain("  git add composer.lock AGENTS.md mela-cms.json .github/workflows/release.yml .github/dependabot.yml public/js/filament\n");
});

it('prints a git add that leaves nothing of the update behind', function () {
    // A developer's own setting must not hide the new files.
    siteGit('config status.showUntrackedFiles no');

    [, $output] = update(function () {
        siteFile('public/css/filament/a file.css', 'new');
        siteFile('CLAUDE.md', 'new');
    });

    preg_match('/^  (git add .+)$/m', $output, $command);
    siteGit(substr($command[1], 4));

    expect(siteGit('status --porcelain --untracked-files=all'))->not->toContain('??')
        ->and(siteGit('diff --name-only'))->toBe('');
});

it('names a changed file that it does not add', function () {
    [, $output] = update(fn () => siteFile('routes/web.php', "<?php\n// mine\n"));

    expect($output)->toContain('  git add composer.lock'."\n")->toContain('routes/web.php');
});

it('never changes the repository itself', function () {
    $before = siteGit('rev-parse HEAD');

    update();

    expect(siteGit('rev-parse HEAD'))->toBe($before)
        ->and(siteGit('diff --cached --name-only'))->toBe('')
        ->and(siteGit('branch --format="%(refname:short)"'))->toBe('development');
});

it('leaves the merge to a pull request on another branch', function () {
    siteGit('checkout --quiet -b dependabot/composer/mela-cms');

    [, $output] = update();

    expect($output)->toContain('  git push')->not->toContain('git checkout master')->not->toContain('git merge');
});

it('warns before Composer about what would mix with the update', function (Closure $setUp, string $warning) {
    $setUp();

    [$exit, $output] = update();

    expect($exit)->toBe(0)
        ->and(preg_replace('/\s+/', ' ', $output))->toContain($warning)
        ->and(strpos($output, 'Before you update'))->toBeLessThan(strpos($output, 'Composer'));
})->with([
    'a file not committed' => [fn () => siteFile('routes/web.php', 'mine'), 'Files are not committed: routes/web.php'],
    'a staged file' => [function () {
        siteFile('new.php', 'mine');
        siteGit('add new.php');
    }, 'Files are not committed: new.php'],
    'a branch behind its remote' => [function () {
        siteGit('commit --quiet --allow-empty -m newer');
        siteGit('update-ref refs/remotes/origin/development HEAD');
        siteGit('reset --quiet --hard HEAD~1');
        siteGit('config remote.origin.url /nowhere');
        siteGit('config remote.origin.fetch +refs/heads/*:refs/remotes/origin/*');
        siteGit('config branch.development.remote origin');
        siteGit('config branch.development.merge refs/heads/development');
    }, 'behind its remote'],
    'a vendor behind the lock file' => [function () {
        siteLock('v0.5.3');
        siteGit('commit --quiet -am pulled');
    }, 'composer install'],
    'the master branch' => [fn () => siteGit('checkout --quiet -b master'), 'You are on master'],
]);

it('stops before Composer when the developer does not go on', function () {
    siteFile('routes/web.php', 'mine');
    Process::fake(['*--latest*' => Process::result(json_encode(['latest' => 'v0.5.4']))]);

    $this->artisan('mela:update')
        ->expectsConfirmation('Update anyway?', 'no')
        ->assertFailed();

    Process::assertDidntRun(fn (PendingProcess $process) => in_array('require', (array) $process->command, true));
});

it('says nothing about git when all is in place', function () {
    expect(update()[1])->not->toContain('Before you update');
});

it('does not print the commands when applying failed', function () {
    expect(update(applied: 1)[1])->not->toContain('git add');
});

it('prints the commands when an update that stopped halfway is finished', function () {
    update(applied: 1);

    [$exit, $output] = update();

    expect($exit)->toBe(0)->and($output)->toContain('is the newest version')
        ->toContain('git commit -m "fix: update MelaCMS to 0.5.4"');
});

it('prints no commands when the newest version is already committed', function () {
    siteCore('v0.5.4');
    siteLock('v0.5.4');
    siteGit('commit --quiet -am updated');
    // A change of the lock file that is not a core update.
    siteFile('composer.lock', json_encode(['packages' => [['name' => 'melasistema/mela-cms', 'version' => 'v0.5.4'], ['name' => 'other/one', 'version' => '1']]]));

    expect(update()[1])->toContain('is the newest version')->not->toContain('git add');
});

it('still prints the commands when the update is already staged', function () {
    update(applied: 1);
    siteGit('add composer.lock');

    expect(update()[1])->toContain('  git add composer.lock');
});

it('prints no commands when composer.lock is not part of it', function (Closure $setUp) {
    siteCore('v0.5.4');
    $setUp();

    expect(update()[1])->toContain('is the newest version')->not->toContain('git add')->not->toContain('fix: update');
})->with([
    'a vendor newer than the lock file' => [fn () => null],
    'a lock file that is not in git' => [function () {
        siteGit('rm --quiet --cached composer.lock');
        siteFile('.gitignore', "/vendor\ncomposer.lock\n");
        siteGit('commit --quiet -am ignore');
        siteLock('v0.5.4');
    }],
]);

it('does not take the repository around the project for its own', function () {
    $nested = new Repository(new Project($this->projectFile('routes')), new Filesystem);
    siteFile('routes/web.php', 'mine');

    expect($nested->changed())->toBe([])->and($nested->branch())->toBeNull();
});

it('still gives the commit message without a git repository', function () {
    (new Filesystem)->deleteDirectory($this->projectFile('.git'));

    expect(update()[1])->toContain('fix: update MelaCMS to 0.5.4')->not->toContain('git add');
});

it('ships a Dependabot that looks once a week', function () {
    expect(file_get_contents($this->projectFile('.github/dependabot.yml')))->toContain('interval: weekly');
});
