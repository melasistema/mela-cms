<?php

use Illuminate\Support\Facades\Route;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Seo;
use Melasistema\MelaCms\Testing\InteractsWithPages;
use Melasistema\MelaCms\Tests\Fixtures\User;
use PHPUnit\Framework\AssertionFailedError;

uses(InteractsWithPages::class);

beforeEach(function () {
    $this->install(['--locales' => 'en,it']);
});

function aboutPage(array $attributes = []): Page
{
    return Page::create([
        'title' => ['en' => 'About us', 'it' => 'Chi siamo'],
        'slug' => ['en' => 'about', 'it' => 'chi-siamo'],
        'published_at' => now()->subDay(),
        ...$attributes,
    ]);
}

/**
 * A route of the site at /check. The page is the one a correct layout prints,
 * changed by $change(locale, html) to break it.
 */
function checkRoute(?Closure $change = null, string $body = ''): void
{
    Route::middleware('web')->get('/check', function () use ($change, $body) {
        $locale = app()->getLocale();
        $html = '<!DOCTYPE html><html lang="'.$locale.'"><head>'
            .app(Seo::class)->title('Check')->render()
            .app(Languages::class)->hreflang()
            .'</head><body>'.$body.'</body></html>';

        return $change === null ? $html : $change($locale, $html);
    });
}

it('passes a page of the core in every language, and gives the responses', function () {
    $responses = $this->assertPageWorks(aboutPage());

    expect(array_keys($responses))->toBe(['en', 'it']);
    $responses['it']->assertSee('Chi siamo');
});

it('passes a path served by a route of the site', function () {
    checkRoute(body: '<img src="/a.png" alt=""><img src="/b.png" alt="A tree">');

    $this->assertPageWorks('/check');
});

it('passes a page written in one language, whose other address points to it', function () {
    $page = aboutPage(['title' => ['en' => 'About us']]);

    $responses = $this->assertPageWorks($page);

    $responses['it']->assertSee('<link rel="canonical" href="http://localhost/about">', false);
});

it('starts each request afresh, as a server does', function () {
    // The page tells its translated paths; a route requested after it in the
    // same test must not answer with them.
    $this->assertPageWorks(aboutPage());

    checkRoute();

    $this->assertPageWorks('/check');
});

it('fails a route that tells its translated address in one language only', function () {
    // At /check in English and /controllo in Italian. Without a fresh start,
    // the Italian request would keep the paths the English one told.
    $record = (new class extends Page
    {
        public function url(?string $locale = null): string
        {
            $locale ??= app(Languages::class)->current();

            return app(Languages::class)->url($locale, $locale === 'it' ? '/controllo' : '/check');
        }
    })->setRawAttributes(aboutPage()->getAttributes(), true);
    $page = function () {
        if (request()->is('check')) {
            app(Languages::class)->localize(['en' => '/check', 'it' => '/controllo']);
        }

        return '<!DOCTYPE html><html lang="'.app()->getLocale().'"><head>'.app(Seo::class)->render().app(Languages::class)->hreflang().'</head></html>';
    };
    Route::middleware('web')->get('/check', $page);
    Route::middleware('web')->get('/controllo', $page);

    expect(fn () => $this->assertPageWorks($record))
        ->toThrow(AssertionFailedError::class, 'The page at http://localhost/it/controllo (it) has the wrong hreflang tags');
});

it('fails a page that is not found in one language', function () {
    checkRoute(fn (string $locale, string $html) => $locale === 'it' ? abort(404) : $html);

    expect(fn () => $this->assertPageWorks('/check'))
        ->toThrow(AssertionFailedError::class, 'The page at http://localhost/it/check (it) does not answer 200.');
});

it('fails a page without one title', function (Closure $change, string $message) {
    checkRoute($change);

    expect(fn () => $this->assertPageWorks('/check'))->toThrow(AssertionFailedError::class, $message);
})->with([
    'none' => [fn ($locale, $html) => preg_replace('#<title>.*?</title>#', '', $html), 'has 0 <title> tags instead of one'],
    'two' => [fn ($locale, $html) => str_replace('<head>', '<head><title>Mine</title>', $html), 'has 2 <title> tags instead of one'],
    'empty' => [fn ($locale, $html) => preg_replace('#<title>.*?</title>#', '<title> </title>', $html), 'has an empty <title>'],
]);

it('fails a page in the wrong language', function () {
    checkRoute(fn ($locale, $html) => str_replace('<html lang="it"', '<html lang="en"', $html));

    expect(fn () => $this->assertPageWorks('/check'))
        ->toThrow(AssertionFailedError::class, 'The page at http://localhost/it/check (it) has <html lang="en">');
});

it('fails a page without its canonical address', function (Closure $change) {
    checkRoute($change);

    expect(fn () => $this->assertPageWorks('/check'))->toThrow(AssertionFailedError::class, 'has the wrong canonical address');
})->with([
    'none' => [fn ($locale, $html) => preg_replace('#<link rel="canonical"[^>]*>#', '', $html)],
    'another' => [fn ($locale, $html) => preg_replace('#<link rel="canonical"[^>]*>#', '<link rel="canonical" href="http://localhost/">', $html)],
    'two' => [fn ($locale, $html) => str_replace('<head>', '<head><link rel="canonical" href="http://localhost/check">', $html)],
]);

it('fails a page with the wrong hreflang tags', function (Closure $change, string $message) {
    checkRoute($change);

    expect(fn () => $this->assertPageWorks('/check'))->toThrow(AssertionFailedError::class, $message);
})->with([
    'none' => [fn ($locale, $html) => preg_replace('#<link rel="alternate"[^>]*>#', '', $html), 'has the wrong hreflang tags'],
    'one missing' => [fn ($locale, $html) => preg_replace('#<link rel="alternate" hreflang="it"[^>]*>#', '', $html), 'has the wrong hreflang tags'],
    'wrong address' => [fn ($locale, $html) => str_replace('href="http://localhost/it/check"', 'href="http://localhost/it/controllo"', $html), 'has the wrong hreflang tags'],
    'twice' => [fn ($locale, $html) => str_replace('<head>', '<head><link rel="alternate" hreflang="en" href="http://localhost/check">', $html), 'has the hreflang tag of en twice'],
]);

it('fails a record served without Seo::for(), in a language it is not written in', function () {
    // Written in English only, at /check, by a route that forgets Seo::for():
    // the English page announces Italian too.
    $record = (new class extends Page
    {
        public function url(?string $locale = null): string
        {
            return app(Languages::class)->url($locale ?? app(Languages::class)->current(), '/check');
        }
    })->setRawAttributes(aboutPage(['title' => ['en' => 'About us']])->getAttributes(), true);
    checkRoute();

    expect(fn () => $this->assertPageWorks($record))
        ->toThrow(AssertionFailedError::class, 'The page at http://localhost/check (en) has the wrong hreflang tags');
});

it('fails an image without alt', function () {
    checkRoute(body: '<img src="/a.png" alt=""><img src="/b.png">');

    expect(fn () => $this->assertPageWorks('/check'))
        ->toThrow(AssertionFailedError::class, 'The page at http://localhost/check (en) has an image without alt: <img src="/b.png">');
});

it('finds no page of a draft in any language', function () {
    $this->assertPageNotFound(aboutPage(['published_at' => null]));
});

it('fails a page that answers where none is expected', function () {
    expect(fn () => $this->assertPageNotFound(aboutPage()))
        ->toThrow(AssertionFailedError::class, 'The page at http://localhost/about (en) answers 200 instead of 404.');
});

it('needs the address of a record', function () {
    expect(fn () => $this->assertPageWorks(new User))
        ->toThrow(AssertionFailedError::class, 'Melasistema\MelaCms\Tests\Fixtures\User has no url($locale) method');
});
