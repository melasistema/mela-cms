<?php

use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Filament\Panel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;
use Melasistema\MelaCms\Enums\PublicationStatus;
use Melasistema\MelaCms\Enums\Role;
use Melasistema\MelaCms\Filament\AdminPanelProvider;
use Melasistema\MelaCms\Filament\Forms\RichText;
use Melasistema\MelaCms\Filament\Pages\ManageSettings;
use Melasistema\MelaCms\Filament\Resources\Pages\PageResource;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\CreatePage;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\EditPage;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\ListPages;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Models\Media;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\RichContent;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\Tests\Fixtures\Post;
use Melasistema\MelaCms\Tests\Fixtures\SitePageResource;
use Melasistema\MelaCms\Tests\Fixtures\User;

beforeEach(function () {
    Storage::fake('public');

    $this->install(['--locales' => 'en,it']);
});

function pageUser(?Role $role): User
{
    $user = User::create([
        'name' => 'Test',
        'email' => uniqid().'@example.com',
        'password' => bcrypt('password'),
    ]);

    if ($role) {
        $user->assignRole($role->value);
    }

    return $user;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function page(array $attributes = []): Page
{
    return Page::create([
        'title' => ['en' => 'About us', 'it' => 'Chi siamo'],
        'slug' => ['en' => 'about', 'it' => 'chi-siamo'],
        'body' => ['en' => '<p>Our story</p>', 'it' => '<p>La nostra storia</p>'],
        'published_at' => now()->subDay(),
        ...$attributes,
    ]);
}

/**
 * What the pages screen answers when the home page was not deleted.
 */
function keptHomePage(string $title, string $status): Notification
{
    return Notification::make()
        ->status($status)
        ->title($title)
        ->body('<p>The home page cannot be deleted. Choose another one on the Settings page first.</p>')
        ->persistent();
}

/**
 * A view of the site in resources/views/pages.
 */
function siteView(string $name, string $content): void
{
    $path = test()->projectFile('resources/views');

    @mkdir($path.'/pages', recursive: true);
    file_put_contents("{$path}/pages/{$name}.blade.php", $content);

    View::addLocation($path);
}

it('shows a published page at its address', function () {
    page();

    $this->get('/about')
        ->assertOk()
        ->assertSee('<h1>About us</h1>', false)
        ->assertSee('<p>Our story</p>', false);
});

it('gives each language its own address', function () {
    page();

    $this->get('/it/chi-siamo')->assertOk()->assertSee('Chi siamo')->assertSee('La nostra storia');
    $this->get('/it/about')->assertNotFound();
    $this->get('/chi-siamo')->assertNotFound();
});

it('uses the address of the default language where a language has none', function () {
    page(['title' => ['en' => 'Contact'], 'slug' => ['en' => 'contact'], 'body' => null]);

    $this->get('/it/contact')->assertOk()->assertSee('Contact');
});

it('keeps the address of a page when the default language changes', function () {
    page();
    $page = page([
        'title' => ['en' => 'Contact'],
        'slug' => ['en' => 'contact'],
        'body' => ['en' => '<p>Write to us</p>'],
    ]);

    app(Languages::class)->update(['en', 'it'], 'it', 'en');

    $this->get('/contact')->assertOk();
    $this->get('/en/contact')->assertOk()->assertSee('Contact')->assertSee('Write to us');
    $this->get('/chi-siamo')->assertOk();
    $this->get('/about')->assertNotFound();

    expect($page->fresh()->paths())->toBe(['it' => 'contact', 'en' => 'contact'])
        ->and($page->fresh()->url('it'))->toBe('http://localhost/contact');
});

it('looks for an address in the site languages in their order', function () {
    app(Languages::class)->update(['en', 'it', 'de'], 'en', 'en');

    $german = page(['title' => ['de' => 'Kontakt'], 'slug' => ['de' => 'kontakt']]);
    $italian = page(['title' => ['it' => 'Storia', 'de' => 'Geschichte'], 'slug' => ['it' => 'storia', 'de' => 'geschichte']]);

    expect(Page::whereSlug('kontakt', 'en')->exists())->toBeTrue()
        ->and(Page::whereSlug('kontakt', 'it')->exists())->toBeTrue()
        ->and(Page::whereSlug('storia', 'en')->exists())->toBeTrue()
        ->and(Page::whereSlug('geschichte', 'en')->exists())->toBeFalse()
        ->and($german->slugs())->toBe(['en' => 'kontakt', 'it' => 'kontakt', 'de' => 'kontakt'])
        ->and($italian->slugs())->toBe(['en' => 'storia', 'it' => 'storia', 'de' => 'geschichte']);
});

it('prefers the page that has the address in the language asked', function () {
    // Without an Italian address it would answer /it/team too, and it is older.
    page(['title' => ['en' => 'Our team'], 'slug' => ['en' => 'team']]);
    page(['title' => ['en' => 'Crew', 'it' => 'Squadra'], 'slug' => ['en' => 'crew', 'it' => 'team']]);

    $this->get('/it/team')->assertOk()->assertSee('Squadra');
    $this->get('/team')->assertOk()->assertSee('Our team');
});

it('prefers the language that comes first among the fallbacks', function () {
    app(Languages::class)->update(['en', 'it', 'de'], 'en', 'en');

    page(['title' => ['it' => 'Italian'], 'slug' => ['it' => 'kontakt']]);
    page(['title' => ['en' => 'English'], 'slug' => ['en' => 'kontakt']]);

    expect(Page::whereSlug('kontakt', 'de')->first()->getTranslation('title', 'en', false))->toBe('English');
});

it('serves an address with more than one level', function () {
    page(['slug' => ['en' => 'services/web-design']]);

    $this->get('/services/web-design')->assertOk();
    $this->get('/services')->assertNotFound();
});

it('hides a draft and a scheduled page from visitors', function () {
    $draft = page(['slug' => ['en' => 'draft'], 'published_at' => null]);
    $scheduled = page(['slug' => ['en' => 'soon'], 'published_at' => now()->addDay()]);

    expect($draft->status())->toBe(PublicationStatus::Draft)
        ->and($scheduled->status())->toBe(PublicationStatus::Scheduled)
        ->and(page()->status())->toBe(PublicationStatus::Published)
        ->and(Page::published()->count())->toBe(1);

    $this->get('/draft')->assertNotFound();
    $this->get('/soon')->assertNotFound();
});

it('shows a draft to someone who may edit it', function () {
    page(['published_at' => null]);

    $this->actingAs(pageUser(null))->get('/about')->assertNotFound();
    $this->actingAs(pageUser(Role::Editor))->get('/about')->assertOk();
});

it('serves the home page at the root of each language', function () {
    $home = page(['title' => ['en' => 'Welcome', 'it' => 'Benvenuti'], 'slug' => ['en' => 'home']]);

    $this->get('/')->assertOk()->assertSee('This site has no home page yet.');

    app(Settings::class)->merge('site', ['home_page' => (string) $home->id]);

    $this->get('/')->assertOk()->assertSee('Welcome');
    $this->get('/it')->assertOk()->assertSee('Benvenuti');
    $this->get('/home')->assertRedirect('http://localhost')->assertStatus(301);
    $this->get('/it/home')->assertRedirect('http://localhost/it');

    expect($home->url('en'))->toBe('http://localhost')
        ->and($home->url('it'))->toBe('http://localhost/it');
});

it('shows a placeholder at the root until there is a home page to show', function () {
    app(Settings::class)->merge('site', ['name' => ['en' => 'Studio Mela']]);

    $this->get('/')->assertOk()
        ->assertSee('Studio Mela')
        ->assertSee('This site has no home page yet.')
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('Settings page');
    $this->get('/it')->assertOk()->assertSee('Questo sito non ha ancora una pagina iniziale.');

    $draft = page(['published_at' => null]);
    app(Settings::class)->merge('site', ['home_page' => (string) $draft->id]);

    $this->get('/')->assertOk()->assertSee('This site has no home page yet.');

    // Someone who may edit the draft sees it, to check it before publishing.
    $this->actingAs(pageUser(Role::Editor))->get('/')->assertOk()->assertSee('About us');
});

it('shows the placeholder before the migrations have run', function () {
    // What Laravel's stock ExampleTest meets: `/` asked for a 200 on an empty database.
    Schema::drop('mela_settings');
    Schema::drop('mela_pages');
    app()->forgetScopedInstances();

    $this->get('/')->assertOk()->assertSee('This site has no home page yet.');
});

it('links the admin from the placeholder for those who can open it', function () {
    $this->actingAs(pageUser(null))->get('/')->assertDontSee('Settings page');

    $this->actingAs(pageUser(Role::Editor))->get('/')
        ->assertSee('Settings page')
        ->assertSee('href="http://localhost/admin"', false);
});

it('answers the root with a plain 404 when pages are switched off', function () {
    config(['mela-cms.resources.pages' => null]);

    $this->get('/')->assertNotFound()->assertDontSee('This site has no home page yet.');
});

it('lets a route of the site win over a page', function () {
    page();

    Route::middleware('web')->get('/about', fn () => 'the route of the site');

    $this->get('/about')->assertSee('the route of the site');
});

it('leaves the addresses alone when the site serves its pages itself', function () {
    page();

    config(['mela-cms.public_pages' => false]);

    $this->get('/about')->assertNotFound();
});

it('points the language switcher at the address of each language', function () {
    $page = page();

    siteView('default', '@hreflang|{!! json_encode(app(\Melasistema\MelaCms\Languages::class)->alternates()) !!}');

    $this->get('/it/chi-siamo')
        ->assertSee('hreflang="en" href="http://localhost/about"', false)
        ->assertSee('hreflang="it" href="http://localhost/it/chi-siamo"', false)
        ->assertSee('hreflang="x-default" href="http://localhost/about"', false)
        ->assertSee('"it":"http:\/\/localhost\/it\/chi-siamo"', false);

    expect($page->paths())->toBe(['en' => 'about', 'it' => 'chi-siamo'])
        ->and($page->url('it'))->toBe('http://localhost/it/chi-siamo');
});

it('shows a page with the view of its template', function () {
    siteView('default', 'site default: {{ $page->title }}');
    siteView('landing-page', 'landing: {{ $page->title }}');

    page();
    page(['slug' => ['en' => 'offer'], 'template' => 'landing-page']);
    page(['slug' => ['en' => 'old'], 'template' => 'removed']);

    expect(Page::templates())->toBe(['default' => 'Default', 'landing-page' => 'Landing Page']);

    $this->get('/about')->assertSee('site default: About us');
    $this->get('/offer')->assertSee('landing: About us');
    $this->get('/old')->assertSee('site default: About us');
});

it('prints rich text without what could run in the browser', function () {
    $media = Media::fromFile(UploadedFile::fake()->image('photo.jpg', 100, 100)->store('media', 'public'));

    $html = (string) RichContent::html('<p onclick="x()">Hello</p><script>alert(1)</script><img data-id="'.$media->path.'" src="http://old.test/gone.jpg">');

    expect($html)->toContain('<p>Hello</p>')
        ->not->toContain('script')
        ->not->toContain('onclick')
        ->toContain(Storage::disk('public')->url($media->path))
        ->not->toContain('old.test')
        ->and((string) RichContent::html(null))->toBe('')
        ->and(Blade::render('@richtext($body)', ['body' => '<p>Hi</p>']))->toBe('<p>Hi</p>');
});

function textImage(int $width = 2000, int $height = 1000, string $name = 'photo.jpg'): Media
{
    return Media::fromFile(UploadedFile::fake()->image($name, $width, $height)->store('media', 'public'));
}

/**
 * The attributes of the images of a printed text.
 *
 * @return list<array<string, string>>
 */
function printedImages(string $body, mixed ...$options): array
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="utf-8"?>'.RichContent::html($body, ...$options), LIBXML_NOERROR);

    return array_map(
        fn (DOMElement $image): array => array_map(fn (DOMAttr $attribute) => $attribute->value, iterator_to_array($image->attributes)),
        iterator_to_array($document->getElementsByTagName('img'), false),
    );
}

it('prints an image of a text in its sizes, loaded when it comes near', function () {
    $media = textImage();

    expect(printedImages('<p>Hi</p><img data-id="'.$media->path.'" src="/old.jpg" alt="The team">'))->toEqual([[
        'src' => $media->url(),
        'alt' => 'The team',
        'data-id' => $media->path,
        'loading' => 'lazy',
        'srcset' => $media->srcset(),
        'sizes' => '(min-width: 2000px) 2000px, 100vw',
        'width' => '2000',
        'height' => '1000',
    ]]);
});

it('takes the width of the images from the view', function () {
    $media = textImage();
    $body = '<img data-id="'.$media->path.'">';

    expect(printedImages($body, sizes: '(min-width: 1024px) 720px, 100vw')[0]['sizes'])->toBe('(min-width: 1024px) 720px, 100vw')
        ->and(Blade::render("@richtext(\$body, sizes: '50vw')", ['body' => $body]))->toContain('sizes="50vw"');
});

it('keeps the size an editor gave to an image', function (string $attributes, array $printed) {
    $image = printedImages('<img data-id="'.textImage()->path.'" '.$attributes.'>', sizes: '50vw')[0];

    // Older versions of tiptap-php end it with an empty declaration.
    $image['style'] = rtrim($image['style'], '; ');

    expect(Arr::only($image, ['width', 'height', 'style', 'sizes']))->toEqual($printed)
        ->and($image)->toHaveKeys(['srcset', 'loading']);
})->with([
    'in pixels' => ['width="300" height="150"', ['width' => '300', 'height' => '150', 'style' => 'width: 300px; height: 150px', 'sizes' => '(min-width: 300px) 300px, 100vw']],
    'with a unit' => ['width="300px"', ['width' => '300px', 'style' => 'width: 300px', 'sizes' => '(min-width: 300px) 300px, 100vw']],
    'in percent' => ['width="50%"', ['width' => '50%', 'style' => 'width: 50%', 'sizes' => '50vw']],
    'only the height' => ['height="150"', ['height' => '150', 'style' => 'height: 150px', 'sizes' => '50vw']],
]);

it('gives no sizes to an image that has none', function () {
    $svg = Media::create(['disk' => 'public', 'path' => 'media/logo.svg', 'name' => 'Logo', 'mime_type' => 'image/svg+xml', 'width' => 0, 'height' => 0]);
    Storage::disk('public')->put($svg->path, '<svg xmlns="http://www.w3.org/2000/svg"/>');

    $gone = textImage();
    Storage::disk('public')->delete($gone->path);

    $elsewhere = textImage();
    $elsewhere->update(['disk' => 'other']);

    $unknown = UploadedFile::fake()->image('unknown.jpg')->store('media', 'public');

    foreach ([$svg->path, $gone->path, $elsewhere->path, $unknown] as $path) {
        $image = printedImages('<img data-id="'.$path.'">')[0];

        expect($image['loading'])->toBe('lazy')->and($image)->not->toHaveKeys(['srcset'])
            ->and(array_diff(['sizes', 'width', 'height'], array_keys($image)))->toHaveCount(3);
    }
});

it('trusts nothing of the sizes written in the text', function () {
    $forged = 'srcset="https://evil.test/a.jpg 1w" sizes="1px" proportions="9"';

    expect(printedImages('<img src="https://example.com/a.jpg" '.$forged.'>'))
        ->toEqual([['src' => 'https://example.com/a.jpg', 'loading' => 'lazy']])
        ->and(printedImages('<img data-id="'.textImage()->path.'" loading="eager" '.$forged.'>')[0])
        ->toMatchArray(['loading' => 'eager', 'sizes' => '(min-width: 2000px) 2000px, 100vw', 'width' => '2000']);

    // A text in the editor's own format may carry them too.
    $json = json_encode(['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => [
        'src' => 'https://example.com/a.jpg', 'srcset' => 'https://evil.test/a.jpg 1w', 'sizes' => '1px', 'proportions' => ['width' => 9, 'height' => 9],
    ]]]]);

    expect(printedImages($json))->toEqual([['src' => 'https://example.com/a.jpg', 'loading' => 'lazy']]);
});

it('reads the images of a text with one query', function () {
    $first = textImage();
    $second = textImage(600, 400);

    DB::enableQueryLog();

    $images = printedImages("<img data-id=\"{$first->path}\"><p>And</p><img data-id=\"{$second->path}\"><img data-id=\"{$first->path}\">");

    expect(DB::getQueryLog())->toHaveCount(1)
        ->and(array_column($images, 'width'))->toBe(['2000', '600', '2000']);

    DB::flushQueryLog();
    printedImages('<p>No images</p><img src="https://example.com/a.jpg">');

    expect(DB::getQueryLog())->toBe([]);
});

it('reads the fields a site adds to a page', function () {
    $page = page(['fields' => ['hero' => ['link' => '/book', 'button' => ['en' => 'Book now', 'it' => 'Prenota']]]]);

    expect($page->field('hero.link'))->toBe('/book')
        ->and($page->field('hero.missing', 'none'))->toBe('none')
        ->and($page->translated('hero.button'))->toBe('Book now');

    app()->setLocale('it');

    expect($page->translated('hero.button'))->toBe('Prenota');
});

it('shows the pages screen to every role', function (?Role $role, int $status) {
    $this->actingAs(pageUser($role))->get('/admin/pages')->assertStatus($status);
})->with([
    [Role::SuperAdmin, 200],
    [Role::Admin, 200],
    [Role::Editor, 200],
    [null, 403],
]);

it('lists the pages with their status and finds one in any language', function () {
    $this->actingAs(pageUser(Role::Editor));

    $about = page();
    $draft = page(['title' => ['en' => 'Prices', 'it' => 'Prezzi'], 'slug' => ['en' => 'prices'], 'published_at' => null]);

    Livewire::test(ListPages::class)
        ->assertCanSeeTableRecords([$about, $draft])
        ->assertSee('/about')
        ->assertSee('Published')
        ->assertSee('Draft')
        ->searchTable('prezzi')
        ->assertCanSeeTableRecords([$draft])
        ->assertCanNotSeeTableRecords([$about]);
});

it('creates a page and makes its address from the title', function () {
    $this->actingAs(pageUser(Role::Editor));

    Livewire::test(CreatePage::class)
        ->fillForm(['title.en' => 'Über uns & Co.'])
        ->assertSchemaStateSet(['slug.en' => 'uber-uns-co'])
        ->fillForm([
            'title.it' => 'Chi siamo',
            'body.en' => '<p>Our story</p>',
            'published_at' => now()->subHour(),
        ])
        ->assertSchemaStateSet(['slug.it' => 'chi-siamo'])
        ->call('create')
        ->assertHasNoFormErrors();

    $page = Page::sole();

    expect($page->getTranslations('slug'))->toBe(['en' => 'uber-uns-co', 'it' => 'chi-siamo'])
        ->and($page->template)->toBe('default')
        ->and($page->isPublished())->toBeTrue();

    $this->get('/uber-uns-co')->assertOk()->assertSee('Our story');
});

it('keeps an address that was typed by hand', function () {
    $this->actingAs(pageUser(Role::Editor));

    Livewire::test(CreatePage::class)
        ->fillForm(['slug.en' => 'who-we-are'])
        ->fillForm(['title.en' => 'About us'])
        ->assertSchemaStateSet(['slug.en' => 'who-we-are']);
});

it('refuses an address that cannot work', function (string $slug) {
    $this->actingAs(pageUser(Role::Editor));

    page();

    Livewire::test(CreatePage::class)
        ->fillForm(['title.en' => 'New', 'slug.en' => $slug])
        ->call('create')
        ->assertHasFormErrors(['slug.en']);
})->with([
    'taken' => 'about',
    'capitals and spaces' => 'About Us',
    'a leading slash' => '/about-us',
    'a language' => 'it/about',
    'the admin panel' => 'admin',
    'empty' => '',
]);

it('refuses an address that a route of the site answers', function (string $slug) {
    Route::get('blog', fn () => 'The blog');
    Route::get('blog/{post}', fn () => 'A post');
    Route::post('contact', fn () => 'Sent');

    $this->actingAs(pageUser(Role::Editor));

    Livewire::test(CreatePage::class)
        ->fillForm(['title.en' => 'New', 'slug.en' => 'blog', 'title.it' => 'Nuova', 'slug.it' => $slug])
        ->call('create')
        ->assertHasFormErrors(['slug.en', 'slug.it']);
})->with([
    'a route' => 'blog',
    'a route with a parameter' => 'blog/first-post',
    'a route for another method' => 'contact',
]);

it('accepts an address next to the routes of the site', function () {
    Route::get('blog/{post}', fn () => 'A post');

    $this->actingAs(pageUser(Role::Editor));

    Livewire::test(CreatePage::class)
        ->fillForm(['title.en' => 'New', 'slug.en' => 'blog', 'title.it' => 'Nuova', 'slug.it' => 'blog/first-post/comments'])
        ->call('create')
        ->assertHasNoFormErrors();

    $this->get('/blog')->assertOk()->assertSee('New');
});

it('accepts the same address in two languages and the own address of a page', function () {
    $this->actingAs(pageUser(Role::Editor));

    $page = page(['slug' => ['en' => 'about', 'it' => 'about']]);

    Livewire::test(EditPage::class, ['record' => $page->id])
        ->assertSchemaStateSet(['title.it' => 'Chi siamo', 'slug.en' => 'about'])
        ->fillForm(['title.en' => 'About the studio', 'slug.it' => 'services/about'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($page->refresh()->getTranslations('title'))->toBe(['en' => 'About the studio', 'it' => 'Chi siamo'])
        ->and($page->getTranslations('slug'))->toBe(['en' => 'about', 'it' => 'services/about']);
});

it('refuses an address that another page answers in a language without one', function (array $existing, array $new, string $field) {
    page(['title' => ['en' => 'Other'], 'slug' => $existing]);

    $this->actingAs(pageUser(Role::Editor));

    Livewire::test(CreatePage::class)
        ->fillForm(['title' => ['en' => 'New', 'it' => 'Nuova'], 'slug' => $new])
        ->call('create')
        ->assertHasFormErrors([$field]);

    expect(Page::count())->toBe(1);
})->with([
    'the other page falls back to it' => [['en' => 'team'], ['en' => 'crew', 'it' => 'team'], 'slug.it'],
    'this page falls back to it' => [['en' => 'crew', 'it' => 'team'], ['en' => 'team', 'it' => ''], 'slug.en'],
    'the same language' => [['en' => 'crew', 'it' => 'team'], ['en' => 'squad', 'it' => 'team'], 'slug.it'],
]);

it('says only that an address is taken when the other page has it in the same language', function () {
    page(['slug' => ['en' => 'team']]);

    $this->actingAs(pageUser(Role::Editor));

    Livewire::test(CreatePage::class)
        ->fillForm(['title' => ['en' => 'Team'], 'slug' => ['en' => 'team']])
        ->call('create')
        ->assertHasFormErrors(['slug.en'])
        ->assertSee('has already been taken')
        ->assertDontSee('Another record already answers this address');
});

it('names the language in which the two addresses meet', function () {
    page(['slug' => ['en' => 'crew', 'it' => 'team']]);

    $this->actingAs(pageUser(Role::Editor));

    Livewire::test(CreatePage::class)
        ->fillForm(['title' => ['en' => 'Team'], 'slug' => ['en' => 'team']])
        ->call('create')
        ->assertSee('Another record already answers this address in Italian.');
});

it('refuses to empty an address when the fallback belongs to another page', function () {
    $page = page(['slug' => ['en' => 'team', 'it' => 'squadra']]);
    page(['slug' => ['en' => 'crew', 'it' => 'team']]);

    $this->actingAs(pageUser(Role::Editor));

    Livewire::test(EditPage::class, ['record' => $page->getKey()])
        ->fillForm(['slug' => ['en' => 'team', 'it' => '']])
        ->call('save')
        ->assertHasFormErrors(['slug.en']);
});

it('accepts an address that another page has in a language where the two never meet', function () {
    page(['slug' => ['en' => 'team', 'it' => 'squadra']]);

    $this->actingAs(pageUser(Role::Editor));

    Livewire::test(CreatePage::class)
        ->fillForm(['title' => ['en' => 'Crew', 'it' => 'Team'], 'slug' => ['en' => 'crew', 'it' => 'team']])
        ->call('create')
        ->assertHasNoFormErrors();
});

it('lets an editor delete a page', function () {
    $this->actingAs(pageUser(Role::Editor));

    $page = page();

    Livewire::test(ListPages::class)->callAction(TestAction::make('delete')->table($page));

    expect(Page::count())->toBe(0);
});

it('does not delete the home page', function () {
    $home = page();
    app(Settings::class)->merge('site', ['home_page' => (string) $home->id]);

    expect($home->delete())->toBeFalse()
        ->and($home->exists)->toBeTrue()
        ->and(Page::home()->is($home))->toBeTrue();
});

it('deletes a page that is not the home page any more', function () {
    $old = page();
    $new = page(['slug' => ['en' => 'new']]);

    app(Settings::class)->merge('site', ['home_page' => (string) $old->id]);
    app(Settings::class)->merge('site', ['home_page' => (string) $new->id]);

    expect($old->delete())->toBeTrue()
        ->and($new->delete())->toBeFalse();

    app(Settings::class)->merge('site', ['home_page' => null]);

    expect($new->delete())->toBeTrue();
});

// The home page cannot be changed in the panel then, so it would be stuck.
it('deletes any page when the core does not serve the pages', function () {
    $page = page();
    app(Settings::class)->merge('site', ['home_page' => (string) $page->id]);

    config(['mela-cms.public_pages' => false]);

    expect($page->delete())->toBeTrue();
});

it('does not offer to delete the home page', function (Role $role) {
    $this->actingAs(pageUser($role));

    $home = page();
    $other = page(['slug' => ['en' => 'other']]);
    app(Settings::class)->merge('site', ['home_page' => (string) $home->id]);

    Livewire::test(ListPages::class)
        ->assertActionDisabled(TestAction::make('delete')->table($home))
        ->assertActionEnabled(TestAction::make('delete')->table($other))
        ->assertSee('The home page cannot be deleted');

    Livewire::test(EditPage::class, ['record' => $home->id])
        ->assertActionDisabled('delete')
        ->assertSee('The home page cannot be deleted');

    Livewire::test(EditPage::class, ['record' => $other->id])
        ->assertActionEnabled('delete')
        ->assertDontSee('The home page cannot be deleted')
        ->callAction('delete');

    expect(Page::sole()->is($home))->toBeTrue();
})->with([Role::Editor, Role::SuperAdmin]);

it('keeps the home page when it is among the pages to delete', function (Role $role) {
    $this->actingAs(pageUser($role));

    $home = page();
    $others = [page(['slug' => ['en' => 'one']]), page(['slug' => ['en' => 'two']])];
    app(Settings::class)->merge('site', ['home_page' => (string) $home->id]);

    Livewire::test(ListPages::class)
        ->selectTableRecords([$home->id, $others[0]->id, $others[1]->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified(keptHomePage('Deleted 2 of 3', 'warning'));

    expect(Page::sole()->is($home))->toBeTrue();

    Livewire::test(ListPages::class)
        ->selectTableRecords([$home->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified(keptHomePage('Failed to delete', 'danger'));

    expect(Page::sole()->is($home))->toBeTrue();
})->with([Role::Editor, Role::SuperAdmin]);

it('offers the templates of the site once there is more than one', function () {
    $this->actingAs(pageUser(Role::Editor));

    Livewire::test(CreatePage::class)->assertFormFieldHidden('template');

    siteView('landing-page', 'landing');

    Livewire::test(CreatePage::class)
        ->assertFormFieldVisible('template')
        ->fillForm(['title.en' => 'Offer', 'template' => 'landing-page'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Page::sole()->template)->toBe('landing-page');
});

it('saves the fields a site adds to the page form', function () {
    config(['mela-cms.resources.pages' => SitePageResource::class]);

    $this->actingAs(pageUser(Role::Editor));

    siteView('home', 'home');

    Livewire::test(CreatePage::class)
        ->assertFormFieldHidden('fields.hero.link')
        ->fillForm([
            'title.en' => 'Welcome',
            'template' => 'home',
            'fields.hero.link' => '/book',
            'fields.hero.button.it' => 'Prenota',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(CreatePage::getResource())->toBe(SitePageResource::class)
        ->and(Page::sole()->field('hero.link'))->toBe('/book')
        ->and(Page::sole()->field('hero.button.it'))->toBe('Prenota');
});

it('removes the pages screen when the site switches it off', function () {
    config(['mela-cms.resources.pages' => null]);

    $panel = (new AdminPanelProvider(app()))->panel(Panel::make());

    expect($panel->getResources())->not->toContain(PageResource::class);

    $this->actingAs(pageUser(Role::Admin));

    Livewire::test(ManageSettings::class)->assertFormFieldHidden('home_page');
});

it('lets an admin choose the home page', function () {
    $this->actingAs(pageUser(Role::Admin));

    $page = page();

    Livewire::test(ManageSettings::class)
        ->fillForm(['home_page' => $page->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Page::home()->is($page))->toBeTrue()
        ->and($page->isHome())->toBeTrue()
        ->and($page->path())->toBe('');

    Livewire::test(ListPages::class)->assertSee('Home page');
});

it('saves the settings after the home page was deleted', function () {
    $this->actingAs(pageUser(Role::Admin));

    $gone = page();
    app(Settings::class)->set('site', ['home_page' => $gone->id]);
    Page::query()->whereKey($gone->id)->delete();

    Livewire::test(ManageSettings::class)
        ->assertSet('data.home_page', null)
        ->fillForm(['contact.phone' => '2'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->get('site.home_page'))->toBeNull()
        ->and(app(Settings::class)->get('site.contact.phone'))->toBe('2');
});

it('does not accept a home page that does not exist', function () {
    $this->actingAs(pageUser(Role::Admin));

    Livewire::test(ManageSettings::class)
        ->fillForm(['home_page' => 999])
        ->call('save')
        ->assertHasFormErrors(['home_page']);
});

it('saves a page after its search engine image was deleted', function () {
    $this->actingAs(pageUser(Role::Editor));

    $gone = Media::fromFile(UploadedFile::fake()->image('gone.jpg')->store('media', 'public'));
    $page = page(['seo' => ['image' => $gone->id, 'title' => ['en' => 'Studio']]]);
    $gone->delete();

    Livewire::test(EditPage::class, ['record' => $page->id])
        ->fillForm(['title.en' => 'About the studio'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($page->refresh()->seo['image'])->toBeNull()
        ->and($page->seo['title']['en'])->toBe('Studio')
        ->and($page->title)->toBe('About the studio');
});

it('warns on the Settings page when a route of the site takes the root', function () {
    $this->actingAs(pageUser(Role::Admin));

    Livewire::test(ManageSettings::class)->assertDontSee('The site has its own route for /');

    Route::get('/', fn () => 'the site home');

    Livewire::test(ManageSettings::class)->assertSee('The site has its own route for /');
});

it('saves nothing for a rich text left empty, and shows the next language', function () {
    $this->actingAs(pageUser(Role::Editor));

    $raw = fn () => json_decode(DB::table('mela_pages')->sole()->body, true);

    Livewire::test(CreatePage::class)
        ->fillForm([
            'title' => ['en' => 'About us', 'it' => 'Chi siamo'],
            'slug' => ['en' => 'about', 'it' => 'chi-siamo'],
            'body' => ['en' => '<p>Our story</p>'],
            'published_at' => now()->subDay(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(array_filter($raw()))->toBe(['en' => '<p>Our story</p>']);

    $this->get('/it/chi-siamo')->assertOk()->assertSee('Our story');

    $edit = fn (string $body) => Livewire::test(EditPage::class, ['record' => Page::sole()->getKey()])
        ->fillForm(['body' => ['it' => $body]])
        ->call('save')
        ->assertHasNoFormErrors();

    $edit('<p>La nostra storia</p>');
    expect($raw()['it'])->toBe('<p>La nostra storia</p>');

    // Emptied again.
    $edit('<p></p>');
    expect(array_filter($raw()))->toBe(['en' => '<p>Our story</p>']);

    $edit('<p></p><hr>');
    expect($raw()['it'])->toContain('<hr>');

    // Not null: a column of a site may refuse it.
    Livewire::test(CreatePage::class)->assertFormFieldExists(
        'body.en',
        fn (RichText $field): bool => array_values($field->getStateToDehydrate('<p></p>')) === ['']
            && is_array(array_first($field->json()->getStateToDehydrate('<p></p>'))),
    );
});

it('adds an image of the text to the media library', function () {
    $this->actingAs(pageUser(Role::Editor));

    Storage::fake('tmp-for-tests');

    $path = null;

    // Stored the way Livewire stores an upload, with its name in the file name.
    $upload = UploadedFile::fake()->image('Team.jpg', 600, 400);
    $upload->storeAs('livewire-tmp', $name = TemporaryUploadedFile::generateHashNameWithOriginalNameEmbedded($upload), 'tmp-for-tests');

    Livewire::test(CreatePage::class)
        ->assertFormFieldExists('body.en', function (RichText $field) use (&$path, $name) {
            $path = $field->saveUploadedFileAttachment(TemporaryUploadedFile::createFromLivewire($name));

            return true;
        });

    $media = Media::sole();

    expect($media->path)->toBe($path)->toStartWith('media/')
        ->and($media->name)->toBe('Team')
        ->and($media->width)->toBe(600)
        ->and($media->conversions)->toHaveKey('thumb');
});

it('gives a site entity its address in each language', function () {
    Schema::create('posts', function (Blueprint $table) {
        $table->id();
        $table->json('title');
        $table->json('slug');
        $table->timestamp('published_at')->nullable();
        $table->timestamps();
    });

    Route::middleware('web')->get('/blog/{slug}', function (string $slug) {
        $post = Post::published()->whereSlug($slug)->firstOrFail();

        app(Languages::class)->localize(array_map(fn (string $slug) => "blog/{$slug}", $post->slugs()));

        return $post->title.'|'.implode('|', app(Languages::class)->alternates());
    });

    Post::create(['title' => ['en' => 'News', 'it' => 'Novità'], 'slug' => ['en' => 'news', 'it' => 'novita'], 'published_at' => now()]);
    Post::create(['title' => ['en' => 'Draft'], 'slug' => ['en' => 'draft']]);

    $this->get('/it/blog/novita')->assertOk()->assertSee('Novità|http://localhost/blog/news|http://localhost/it/blog/novita');
    $this->get('/blog/novita')->assertNotFound();
    $this->get('/blog/draft')->assertNotFound();

    expect(Post::whereSlug('novita', 'it')->exists())->toBeTrue();
});

it('keeps the published scope working in a query joined to another publishable table', function () {
    Schema::create('posts', function (Blueprint $table) {
        $table->id();
        $table->json('title');
        $table->json('slug');
        $table->timestamp('published_at')->nullable();
        $table->timestamps();
    });

    $published = page();
    page(['slug' => ['en' => 'draft'], 'published_at' => null]);
    Post::create(['title' => ['en' => 'Draft'], 'slug' => ['en' => 'draft']]);

    // Both tables have `published_at`: the scope reads the one of the pages.
    $ids = Page::published()->crossJoin('posts')->pluck('mela_pages.id')->all();

    expect($ids)->toBe([$published->id]);
});
