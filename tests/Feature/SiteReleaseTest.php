<?php

use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

/**
 * The shell steps of stubs/workflows/release.yml, run by bash on a real git
 * remote. Only GitHub is faked: the `gh` command answers from files.
 */
beforeEach(function () {
    $this->work = $this->projectFile('release');
    mkdir($this->work.'/bin', 0777, true);

    file_put_contents($this->work.'/bin/gh', <<<'BASH'
        #!/bin/bash
        dir="$(dirname "$(dirname "$0")")"
        echo "$@" >> "$dir/gh.log"
        case "$1 $2" in
            'pr list') cat "$dir/pr" 2>/dev/null || true ;;
            'pr view') [ -f "$dir/merged" ] && cat "$dir/merged" || echo "MERGED $(git --git-dir="$dir/origin.git" rev-parse master)" ;;
            *) [ ! -f "$dir/api-fails" ] ;;
        esac
        BASH);
    file_put_contents($this->work.'/bin/sleep', "#!/bin/bash\n");
    chmod($this->work.'/bin/gh', 0755);
    chmod($this->work.'/bin/sleep', 0755);

    git('init --quiet --bare --initial-branch=master origin.git', $this->work);
    git('clone --quiet origin.git site', $this->work);
    git('checkout --quiet -B master');
    $this->tested = commit('app.php', 'feat: start');
    git('push --quiet origin master master:development');

    // What release-please leaves behind: one commit on the tested one.
    git('checkout --quiet -B release');
    $this->released = commit('CHANGELOG.md', 'chore(master): release 1.0.0');
    git('push --quiet origin release:release-please--branches--master');
    git('checkout --quiet master');
    file_put_contents($this->work.'/pr', '7');
});

function git(string $command, ?string $directory = null): string
{
    return trim(Process::fromShellCommandline(
        'git -c user.name=Test -c user.email=test@example.com -c commit.gpgsign=false -c core.hooksPath=/dev/null '.$command,
        $directory ?? test()->work.'/site',
    )->mustRun()->getOutput());
}

function commit(string $file, string $message): string
{
    file_put_contents(test()->work.'/site/'.$file, $message."\n", FILE_APPEND);
    git('add '.escapeshellarg($file));
    git('commit --quiet -m '.escapeshellarg($message));

    return git('rev-parse HEAD');
}

/** The commit a branch has on the remote. */
function remote(string $branch): string
{
    return git('rev-parse refs/heads/'.$branch, test()->work.'/origin.git');
}

/**
 * Run one step as Actions does, and return its outputs with `log` and `exit`.
 *
 * @param  array<string, string>  $env
 * @return array<string, mixed>
 */
function step(string $name, array $env = []): array
{
    $workflow = Yaml::parseFile(__DIR__.'/../../stubs/workflows/release.yml');
    $step = collect($workflow['jobs']['release']['steps'])->firstWhere('name', $name);

    expect($step['shell'])->toBe('bash');

    $script = test()->work.'/step.sh';
    $output = test()->work.'/output';
    file_put_contents($script, $step['run']);
    file_put_contents($output, '');

    $process = new Process(['bash', '--noprofile', '--norc', '-eo', 'pipefail', $script], test()->work.'/site', [
        'PATH' => test()->work.'/bin:'.getenv('PATH'),
        'GITHUB_OUTPUT' => $output,
        'GH_REPO' => 'client/site',
        'TESTED' => test()->tested,
        'BRANCH' => 'master',
        'RELEASE_BRANCH' => 'release-please--branches--master',
        ...$env,
    ]);
    $process->run();

    return [
        ...parse_ini_file($output, false, INI_SCANNER_RAW),
        'exit' => $process->getExitCode(),
        'log' => $process->getOutput().$process->getErrorOutput(),
    ];
}

const START = 'Compare the branch with the tested commit';
const MERGE = 'Merge the release PR';
const RESULT = 'Find the tag to deploy';
const SYNC = 'Bring development up to date';

it('releases exactly the tested commit plus the changelog', function () {
    expect(step(START)['state'])->toBe('tested');

    $merge = step(MERGE);

    expect($merge['exit'])->toBe(0)
        ->and($merge['ready'] ?? null)->toBe('true')
        ->and(remote('master'))->toBe($this->released);
});

it('leaves the release to the newer run when master has moved', function () {
    $newer = commit('app.php', 'fix: newer');
    git('push --quiet origin master');

    expect(step(START)['state'])->toBe('moved');

    // Also when it moves after that check.
    $merge = step(MERGE);

    expect($merge['exit'])->toBe(0)
        ->and($merge)->not->toHaveKey('ready')
        ->and($merge['log'])->toContain('has moved on')
        ->and(remote('master'))->toBe($newer);
});

it('releases nothing without a release PR', function () {
    file_put_contents($this->work.'/pr', '');

    $merge = step(MERGE);

    expect($merge['exit'])->toBe(0)
        ->and($merge)->not->toHaveKey('ready')
        ->and(remote('master'))->toBe($this->tested);
});

it('moves a release PR left on an older commit onto the tested one', function () {
    $this->tested = commit('README.md', 'docs: newer');
    git('push --quiet origin master');

    $merge = step(MERGE);

    expect($merge['ready'] ?? $merge['log'])->toBe('true')
        ->and(git('rev-parse refs/heads/master^', $this->work.'/origin.git'))->toBe($this->tested)
        ->and(remote('release-please--branches--master'))->toBe(remote('master'))
        ->and(git('diff --name-only '.$this->tested.' master', $this->work.'/origin.git'))->toBe('CHANGELOG.md');
});

it('does not merge a release PR that holds more than the changelog', function (Closure $change) {
    git('checkout --quiet release');
    $change();
    git('push --quiet --force origin HEAD:release-please--branches--master');

    $merge = step(MERGE);

    expect($merge['exit'])->toBe(0)
        ->and($merge)->not->toHaveKey('ready')
        ->and($merge['log'])->toContain('::warning::')->toContain('#7 stays open')
        ->and(remote('master'))->toBe($this->tested);
})->with([
    'another file in the release commit' => function () {
        file_put_contents(test()->work.'/site/app.php', 'untested');
        git('commit --quiet --amend --no-edit app.php');
    },
    'a file that only ends like the changelog' => function () {
        mkdir(test()->work.'/site/app');
        file_put_contents(test()->work.'/site/app/CHANGELOG.md', 'x');
        git('add app');
        git('commit --quiet --amend --no-edit');
    },
    'a second commit' => fn () => commit('app.php', 'fix: untested'),
    'a second commit that changes an allowed file' => fn () => commit('version.txt', 'chore: by hand'),
    'a second parent' => function () {
        git('checkout --quiet -B other master');
        commit('other.php', 'fix: untested');
        git('checkout --quiet release');
        git('merge --quiet --no-edit other');
    },
]);

it('leaves a conflicting release PR open', function () {
    $this->tested = commit('CHANGELOG.md', 'docs: by hand');
    git('push --quiet origin master');

    $merge = step(MERGE);

    expect($merge['exit'])->toBe(0)
        ->and($merge['log'])->toContain('#7 stays open')
        ->and(remote('master'))->toBe($this->tested);
});

it('leaves the release PR open when master is protected', function () {
    $hook = $this->work.'/origin.git/hooks/update';
    file_put_contents($hook, "#!/bin/sh\n[ \"\$1\" != refs/heads/master ]\n");
    chmod($hook, 0755);

    $merge = step(MERGE);

    expect($merge['exit'])->toBe(0)
        ->and($merge)->not->toHaveKey('ready')
        ->and($merge['log'])->toContain('master did not accept the push')->toContain('#7 stays open');
});

it('stops when GitHub reports another merge commit', function (string $answer) {
    file_put_contents($this->work.'/merged', $answer);

    $merge = step(MERGE);

    expect($merge['exit'])->toBe(1)
        ->and($merge)->not->toHaveKey('ready')
        ->and($merge['log'])->toContain('Nothing was tagged');
})->with(['OPEN ', 'MERGED ', 'MERGED 0000000000000000000000000000000000000000']);

it('resumes a release that stopped halfway', function () {
    git('push --quiet origin release:master');

    $start = step(START);

    expect($start['state'])->toBe('released')
        ->and(step(RESULT, ['STATE' => 'released', 'TIP' => $start['tip'], 'TAG' => 'v1.0.0'])['tag_name'])->toBe('v1.0.0')
        // Still no tag: never a green run that deployed nothing.
        ->and(step(RESULT, ['STATE' => 'released', 'TIP' => $start['tip'], 'TAG' => ''])['exit'])->toBe(1);

    // All jobs run again after a complete release.
    git('tag v1.0.0 release');
    git('push --quiet origin v1.0.0');

    expect(step(RESULT, ['STATE' => 'released', 'TIP' => $start['tip'], 'TAG' => ''])['tag_name'])->toBe('v1.0.0');
});

it('deploys nothing when nothing was released', function () {
    $result = step(RESULT, ['STATE' => 'tested', 'TIP' => $this->tested, 'TAG' => '']);

    expect($result['exit'])->toBe(0)->and($result['tag_name'])->toBe('');
});

it('fails when the merged release got no tag', function () {
    // An older release tagged by this run does not stand in for the new one.
    $result = step(RESULT, ['STATE' => 'tested', 'READY' => 'true', 'TAG' => 'v0.9.0', 'NEW_TAG' => '']);

    expect($result['exit'])->toBe(1);
});

it('fast-forwards development to the release', function () {
    git('push --quiet origin release:master');

    expect(step(SYNC)['exit'])->toBe(0)
        ->and(remote('development'))->toBe($this->released)
        ->and($this->work.'/gh.log')->not->toBeFile();
});

it('merges the release into a development that moved on, and only warns when it cannot', function () {
    git('push --quiet origin release:master');
    $own = commit('next.php', 'feat: next');
    git('push --quiet origin HEAD:development');

    $sync = step(SYNC);

    expect($sync['exit'])->toBe(0)
        ->and($sync['log'])->not->toContain('::warning::')
        ->and(remote('development'))->toBe($own)
        ->and(file_get_contents($this->work.'/gh.log'))->toContain('base=development -f head='.$this->released);

    touch($this->work.'/api-fails');
    $sync = step(SYNC);

    expect($sync['exit'])->toBe(0)->and($sync['log'])->toContain('::warning::');
});

it('does not need a development branch', function () {
    git('push --quiet origin --delete development');

    expect(step(SYNC)['exit'])->toBe(0)
        ->and(git('branch --list development', $this->work.'/origin.git'))->toBe('');
});
