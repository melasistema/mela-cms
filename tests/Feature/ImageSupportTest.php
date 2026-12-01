<?php

use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Exceptions\MissingDependencyException;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Melasistema\MelaCms\Enums\Role;
use Melasistema\MelaCms\Media\Conversions;
use Melasistema\MelaCms\Tests\Fixtures\User;
use Symfony\Component\Process\Process;

/** Pretend this PHP makes images with what `$driver` returns. */
function imagesMadeWith(Closure $driver): void
{
    app()->instance(Conversions::class, new class($driver) extends Conversions
    {
        public function __construct(protected Closure $driver) {}

        protected function manager(): ImageManager
        {
            return new ImageManager(($this->driver)());
        }
    });
}

dataset('PHP without image support', [
    'no extension' => [fn () => throw new MissingDependencyException('GD PHP extension must be installed to use this driver'), 'needs the GD or Imagick extension'],
    'no WebP' => [fn () => new class extends GdDriver
    {
        public function supports(mixed $identifier): bool
        {
            return $identifier !== Format::WEBP;
        }
    }, 'GD cannot write WebP'],
    'an extension that fails' => [fn () => throw new Error('Call to undefined function imagetypes()'), 'imagetypes()'],
]);

it('finds nothing missing in a PHP that makes the sizes', function () {
    expect(app(Conversions::class)->missing())->toBeNull();
});

it('warns at the install, and finishes it', function (Closure $driver, string $message) {
    imagesMadeWith($driver);

    $this->artisan('mela:install', ['--name' => 'Luca', '--email' => 'luca@example.com', '--password' => 'correct-horse', '--no-interaction' => true])
        ->expectsOutputToContain($message)
        ->expectsOutputToContain('MelaCMS is installed.')
        ->assertSuccessful();

    expect(User::sole()->hasRole(Role::SuperAdmin->value))->toBeTrue();
})->with('PHP without image support');

it('warns at the update, and finishes it', function (Closure $driver, string $message) {
    $this->install();
    imagesMadeWith($driver);

    $this->artisan('mela:update', ['--installed' => true])
        ->expectsOutputToContain($message)
        ->expectsOutputToContain('MelaCMS is up to date.')
        ->assertSuccessful();
})->with('PHP without image support');

it('warns at the update also when a template waits for a choice', function () {
    $this->install();
    unlink($this->projectFile('mela-cms.json'));
    file_put_contents($this->projectFile('.github/dependabot.yml'), 'mine');
    imagesMadeWith(fn () => throw new MissingDependencyException);

    $this->artisan('mela:update', ['--installed' => true, '--no-interaction' => true])
        ->expectsOutputToContain('needs the GD or Imagick extension')
        ->expectsOutputToContain('waiting for your choice')
        ->assertSuccessful();
});

it('says nothing when images work', function () {
    $this->install();

    foreach (['mela:install', 'mela:update'] as $command) {
        $this->artisan($command, ['--no-interaction' => true])->doesntExpectOutputToContain('image sizes')->assertSuccessful();
    }
});

// The CI of a site runs it, on a PHP that is not the one of the server.
it('leaves the check of the agent guides as it is', function () {
    $this->install();
    imagesMadeWith(fn () => throw new MissingDependencyException);

    $this->artisan('mela:update', ['--check' => true])->doesntExpectOutputToContain('image sizes')->assertSuccessful();
});

it('recognizes a PHP whose GD is not usable', function () {
    file_put_contents($this->projectFile('script.php'), <<<'PHP'
        <?php
        require $argv[1];

        echo new class extends Melasistema\MelaCms\Media\Conversions
        {
            protected function manager(): Intervention\Image\ImageManager
            {
                return new Intervention\Image\ImageManager(Intervention\Image\Drivers\Gd\Driver::class);
            }
        }->missing();
        PHP);

    // Laravel is not booted, and an extension cannot be unloaded: without
    // this function the driver takes GD for absent.
    $process = new Process([
        PHP_BINARY, '-d', 'disable_functions=gd_info', '-d', 'error_reporting='.(E_ALL & ~E_DEPRECATED),
        $this->projectFile('script.php'), dirname(__DIR__, 2).'/vendor/autoload.php',
    ]);

    expect($process->mustRun()->getOutput())->toContain('needs the GD or Imagick extension');
});
