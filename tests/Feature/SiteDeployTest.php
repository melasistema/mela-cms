<?php

use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

/**
 * The server script of stubs/workflows/deploy.yml, run by bash on a directory
 * that holds a live site and an uploaded release. Only PHP is faked: it logs
 * each artisan command with the code that answered it.
 */
beforeEach(function () {
    // With a space, as a path may have one.
    $this->live = $this->projectFile('my site');

    file_put_contents($this->projectFile('php84'), <<<'BASH'
        #!/bin/bash
        case "$1" in
            -v) echo 'PHP 8.4.0' ;;
            -r) [ ! -f ../old-php ] ;;
            artisan)
                code=$(cat app/version)
                maintenance=$([ -f storage/down ] && echo down || echo live)
                echo "$code $maintenance: ${*:2}" >> ../log
                if [ -f "../fails-$code" ] && [[ "$*" =~ $(cat "../fails-$code") ]]; then exit 1; fi
                if [ "$2" = down ]; then touch storage/down; fi
                if [ "$2" = up ]; then rm storage/down; fi
                ;;
            *) [ -f "$1" ] && [ ! -f ../old-platform ] ;;
        esac
        BASH);
    chmod($this->projectFile('php84'), 0755);

    release($this->live, 'old');
    file_put_contents($this->live.'/.env', 'secret');
    file_put_contents($this->live.'/storage/upload.jpg', 'uploaded');
    file_put_contents($this->live.'/bootstrap/cache/config.php', 'old');
    release($this->live.'/.mela-next', 'new');
});

function release(string $directory, string $version): void
{
    foreach (['app', 'bootstrap/cache', 'storage', 'vendor'] as $path) {
        mkdir($directory.'/'.$path, 0755, true);
    }

    file_put_contents($directory.'/artisan', $version);
    file_put_contents($directory.'/app/version', $version);
    file_put_contents($directory.'/vendor/autoload.php', $version);
}

/** @return array<string, mixed> */
function deployStep(string $name): array
{
    $workflow = Yaml::parseFile(__DIR__.'/../../stubs/workflows/deploy.yml');

    return collect($workflow['jobs']['deploy']['steps'])->firstWhere('name', $name);
}

function deploy(): Process
{
    $process = new Process(
        ['bash', '--noprofile', '--norc', '-c', deployStep('Run post-deployment commands on server')['with']['script']],
        test()->projectFile(''),
        [
            'DEPLOY_PATH' => test()->live,
            'PHP_BIN' => test()->projectFile('php84'),
            'MAINTENANCE_TOKEN' => 'token',
        ],
    );
    $process->run();

    return $process;
}

/** @return list<string> */
function artisanLog(): array
{
    return is_file(test()->projectFile('log')) ? file(test()->projectFile('log'), FILE_IGNORE_NEW_LINES) : [];
}

function liveCode(): string
{
    return file_get_contents(test()->live.'/app/version');
}

it('uploads the release next to the live site, without leftovers', function () {
    $with = deployStep('Upload the release')['with'];

    expect($with['target'])->toBe('${{ vars.DEPLOY_PATH }}/.mela-next')
        ->and($with['rm'])->toBeTrue();
});

it('copies the release only once the previous code has put the site in maintenance', function () {
    expect(deploy()->getExitCode())->toBe(0)
        ->and(artisanLog())->toBe([
            'old live: down --render=errors::503 --secret=token',
            'new down: migrate --force',
            'new down: storage:link',
            'new down: config:cache',
            'new down: route:cache',
            'new down: view:cache',
            'new down: event:cache',
            'new down: up',
        ])
        ->and($this->live.'/storage/down')->not->toBeFile();
});

it('keeps what belongs to the server and removes the prepared release', function () {
    chmod($this->live, 0705);
    file_put_contents($this->live.'/.mela-next/.env', 'from the repository');

    expect(deploy()->getExitCode())->toBe(0)
        ->and(file_get_contents($this->live.'/.env'))->toBe('secret')
        ->and(file_get_contents($this->live.'/storage/upload.jpg'))->toBe('uploaded')
        ->and($this->live.'/bootstrap/cache/config.php')->not->toBeFile()
        ->and($this->live.'/.mela-next')->not->toBeDirectory()
        ->and(fileperms($this->live) & 0777)->toBe(0705);
});

it('does not touch the live site when the release cannot run', function (Closure $break, string $message) {
    $break();

    $deploy = deploy();

    expect($deploy->getExitCode())->not->toBe(0)
        ->and($deploy->getErrorOutput())->toContain($message)
        ->and(artisanLog())->toBe([])
        ->and(liveCode())->toBe('old')
        ->and($this->live.'/bootstrap/cache/config.php')->toBeFile();
})->with([
    'PHP is too old' => [fn () => touch(test()->projectFile('old-php')), 'Set the PHP_BIN repository variable'],
    'PHP is missing' => [fn () => unlink(test()->projectFile('php84')), 'not found on the server'],
    'PHP does not satisfy the dependencies' => [fn () => touch(test()->projectFile('old-platform')), 'The live site was not touched'],
    'the upload is incomplete' => [fn () => unlink(test()->live.'/.mela-next/vendor/autoload.php'), 'The live site was not touched'],
]);

it('goes into maintenance without a prepared page when the page cannot be made', function () {
    file_put_contents($this->projectFile('fails-old'), '--render');

    expect(deploy()->getExitCode())->toBe(0)
        ->and(array_slice(artisanLog(), 0, 3))->toBe([
            'old live: down --render=errors::503 --secret=token',
            'old live: down --secret=token',
            'new down: migrate --force',
        ]);
});

it('repairs a site whose code no longer runs', function () {
    file_put_contents($this->projectFile('fails-old'), '.');

    expect(deploy()->getExitCode())->toBe(0)
        ->and(array_slice(artisanLog(), 2, 2))->toBe([
            'new live: down --render=errors::503 --secret=token',
            'new down: migrate --force',
        ]);
});

it('makes the first deploy, on a server that has only its .env', function () {
    foreach (['app', 'bootstrap', 'storage', 'vendor'] as $path) {
        (new Process(['rm', '-r', $this->live.'/'.$path]))->mustRun();
    }
    unlink($this->live.'/artisan');

    $deploy = deploy();

    expect($deploy->getExitCode())->toBe(0)
        ->and($deploy->getOutput())->not->toContain('WARNING')
        ->and(artisanLog()[0])->toBe('new live: down --render=errors::503 --secret=token')
        ->and(liveCode())->toBe('new');
});

it('stays in maintenance when the copy or a command fails, and can be run again', function (Closure $break, Closure $repair) {
    $break();

    expect(deploy()->getExitCode())->not->toBe(0)
        ->and($this->live.'/storage/down')->toBeFile();

    $repair();

    expect(deploy()->getExitCode())->toBe(0)
        ->and(liveCode())->toBe('new')
        ->and($this->live.'/storage/down')->not->toBeFile();
})->with([
    'the migration' => [
        fn () => file_put_contents(test()->projectFile('fails-new'), 'migrate'),
        fn () => unlink(test()->projectFile('fails-new')),
    ],
    'the copy' => [
        fn () => chmod(test()->live.'/app', 0555) && chmod(test()->live.'/app/version', 0444),
        fn () => chmod(test()->live.'/app', 0755),
    ],
]);

it('does not bring the site up when maintenance is refused by both releases', function () {
    file_put_contents($this->projectFile('fails-old'), '.');
    file_put_contents($this->projectFile('fails-new'), 'down');

    expect(deploy()->getExitCode())->not->toBe(0)
        ->and(implode("\n", artisanLog()))->not->toContain('migrate');
});
