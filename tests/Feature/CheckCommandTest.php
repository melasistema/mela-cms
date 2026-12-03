<?php

use Filament\Facades\Filament;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Melasistema\MelaCms\Models\Media;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\Tests\Fixtures\PlainPageResource;

beforeEach(function () {
    (new Filesystem)->ensureDirectoryExists(test()->projectFile('vendor/melasistema/mela-cms'));
    Storage::fake('public');
});

/**
 * The findings of mela:check, and whether it failed.
 *
 * @return array{0: list<array<string, mixed>>, 1: int}
 */
function check(): array
{
    $exitCode = Artisan::call('mela:check', ['--json' => true]);

    return [json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR), $exitCode];
}

/**
 * The findings of one code.
 *
 * @return list<array<string, mixed>>
 */
function findings(string $code): array
{
    return array_values(array_filter(check()[0], fn (array $finding): bool => $finding['code'] === $code));
}

/**
 * A site in Italian and English, with a published home page.
 */
function checkedSite(): Page
{
    test()->install(['--locales' => 'it,en']);

    $home = Page::create(['title' => ['it' => 'Casa', 'en' => 'Home'], 'slug' => ['it' => 'casa', 'en' => 'home'], 'published_at' => now()]);
    app(Settings::class)->merge('site', ['home_page' => $home->getKey()]);

    return $home;
}

function view_file(string $path, string $contents): void
{
    $files = new Filesystem;
    $files->ensureDirectoryExists(dirname(test()->projectFile($path)));
    $files->put(test()->projectFile($path), $contents);
}

it('finds nothing wrong on a site just installed, except that it has no home page', function () {
    $this->install(['--locales' => 'it,en']);

    [$findings, $exitCode] = check();

    expect($exitCode)->toBe(0)
        ->and(array_column($findings, 'code'))->toBe(['content.home']);
});

it('says what is wrong, where, and the recipe that fixes it, one line each', function () {
    checkedSite();
    Page::create(['title' => ['it' => 'Vecchia'], 'slug' => ['it' => 'vecchia'], 'template' => 'gone', 'published_at' => now()]);

    $this->artisan('mela:check')
        ->expectsOutputToContain('error template.view mela_pages#2: ')
        ->expectsOutputToContain('warning content.translation mela_pages#2: ')
        ->expectsOutputToContain('1 error, 1 warning')
        ->assertFailed();
});

it('passes with warnings only', function () {
    checkedSite();
    Page::create(['title' => ['it' => 'Chi siamo'], 'slug' => ['it' => 'chi-siamo'], 'published_at' => now()]);

    [$findings, $exitCode] = check();

    expect($exitCode)->toBe(0)
        ->and($findings)->toHaveCount(1)
        ->and($findings[0])->toMatchArray(['code' => 'content.translation', 'level' => 'warning', 'place' => 'mela_pages#2']);
});

it('finds a layout that does not print the head tags of the core, or writes its own', function () {
    checkedSite();
    view_file('resources/views/components/layout.blade.php', "<html>\n<head>\n    <title>Studio</title>\n    @seo\n</head>\n<body>{{ \$slot }}</body>\n</html>");
    view_file('resources/views/components/plain.blade.php', "<html>\n<head>\n    @seo\n    @hreflang\n</head>\n<body>{{ \$slot }}</body>\n</html>");
    view_file('resources/views/vendor/mail/html/layout.blade.php', "<html>\n<head>\n<title>{{ config('app.name') }}</title>\n</head>\n</html>");
    view_file('resources/views/welcome.blade.php', "<html>\n<head>\n<title>Laravel</title>\n</head>\n</html>");

    $layout = findings('layout.head');

    expect($layout)->toHaveCount(2)
        ->and(array_column($layout, 'place'))->each->toBe('resources/views/components/layout.blade.php')
        ->and($layout[0]['level'])->toBe('error')
        ->and($layout[0]['recipe'])->toBe('vendor/melasistema/mela-cms/docs/entity.md#6-views')
        ->and(implode(' ', array_column($layout, 'message')))->toContain('@hreflang', '<title>');

    // Laravel's welcome view counts once a route shows it.
    view_file('routes/web.php', "<?php\n\nRoute::view('/benvenuto', 'welcome');\n");

    expect(array_column(findings('layout.head'), 'place'))->toContain('resources/views/welcome.blade.php');
});

it('finds a page whose template has no view any more', function () {
    checkedSite();
    view_file('resources/views/pages/home.blade.php', '<h1>{{ $page->title }}</h1>');
    View::addLocation(test()->projectFile('resources/views'));

    Page::create(['title' => ['it' => 'A', 'en' => 'A'], 'slug' => ['it' => 'a'], 'template' => 'home', 'published_at' => now()]);
    Page::create(['title' => ['it' => 'B', 'en' => 'B'], 'slug' => ['it' => 'b'], 'template' => 'landing']);

    $templates = findings('template.view');

    expect($templates)->toHaveCount(1)
        ->and($templates[0])->toMatchArray(['level' => 'error', 'place' => 'mela_pages#3'])
        ->and($templates[0]['message'])->toContain('landing', 'resources/views/pages/landing.blade.php');
});

it('finds a published page that a route of the site hides', function () {
    checkedSite();
    Route::get('/chi-siamo', fn () => 'ok');
    Route::get('/team', fn () => 'ok');

    Page::create(['title' => ['it' => 'Chi siamo', 'en' => 'About'], 'slug' => ['it' => 'chi-siamo', 'en' => 'about'], 'published_at' => now()]);
    Page::create(['title' => ['it' => 'Squadra', 'en' => 'Team'], 'slug' => ['it' => 'team'], 'published_at' => now()]);
    Page::create(['title' => ['it' => 'Bozza', 'en' => 'Draft'], 'slug' => ['it' => 'bozza', 'en' => 'chi-siamo']]);

    $hidden = findings('route.shadows-page');

    expect(array_column($hidden, 'place'))->toBe(['mela_pages#2', 'mela_pages#3'])
        ->and($hidden[0]['message'])->toContain('/chi-siamo')
        ->and($hidden[0]['message'])->not->toContain('/en/about')
        ->and($hidden[1]['message'])->toContain('/team', '/en/team');
});

it('finds a route of the site that hides the home page', function () {
    checkedSite();
    Route::get('/', fn () => 'ok');

    expect(findings('route.shadows-page'))->toHaveCount(1)
        // A home page is not needed when a route of the site serves the root.
        ->and(findings('content.home'))->toBe([]);
});

it('finds an edit page that would erase what its form does not show', function () {
    checkedSite();
    Filament::getPanel('admin')->resources([PlainPageResource::class]);

    $hidden = findings('entity.hidden-values');

    expect($hidden)->toHaveCount(1)
        ->and($hidden[0])->toMatchArray([
            'level' => 'error',
            'place' => 'vendor/melasistema/mela-cms/tests/Fixtures/EditPlainPage.php',
            'recipe' => 'vendor/melasistema/mela-cms/docs/entity.md#3-admin-screen',
        ])
        ->and($hidden[0]['message'])->toContain('seo', 'KeepsHiddenValues');
});

it('warns of a published text missing in a language of the site', function () {
    checkedSite();
    Page::create(['title' => ['it' => 'Servizi', 'en' => 'Services'], 'slug' => ['it' => 'servizi'], 'body' => ['it' => '<p>Testo</p>', 'en' => '<p></p>'], 'published_at' => now()]);
    Page::create(['title' => ['it' => 'Bozza'], 'slug' => ['it' => 'bozza']]);

    $missing = findings('content.translation');

    expect($missing)->toHaveCount(1)
        ->and($missing[0])->toMatchArray(['level' => 'warning', 'place' => 'mela_pages#2'])
        ->and($missing[0]['message'])->toContain('en', 'body')
        ->and($missing[0]['message'])->not->toContain('title');
});

it('warns of an image without a text for who cannot see it', function () {
    checkedSite();
    $photo = Media::fromFile(UploadedFile::fake()->image('team.jpg')->store('media', 'public'), 'team.jpg');
    $photo->update(['alt' => ['it' => 'La squadra']]);
    $described = Media::fromFile(UploadedFile::fake()->image('office.jpg')->store('media', 'public'));
    $described->update(['alt' => ['it' => 'Ufficio', 'en' => 'Office']]);
    Media::fromFile(UploadedFile::fake()->create('menu.pdf', 10, 'application/pdf')->store('media', 'public'));

    Page::create([
        'title' => ['it' => 'Squadra', 'en' => 'Team'],
        'slug' => ['it' => 'squadra'],
        'body' => ['it' => '<p><img data-id="x" alt="Noi"></p>', 'en' => '<p><img data-id="x" alt=""></p>'],
        'published_at' => now(),
    ]);

    $alt = findings('content.alt');

    expect(array_column($alt, 'place'))->toBe(['mela_media#1', 'mela_pages#2'])
        ->and($alt[0]['message'])->toContain('team', 'en')
        ->and($alt[1]['message'])->toContain('body.en');
});

it('warns of a link inside the content that no page or route answers', function () {
    checkedSite();
    Route::get('/contatti', fn () => 'ok');
    view_file('public/listino.pdf', 'pdf');

    Page::create([
        'title' => ['it' => 'Servizi', 'en' => 'Services'],
        'slug' => ['it' => 'servizi', 'en' => 'services'],
        'body' => [
            'it' => '<p><a href="/contatti">Scrivici</a> <a href="/">Casa</a> <a href="/en/services#top">EN</a> <a href="/listino.pdf">Listino</a> <a href="https://example.com/x">Fuori</a> <a href="mailto:a@b.it">Mail</a> <a href="/servizi-vecchi">Vecchi</a></p>',
            'en' => '<p><a href="http://localhost/en/services?x=1">Here</a> <a href="http://localhost/en/servizi">Italian slug</a> <a href="/en/gone">Gone</a></p>',
        ],
        'fields' => ['hero' => ['link' => '/nowhere', 'title' => 'Not / a link']],
        'published_at' => now(),
    ]);

    $dead = findings('content.dead-link');

    expect(array_column($dead, 'place'))->each->toBe('mela_pages#2')
        ->and($dead)->toHaveCount(4)
        ->and($dead[0]['message'])->toContain('/servizi-vecchi', 'body.it')
        // The English page has its own slug: the Italian one does not answer in English.
        ->and($dead[1]['message'])->toContain('http://localhost/en/servizi', 'body.en')
        ->and($dead[2]['message'])->toContain('/en/gone', 'body.en')
        ->and($dead[3]['message'])->toContain('/nowhere', 'fields.hero.link');
});

it('reports the texts of a record in the order of the site languages, on any database', function () {
    checkedSite();
    // MySQL gives back the keys of a JSON column sorted: en before it.
    Page::create(['title' => ['en' => 'Services', 'it' => 'Servizi'], 'slug' => ['en' => 'services', 'it' => 'servizi'], 'body' => ['en' => '<a href="/en/gone">x</a>', 'it' => '<a href="/via">x</a>'], 'published_at' => now()]);

    $dead = findings('content.dead-link');

    expect($dead)->toHaveCount(2)
        ->and($dead[0]['message'])->toContain('body.it')
        ->and($dead[1]['message'])->toContain('body.en');
});

it('warns of a file that is chosen but gone', function () {
    $home = checkedSite();
    $kept = Media::fromFile(UploadedFile::fake()->image('kept.jpg')->store('media', 'public'));
    $lost = Media::fromFile(UploadedFile::fake()->image('lost.jpg')->store('media', 'public'), 'lost.jpg');
    Storage::disk('public')->delete($lost->path);

    $home->update(['cover_id' => $kept->getKey(), 'seo' => ['image' => 999]]);
    app(Settings::class)->merge('site', ['share_image' => 998]);

    $media = findings('content.media');

    expect(array_column($media, 'place'))->toBe(['mela_media#2', 'mela_pages#1', 'settings site.share_image'])
        ->and($media[0]['message'])->toContain('lost')
        ->and($media[1]['message'])->toContain('seo.image', '999')
        ->and($media[2]['message'])->toContain('998');
});

it('warns when the root of the site has no published home page', function () {
    $home = checkedSite();

    expect(findings('content.home'))->toBe([]);

    $home->update(['published_at' => null]);

    expect(findings('content.home')[0])->toMatchArray(['level' => 'warning', 'place' => 'settings site.home_page'])
        ->and(findings('content.home')[0]['message'])->toContain('draft');

    app(Settings::class)->merge('site', ['home_page' => 99]);

    expect(findings('content.home')[0]['message'])->toContain('99');
});

it('answers before the migrations have run', function () {
    [$findings, $exitCode] = check();

    expect($exitCode)->toBe(0)
        ->and($findings)->toBe([]);
});

it('changes no file and no row', function () {
    $home = checkedSite();
    $home->update(['seo' => ['image' => 999], 'body' => ['it' => '<a href="/gone">x</a>']]);
    Page::create(['title' => ['it' => 'Vecchia'], 'slug' => ['it' => 'vecchia'], 'template' => 'gone', 'published_at' => now()]);

    $snapshot = function (): array {
        $files = collect((new Filesystem)->allFiles(test()->projectFile(''), true))
            ->mapWithKeys(fn (SplFileInfo $file) => [$file->getPathname() => md5_file($file->getPathname())])
            ->sortKeys()
            ->all();

        $rows = collect(Schema::getTableListing(schemaQualified: false))
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->get()->map(fn ($row) => (array) $row)->all()])
            ->sortKeys()
            ->all();

        return [$files, $rows, Storage::disk('public')->allFiles()];
    };

    $before = $snapshot();

    check();
    $this->artisan('mela:check')->assertFailed();

    expect($snapshot())->toBe($before);
});
