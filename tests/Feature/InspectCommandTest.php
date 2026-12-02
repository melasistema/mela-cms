<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\Tests\Fixtures\Post;
use Melasistema\MelaCms\Tests\Fixtures\SitePageResource;
use Melasistema\MelaCms\Tests\Fixtures\SiteSettingsPage;

// In a site the core is in vendor/, also when Composer links it to a clone.
beforeEach(fn () => (new Filesystem)->ensureDirectoryExists(test()->projectFile('vendor/melasistema/mela-cms')));

/**
 * @param  list<string>  $sections
 * @return array<string, mixed>
 */
function inspect(array $sections = []): array
{
    expect(Artisan::call('mela:inspect', ['section' => $sections, '--json' => true]))->toBe(0);

    return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * A site with a template of its own, an entity in the sitemap and a model
 * in app/Models that Composer would load. Returns the class of that model,
 * named per test: a class is declared once per process.
 */
function inspectedSite(): string
{
    test()->install(['--locales' => 'it,en']);

    $files = new Filesystem;
    $files->ensureDirectoryExists(test()->projectFile('resources/views/pages'));
    $files->put(test()->projectFile('resources/views/pages/home.blade.php'), '<h1>{{ $page->title }}</h1>');
    View::addLocation(test()->projectFile('resources/views'));

    $files->ensureDirectoryExists(test()->projectFile('app/Models'));
    $note = 'Note'.substr(md5(test()->projectFile('')), 0, 8);
    $files->put(test()->projectFile("app/Models/{$note}.php"), <<<PHP
        <?php

        namespace App\\Models;

        use Illuminate\\Database\\Eloquent\\Model;

        class {$note} extends Model
        {
            protected \$table = 'notes';
        }
        PHP);
    require_once test()->projectFile("app/Models/{$note}.php");

    Schema::create('posts', function (Blueprint $table) {
        $table->id();
        $table->json('title');
        $table->json('slug');
        $table->timestamp('published_at')->nullable();
        $table->timestamps();
    });
    Post::create(['title' => ['it' => 'Notizie'], 'slug' => ['it' => 'notizie'], 'published_at' => now()]);
    config()->set('mela-cms.sitemap', [Page::class, Post::class, 'services']);

    $home = Page::create(['title' => ['it' => 'Casa', 'en' => 'Home'], 'slug' => ['it' => 'casa'], 'template' => 'home', 'published_at' => now()]);
    Page::create(['title' => ['it' => 'Bozza'], 'slug' => ['it' => 'bozza']]);
    app(Settings::class)->merge('site', ['home_page' => $home->getKey(), 'contact' => ['email' => 'info@example.com']]);

    return "App\\Models\\{$note}";
}

it('tells the languages, the page templates and the home page', function () {
    inspectedSite();

    $facts = inspect(['languages', 'pages']);

    expect($facts['languages'])->toMatchArray([
        'default' => 'it',
        'all' => ['it', 'en'],
        'fallbacks' => ['it' => ['it', 'en'], 'en' => ['en', 'it']],
        'home' => ['it' => 'http://localhost', 'en' => 'http://localhost/en'],
    ])
        ->and($facts['pages']['templates']['home'])->toMatchArray([
            'view' => 'pages.home',
            'file' => 'resources/views/pages/home.blade.php',
            'pages' => 1,
        ])
        ->and($facts['pages']['templates']['default'])->toMatchArray([
            'view' => 'mela-cms::pages.default',
            'file' => 'vendor/melasistema/mela-cms/resources/views/pages/default.blade.php',
            'pages' => 1,
        ])
        ->and($facts['pages']['home'])->toMatchArray(['title' => ['it' => 'Casa', 'en' => 'Home'], 'template' => 'home', 'published' => true])
        ->and($facts['pages']['published'])->toBe(1)
        ->and($facts['pages']['total'])->toBe(2)
        ->and($facts['pages']['form'])->toContain('title.it', 'title.en', 'slug.it', 'body.en', 'template', 'published_at', 'cover_id');
});

it('tells the models of the site with their columns, traits and screens', function () {
    $note = inspectedSite();

    $models = inspect(['models'])['models'];

    expect(array_keys($models))->toContain(Post::class, $note)
        ->and($models[Post::class])->toMatchArray([
            'table' => 'posts',
            'translatable' => ['title', 'slug'],
            'traits' => ['HasSlug', 'HasTranslations', 'Publishable'],
            'sitemap' => true,
            'resource' => null,
            'records' => 1,
        ])
        ->and(array_column($models[Post::class]['columns'], 'name'))->toBe(['id', 'title', 'slug', 'published_at', 'created_at', 'updated_at'])
        ->and($models[$note])->toMatchArray([
            'file' => 'app/Models/'.class_basename($note).'.php',
            'table' => 'notes',
            'columns' => null,
            'records' => null,
            'sitemap' => false,
        ])
        ->and($models)->not->toHaveKey(Page::class);
});

it('tells the routes a visitor reaches, without the panel', function () {
    $this->install();
    Route::get('/servizi', fn () => 'ok')->name('services.index');

    $routes = collect(inspect(['routes'])['routes'])->keyBy('uri');

    expect($routes['/servizi'])->toMatchArray(['methods' => ['GET'], 'name' => 'services.index', 'action' => 'Closure', 'core' => false])
        ->and($routes['/sitemap.xml']['core'])->toBeTrue()
        ->and($routes->firstWhere('fallback', true)['core'])->toBeTrue()
        ->and($routes->keys()->filter(fn (string $uri) => str_starts_with($uri, '/admin') || str_starts_with($uri, '/livewire')))->toBeEmpty();
});

it('tells which core screens the site replaced, and the Settings fields a view reads', function () {
    $this->install();
    config()->set('mela-cms.resources.pages', SitePageResource::class);
    config()->set('mela-cms.pages.settings', SiteSettingsPage::class);
    app(Settings::class)->merge('site', ['contact' => ['email' => 'info@example.com']]);

    $facts = inspect(['pages', 'panel', 'settings']);

    expect($facts['pages']['form'])->toContain('fields.hero.link', 'fields.hero.button.en')
        ->and($facts['panel']['path'])->toBe('/admin')
        ->and($facts['panel']['core']['resources.pages'])->toMatchArray(['class' => SitePageResource::class, 'replaced' => true])
        ->and($facts['panel']['core']['resources.media']['replaced'])->toBeFalse()
        ->and($facts['settings']['page'])->toBe(SiteSettingsPage::class)
        ->and($facts['settings']['fields'])->toContain('site.name.en', 'site.contact.email', 'site.booking_url', 'site.social.instagram')
        ->and($facts['settings']['saved'])->toBe(['contact' => ['email' => 'info@example.com']]);
});

it('tells the media sizes and the guides of the core', function () {
    $this->install();
    $facts = inspect(['media', 'guides']);

    expect($facts['media'])->toMatchArray(['disk' => 'public', 'sizes' => config('mela-cms.media.conversions'), 'files' => 0])
        ->and($facts['guides'])->toHaveKey('vendor/melasistema/mela-cms/docs/entity.md');
});

it('answers before the migrations have run', function () {
    expect(Schema::hasTable('mela_pages'))->toBeFalse();

    $facts = inspect();

    expect($facts['pages'])->toMatchArray(['home' => null, 'published' => null, 'total' => null])
        ->and($facts['pages']['templates']['default']['pages'])->toBeNull()
        ->and($facts['media']['files'])->toBeNull()
        ->and($facts['settings']['saved'])->toBe([]);
});

it('changes no file and no row', function () {
    inspectedSite();

    $snapshot = function (): array {
        $files = collect((new Filesystem)->allFiles(test()->projectFile(''), true))
            ->mapWithKeys(fn (SplFileInfo $file) => [$file->getPathname() => md5_file($file->getPathname())])
            ->sortKeys()
            ->all();

        $rows = collect(Schema::getTableListing(schemaQualified: false))
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->get()->map(fn ($row) => (array) $row)->all()])
            ->sortKeys()
            ->all();

        return [$files, $rows];
    };

    $before = $snapshot();

    inspect();
    $this->artisan('mela:inspect')->assertSuccessful();

    expect($snapshot())->toBe($before);
});

it('prints the facts for a person, and refuses a section it does not know', function () {
    inspectedSite();

    $this->artisan('mela:inspect', ['section' => ['languages']])
        ->expectsOutputToContain('Languages')
        ->expectsOutputToContain('default: it')
        ->expectsOutputToContain('all: it, en')
        ->assertSuccessful();

    $this->artisan('mela:inspect', ['section' => ['menus']])
        ->expectsOutputToContain('Unknown section: menus')
        ->assertFailed();
});
