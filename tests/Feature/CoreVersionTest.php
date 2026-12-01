<?php

use Melasistema\MelaCms\Install\CoreVersion;
use Symfony\Component\Process\Process;

it('reads the installed release', function (string $version, ?string $release) {
    $this->installedPackage($version);

    expect(app(CoreVersion::class)->installed())->toBe($release);
})->with([
    'a release' => ['v0.14.0', '0.14.0'],
    'without the v' => ['0.14.0', '0.14.0'],
    'a branch' => ['dev-master', null],
    'a pre-release' => ['v1.0.0-beta1', null],
]);

it('knows no release without a Composer install of the core', function (?string $contents) {
    if ($contents !== null) {
        mkdir($this->projectFile('vendor/composer'), 0777, true);
        file_put_contents($this->projectFile('vendor/composer/installed.php'), $contents);
    }

    expect(app(CoreVersion::class)->installed())->toBeNull();
})->with([
    'no file' => [null],
    'another package' => ["<?php return ['versions' => ['filament/filament' => ['pretty_version' => 'v5.0.0']]];"],
    'only replaced by another package' => ["<?php return ['versions' => ['melasistema/mela-cms' => ['replaced' => ['*']]]];"],
    'empty' => ['<?php return [];'],
]);

// It is compiled once and read from memory on every panel page, so the process
// that runs Composer has to be told that it changed.
it('sees the new release after Composer, also with opcache on the command line', function (array $options, string $expected) {
    $this->installedPackage('v0.14.0');
    $installed = $this->projectFile('vendor/composer/installed.php');
    $bin = $this->projectFile('bin');
    mkdir($bin);
    file_put_contents("{$bin}/composer", "#!/bin/sh\nsed 's/v0.14.0/v0.15.0/' ".escapeshellarg($installed).' > '.escapeshellarg("{$bin}/new").' && mv '.escapeshellarg("{$bin}/new").' '.escapeshellarg($installed)."\n");
    chmod("{$bin}/composer", 0755);

    file_put_contents($this->projectFile('script.php'), <<<'PHP'
        <?php
        require $argv[1];

        Illuminate\Support\Facades\Facade::setFacadeApplication(new Illuminate\Container\Container);

        $core = new Melasistema\MelaCms\Install\CoreVersion(
            new Melasistema\MelaCms\Install\Project($argv[2]),
            new Illuminate\Filesystem\Filesystem,
        );

        $before = $core->installed();
        $cached = extension_loaded('Zend OPcache');
        $core->update('0.15.0');

        echo json_encode([$cached, $before, $core->installed()]);
        PHP);

    // A PHP can have it and not load it. From PHP 8.5 it is always there.
    $load = ! extension_loaded('Zend OPcache') && is_file(ini_get('extension_dir').'/opcache.so') ? ['-d', 'zend_extension=opcache'] : [];

    $process = new Process([
        PHP_BINARY, ...$load, '-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0',
        '-d', 'opcache.validate_timestamps=0', '-d', 'display_errors=1',
        // Not the deprecations: the oldest dependencies have some.
        '-d', 'error_reporting='.(E_ALL & ~E_DEPRECATED), ...$options,
        $this->projectFile('script.php'), dirname(__DIR__, 2).'/vendor/autoload.php', $this->projectFile(''),
    ], env: ['PATH' => $bin.PATH_SEPARATOR.getenv('PATH')]);
    $process->mustRun();

    // A warning would be printed here, and stop the update in a site.
    [$cached, $before, $after] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

    if (! $cached) {
        $this->markTestSkipped('This PHP has no opcache.');
    }

    expect($before)->toBe('0.14.0')->and($after)->toBe($expected);
})->with([
    'allowed' => [[], '0.15.0'],
    'a host that restricts it' => [['-d', 'opcache.restrict_api=/nowhere'], '0.14.0'],
]);
