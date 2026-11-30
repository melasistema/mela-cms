<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Melasistema\MelaCms\Concerns\HasSeo;
use Melasistema\MelaCms\Enums\Role;
use Melasistema\MelaCms\Filament\Pages\ManageSettings;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\CreatePage;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Models\Media;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Seo;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\Tests\Fixtures\Post;
use Melasistema\MelaCms\Tests\Fixtures\User;

beforeEach(function () {
    Storage::fake('public');

    $this->install(['--locales' => 'en,it']);

    app(Settings::class)->merge('site', [
        'name' => ['en' => 'Studio Mela', 'it' => 'Studio Mela IT'],
        'description' => ['en' => 'We build websites.'],
    ]);
});

function seoUser(Role $role): User
{
    $user = User::create(['name' => 'Test', 'email' => uniqid().'@example.com', 'password' => bcrypt('password')]);
    $user->assignRole($role->value);

    return $user;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function seoPage(array $attributes = []): Page
{
    return Page::create([
        'title' => ['en' => 'About us', 'it' => 'Chi siamo'],
        'slug' => ['en' => 'about', 'it' => 'chi-siamo'],
        'published_at' => now()->subDay(),
        ...$attributes,
    ]);
}

function seoImage(string $name = 'photo.jpg'): Media
{
    return Media::fromFile(UploadedFile::fake()->image($name, 1200, 630)->store('media', 'public'), $name);
}

it('prints the title and the address of a page, with the site as fallback', function () {
    seoPage();

    $this->get('/about?utm_source=x')
        ->assertOk()
        ->assertSee('<title>About us | Studio Mela</title>', false)
        ->assertSee('<meta name="description" content="We build websites.">', false)
        ->assertSee('<link rel="canonical" href="http://localhost/about">', false)
        ->assertSee('<meta property="og:title" content="About us">', false)
        ->assertSee('<meta property="og:site_name" content="Studio Mela">', false)
        ->assertSee('<meta property="og:url" content="http://localhost/about">', false)
        ->assertSee('<meta name="twitter:card" content="summary">', false)
        ->assertDontSee('robots', false)
        ->assertDontSee('og:image', false);
});

it('prints what an editor wrote for search engines, in the language of the request', function () {
    $cover = seoImage('cover.jpg');
    $share = seoImage('share.jpg');
    $share->update(['alt' => ['en' => 'Our team']]);

    seoPage(['cover_id' => $cover->id, 'seo' => [
        'title' => ['en' => 'The studio', 'it' => 'Lo studio'],
        'description' => ['en' => "Who we are &\n what we do."],
        'image' => $share->id,
    ]]);

    $this->get('/about')
        ->assertSee('<title>The studio | Studio Mela</title>', false)
        ->assertSee('<meta name="description" content="Who we are &amp; what we do.">', false)
        ->assertSee('<meta property="og:image" content="'.$share->url().'">', false)
        ->assertSee('<meta property="og:image:width" content="1200">', false)
        ->assertSee('<meta property="og:image:alt" content="Our team">', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);

    $this->get('/it/chi-siamo')
        ->assertSee('<title>Lo studio | Studio Mela IT</title>', false)
        ->assertSee('<meta name="description" content="Who we are &amp; what we do.">', false)
        ->assertSee('<meta property="og:locale" content="it_IT">', false);
});

it('does not put the search engine text of another language before the title of the page', function () {
    seoPage(['seo' => ['title' => ['en' => 'The studio']]]);
    seoPage([
        'title' => ['en' => 'Contact'],
        'slug' => ['en' => 'contact', 'it' => 'contatti'],
        'seo' => ['title' => ['en' => 'Write to us']],
    ]);

    $this->get('/it/chi-siamo')->assertSee('<title>Chi siamo | Studio Mela IT</title>', false);
    // Nothing in Italian: both fall back together.
    $this->get('/it/contatti')->assertSee('<title>Write to us | Studio Mela IT</title>', false);
});

it('takes title and description for search engines in the order of the site languages', function () {
    app(Languages::class)->update(['en', 'it', 'de', 'fr'], 'en', 'en');
    app(Languages::class)->use('fr');

    $post = new class extends Post
    {
        use HasSeo;

        public array $translatable = ['title', 'excerpt'];
    };
    $post->forceFill([
        'title' => ['it' => 'Titolo'],
        'excerpt' => ['it' => 'Riassunto'],
        'seo' => ['title' => ['de' => 'Titel'], 'description' => ['de' => 'Beschreibung']],
    ]);

    expect($post->seoTitle())->toBe('Titolo')
        ->and($post->seoDescription())->toBe('Riassunto');

    app(Languages::class)->use('de');

    expect($post->seoTitle())->toBe('Titel')
        ->and($post->seoDescription())->toBe('Beschreibung');

    // A model in one language has no text of its own in another.
    $plain = new class extends Model
    {
        use HasSeo;
    };
    $plain->forceFill(['name' => 'Plain', 'seo' => ['title' => ['it' => 'Per i motori']]]);

    expect($plain->seoTitle())->toBe('Per i motori')
        ->and($plain->seoDescription())->toBeNull()
        ->and($plain->forceFill(['seo' => null])->seoTitle())->toBe('Plain');
});

it('shares the cover of a page, then the share image of the site', function () {
    $cover = seoImage('cover.jpg');
    $site = seoImage('site.jpg');

    seoPage(['cover_id' => $cover->id]);
    seoPage(['slug' => ['en' => 'contact']]);

    app(Settings::class)->merge('site', ['share_image' => $site->id]);

    $this->get('/about')->assertSee('og:image" content="'.$cover->url().'"', false);
    $this->get('/contact')->assertSee('og:image" content="'.$site->url().'"', false);
});

it('loads the cover once for the view and the tags', function () {
    $cover = seoImage('cover.jpg');

    seoPage(['cover_id' => $cover->id]);

    DB::enableQueryLog();

    // The default view shows the cover; @seo shares it.
    $this->get('/about')->assertSee('og:image" content="'.$cover->url().'"', false);

    $queries = array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], 'mela_media'));

    expect($queries)->toHaveCount(1);
});

it('writes the language of the page with its region for Open Graph', function (string $locale, string $expected) {
    app(Languages::class)->use($locale);

    expect((string) app(Seo::class)->render())->toContain('<meta property="og:locale" content="'.$expected.'">');
})->with([
    ['it', 'it_IT'],
    ['en', 'en_US'],
    ['pt_BR', 'pt_BR'],
    ['sr_Latn', 'sr_RS'],
]);

it('calls the home page like the site', function () {
    $home = seoPage(['title' => ['en' => 'Home'], 'slug' => ['en' => 'home']]);

    app(Settings::class)->merge('site', ['home_page' => $home->id]);

    $this->get('/')
        ->assertSee('<title>Studio Mela</title>', false)
        ->assertSee('<link rel="canonical" href="http://localhost">', false);

    $home->update(['seo' => ['title' => ['en' => 'Websites that work']]]);

    $this->get('/')->assertSee('<title>Websites that work | Studio Mela</title>', false);
});

it('writes titles in the format of the settings page', function () {
    seoPage();

    $this->actingAs(seoUser(Role::Admin));

    Livewire::test(ManageSettings::class)
        ->fillForm(['seo.title_format' => ':site · :title'])
        ->call('save')
        ->assertHasNoFormErrors();

    auth()->logout();

    $this->get('/about')->assertSee('<title>Studio Mela · About us</title>', false);
});

it('keeps a page, a draft or the whole site out of search engines', function () {
    seoPage();
    seoPage(['slug' => ['en' => 'hidden'], 'seo' => ['noindex' => true]]);
    seoPage(['slug' => ['en' => 'draft'], 'published_at' => null]);

    $robots = '<meta name="robots" content="noindex, nofollow">';

    $this->get('/about')->assertDontSee($robots, false);
    $this->get('/hidden')->assertSee($robots, false);
    $this->actingAs(seoUser(Role::Editor))->get('/draft')->assertOk()->assertSee($robots, false);

    app(Settings::class)->merge('site', ['seo' => ['noindex' => true]]);

    $this->get('/about')->assertSee($robots, false);
    $this->get('/sitemap.xml')->assertNotFound();
});

it('saves the search engine fields of a page', function () {
    $this->actingAs(seoUser(Role::Editor));

    $image = seoImage();

    Livewire::test(CreatePage::class)
        ->fillForm([
            'title.en' => 'About us',
            'seo.title.it' => 'Lo studio',
            'seo.description.en' => 'Who we are.',
            'seo.image' => $image->id,
            'seo.noindex' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $page = Page::sole();

    expect($page->seo['title'])->toMatchArray(['it' => 'Lo studio'])
        ->and($page->seoTitle())->toBe('About us')
        ->and($page->seoDescription())->toBe('Who we are.')
        ->and((int) $page->seoImageId())->toBe($image->id)
        ->and($page->seoNoindex())->toBeTrue();
});

it('lets a route of the site set its own tags', function () {
    Route::middleware('web')->get('/blog', function () {
        app(Seo::class)->title('Blog')->description('<p>Everything we wrote.</p>')->type('article');

        return Blade::render('@seo');
    });
    Route::middleware('web')->get('/plain', fn () => Blade::render('@seo'));

    $this->get('/it/blog')
        ->assertSee('<title>Blog | Studio Mela IT</title>', false)
        ->assertSee('<meta name="description" content="Everything we wrote.">', false)
        ->assertSee('<meta property="og:type" content="article">', false)
        ->assertSee('<link rel="canonical" href="http://localhost/it/blog">', false);

    // A new request starts without the tags of the one before.
    app()->forgetScopedInstances();

    $this->get('/plain')->assertSee('<title>Studio Mela</title>', false);
});

it('reads the tags of a site entity from its title', function () {
    Schema::create('posts', function (Blueprint $table) {
        $table->id();
        $table->json('title');
        $table->json('slug');
        $table->timestamp('published_at')->nullable();
        $table->timestamps();
    });

    $post = Post::create(['title' => ['en' => 'News'], 'slug' => ['en' => 'news']]);

    $seo = app(Seo::class)->for($post);

    expect($seo->getTitle())->toBe('News | Studio Mela')
        ->and($seo->isIndexable())->toBeFalse();
});

it('lists the published pages in the sitemap, in every language', function () {
    $home = seoPage(['title' => ['en' => 'Home', 'it' => 'Home'], 'slug' => ['en' => 'home']]);
    seoPage();
    seoPage(['slug' => ['en' => 'hidden'], 'seo' => ['noindex' => true]]);
    seoPage(['slug' => ['en' => 'draft'], 'published_at' => null]);

    app(Settings::class)->merge('site', ['home_page' => $home->id]);

    config(['mela-cms.sitemap' => [Page::class, 'blog']]);

    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

    $xml = simplexml_load_string($response->getContent());
    $locations = array_map(strval(...), $xml->xpath('//*[local-name()="loc"]'));

    expect($locations)->toBe([
        'http://localhost',
        'http://localhost/it',
        'http://localhost/about',
        'http://localhost/it/chi-siamo',
        'http://localhost/blog',
        'http://localhost/it/blog',
    ]);

    $response
        ->assertSee('<xhtml:link rel="alternate" hreflang="it" href="http://localhost/it/chi-siamo"/>', false)
        ->assertSee('<lastmod>', false);
});

it('leaves the alternates out of the sitemap of a site in one language', function () {
    app(Languages::class)->update(['en'], 'en', 'en');

    seoPage();

    $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>http://localhost/about</loc>', false)->assertDontSee('xhtml:link', false);
});

it('removes the sitemap when the site lists nothing', function () {
    config(['mela-cms.sitemap' => []]);

    $this->get('/sitemap.xml')->assertNotFound();
});

/** @return list<string> */
function hreflangs(string $html): array
{
    preg_match_all('/<link rel="alternate" hreflang="([^"]+)" href="([^"]+)"/', $html, $matches);

    return array_map(fn (string $locale, string $url) => "{$locale} {$url}", $matches[1], $matches[2]);
}

it('announces a page only in the languages it is written in', function () {
    app(Languages::class)->update(['en', 'it', 'de'], 'en', 'en');

    seoPage();

    $expected = ['en http://localhost/about', 'it http://localhost/it/chi-siamo', 'x-default http://localhost/about'];

    expect(hreflangs($this->get('/it/chi-siamo')->getContent()))->toBe($expected);

    // German answers with the English text: English is the address to keep.
    $html = $this->get('/de/about')->assertOk()
        ->assertSee('<link rel="canonical" href="http://localhost/about">', false)
        ->assertSee('<meta property="og:url" content="http://localhost/about">', false)
        ->assertSee('<meta property="og:locale" content="en_US">', false)
        ->getContent();

    expect(hreflangs($html))->toBe($expected)
        // A visitor can still switch to every language.
        ->and(array_keys(app(Languages::class)->alternates()))->toBe(['en', 'it', 'de']);

    $sitemap = $this->get('/sitemap.xml')->getContent();

    expect($sitemap)->toContain('<loc>http://localhost/it/chi-siamo</loc>')->not->toContain('/de/');
});

it('follows the order of the fallbacks for a page not written in the default language', function () {
    app(Languages::class)->update(['en', 'it', 'de'], 'en', 'en');

    seoPage(['title' => ['de' => 'Über uns', 'it' => 'Chi siamo'], 'slug' => ['de' => 'ueber-uns', 'it' => 'chi-siamo']]);

    $html = $this->get('/chi-siamo')->assertOk()
        ->assertSee('<link rel="canonical" href="http://localhost/it/chi-siamo">', false)
        ->getContent();

    expect(hreflangs($html))->toBe([
        'it http://localhost/it/chi-siamo',
        'de http://localhost/de/ueber-uns',
        'x-default http://localhost/it/chi-siamo',
    ]);
});

it('prints no hreflang for a page in one language', function (array $attributes) {
    seoPage(['title' => ['en' => 'About us'], ...$attributes]);

    $html = $this->get('/it/'.($attributes['slug']['it'] ?? 'chi-siamo'))->assertOk()
        ->assertSee('<link rel="canonical" href="http://localhost/about">', false)
        ->getContent();

    expect(hreflangs($html))->toBe([])
        ->and($this->get('/sitemap.xml')->getContent())->not->toContain('/it')->not->toContain('xhtml:link');
})->with([
    'only an address' => [[]],
    // What an empty rich text field of the panel saves.
    'an empty rich text' => [['body' => ['en' => '<p>Hello</p>', 'it' => '<p></p>']]],
    'spaces only' => [['body' => ['en' => '<p>Hello</p>', 'it' => '<p>&nbsp; </p><p><br></p>']]],
    'a switch that is off' => [['fields' => ['hero' => ['en' => true, 'it' => false]]]],
    'a removed language' => [['title' => ['en' => 'About us', 'fr' => 'À propos']]],
    'an empty field' => [['fields' => ['note' => ['en' => 'Hi', 'it' => null]]]],
]);

it('gives every page of a list its own address', function () {
    Route::middleware('web')->get('/blog', fn () => Blade::render("@seo\n@hreflang"));

    $html = $this->get('/it/blog?utm_source=x&page=2&sort=title')
        ->assertSee('<link rel="canonical" href="http://localhost/it/blog?page=2">', false)
        ->assertSee('<meta property="og:url" content="http://localhost/it/blog?page=2">', false)
        ->getContent();

    // An address that is not its own canonical may not be announced.
    expect(hreflangs($html))->toBe([
        'en http://localhost/blog?page=2',
        'it http://localhost/it/blog?page=2',
        'x-default http://localhost/blog?page=2',
    ])
        // A visitor who changes language starts from the first page.
        ->and(app(Languages::class)->alternates()['en'])->toBe('http://localhost/blog');
});

it('keeps the page of a list in the language of the text it shows', function () {
    seoPage(['title' => ['en' => 'News'], 'slug' => ['en' => 'news']]);

    $this->get('/it/news?page=3')->assertOk()
        ->assertSee('<link rel="canonical" href="http://localhost/news?page=3">', false);
});

it('reads the page of the address as the paginator does', function () {
    Route::middleware('web')->get('/blog', fn () => Blade::render('@seo'));

    $canonical = fn (string $query) => Str::betweenFirst($this->get('/blog?'.$query)->assertOk()->getContent(), 'canonical" href="http://localhost/blog', '">');

    expect($canonical('page=2'))->toBe('?page=2')
        ->and($canonical('page=%2B2'))->toBe('?page=2');

    foreach (['page=1', 'page=0', 'page=-2', 'page=', 'page=2abc', 'page=2.5', 'page[]=2', 'page=%22%3E%3Cb%3E'] as $query) {
        expect($canonical($query))->toBe('', $query);
    }
});

it('keeps the root as the address of a home page in one language', function () {
    $home = seoPage(['title' => ['en' => 'Home']]);
    app(Settings::class)->merge('site', ['home_page' => $home->id]);

    $html = $this->get('/it')->assertOk()->assertSee('<link rel="canonical" href="http://localhost">', false)->getContent();

    expect(hreflangs($html))->toBe([])
        ->and($this->get('/sitemap.xml')->getContent())->not->toContain('/it');
});

it('counts every text of a page', function (array $attributes) {
    app(Languages::class)->update(['en', 'it', 'de'], 'en', 'en');

    seoPage(['title' => ['en' => 'About us'], ...$attributes]);

    $this->get('/it/chi-siamo')->assertOk()
        ->assertSee('<link rel="canonical" href="http://localhost/it/chi-siamo">', false)
        ->assertSee('hreflang="it" href="http://localhost/it/chi-siamo"', false);

    expect($this->get('/sitemap.xml')->getContent())
        ->toContain('<loc>http://localhost/it/chi-siamo</loc>')
        ->not->toContain('/de/');
})->with([
    'body' => [['body' => ['it' => '<p>Ciao</p>']]],
    'an image in the body' => [['body' => ['it' => '<p><img src="a.jpg"></p>']]],
    'a field of the site' => [['fields' => ['hero' => ['title' => ['en' => 'Hi', 'it' => 'Ciao']]]]],
    'a custom block in the body' => [['body' => ['it' => '<div data-type="customBlock" data-id="map"></div>']]],
    'a file in a field' => [['fields' => ['download' => ['it' => 1]]]],
    'a list in a field' => [['fields' => ['points' => ['it' => [['text' => 'Uno']]]]]],
    'the search engine title' => [['seo' => ['title' => ['it' => 'Chi siamo']]]],
]);

it('announces every language of a page without a text in any of them', function () {
    $page = seoPage(['title' => ['fr' => 'À propos']]);

    expect(app(Languages::class)->of($page))->toBe(['en', 'it']);

    $this->get('/it/chi-siamo')->assertOk()
        ->assertSee('<link rel="canonical" href="http://localhost/it/chi-siamo">', false)
        ->assertSee('hreflang="en" href="http://localhost/about"', false);
});

it('lets a model and a route say the languages themselves', function () {
    Schema::create('posts', function (Blueprint $table) {
        $table->id();
        $table->json('title');
        $table->json('slug');
        $table->timestamp('published_at')->nullable();
        $table->timestamps();
    });

    $post = new class extends Post
    {
        protected $table = 'posts';

        public function translatedLanguages(): array
        {
            return ['it', 'fr'];
        }
    };
    $post->fill(['title' => ['en' => 'News'], 'slug' => ['en' => 'news']])->save();

    expect(app(Languages::class)->of($post))->toBe(['it']);

    Route::middleware('web')->get('/own', function (Seo $seo, Languages $languages) {
        $seo->for(new Page(['title' => ['en' => 'Own']]));
        $languages->localize(['en' => 'other', 'it' => 'altro']);
        $languages->translatedIn(['en', 'it']);

        return Blade::render("@seo\n@hreflang");
    });
    Route::middleware('web')->get('/plain', fn () => Blade::render("@seo\n@hreflang"));

    $this->get('/it/own')->assertSee('<link rel="canonical" href="http://localhost/it/own">', false);

    // What one request said does not reach the next.
    app(Languages::class)->localize([]);
    app(Languages::class)->translatedIn(['en']);

    expect(hreflangs($this->get('/it/plain')->getContent()))->toHaveCount(3);
});

it('ignores a removed language a route names', function () {
    app(Languages::class)->translatedIn(['fr']);

    expect(app(Languages::class)->written())->toBe(['en', 'it']);
});

it('does not take an empty rich text saved in the panel for a translation', function () {
    $this->actingAs(seoUser(Role::Editor));

    Livewire::test(CreatePage::class)
        ->fillForm(['title.en' => 'About us', 'slug.en' => 'about', 'body.en' => '<p>Hello</p>'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(app(Languages::class)->of(Page::query()->sole()))->toBe(['en']);
});

it('announces every language of a model without translations', function () {
    $user = seoUser(Role::Admin);

    expect(app(Languages::class)->of($user))->toBe(['en', 'it']);
});
