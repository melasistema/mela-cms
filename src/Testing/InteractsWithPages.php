<?php

namespace Melasistema\MelaCms\Testing;

use Dom\HTMLDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Melasistema\MelaCms\Languages;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use Symfony\Component\HttpFoundation\Response;

/**
 * Assertions for the feature tests of a site: a public page answers in every
 * site language with what a visitor and a search engine need. For a test
 * class that extends Laravel's TestCase:
 *
 *     use \Melasistema\MelaCms\Testing\InteractsWithPages;
 *
 *     $this->assertPageWorks($service);
 *     $this->assertPageWorks('/services');
 *     $this->assertPageNotFound($draft);
 *
 * A page is a record with a url($locale) method, or a path served by a route
 * of the site. Each request starts from a fresh state, as on a server, so a
 * page cannot pass with the tags of the page requested before it.
 */
trait InteractsWithPages
{
    /**
     * Request the page in every site language and assert that each answers
     * 200, with one title that is not empty, the language in <html lang>, its
     * canonical address, the hreflang tags of the languages it is written in,
     * and an alt attribute on every image.
     *
     * @return array<string, TestResponse<Response>> [locale => response]
     */
    public function assertPageWorks(Model|string $page): array
    {
        $addresses = $this->pageAddresses($page);
        $languages = app(Languages::class);
        $written = $page instanceof Model ? $languages->of($page) : $languages->all();
        $default = $languages->default();
        $fallbacks = array_combine(array_keys($addresses), array_map($languages->fallbacks(...), array_keys($addresses)));

        $hreflang = [];

        if (count($written) > 1) {
            foreach ($written as $locale) {
                $hreflang[self::tag($locale)] = $addresses[$locale];
            }

            $hreflang['x-default'] = $addresses[in_array($default, $written, true) ? $default : $written[0]];
        }

        $responses = [];

        foreach ($addresses as $locale => $address) {
            $where = "The page at {$address} ({$locale})";
            $response = $responses[$locale] = $this->requestPage($address, $where);
            $html = HTMLDocument::createFromString((string) $response->getContent(), LIBXML_NOERROR);

            $titles = array_map(fn ($node) => trim((string) $node->textContent), iterator_to_array($html->querySelectorAll('head title')));
            Assert::assertCount(1, $titles, "{$where} has ".count($titles).' <title> tags instead of one. Print @seo in the <head> of the layout and write no <title> by hand.');
            Assert::assertNotSame('', $titles[0], "{$where} has an empty <title>.");

            $lang = $html->documentElement?->getAttribute('lang');
            Assert::assertSame(self::tag($locale), $lang, "{$where} has <html lang=\"{$lang}\">. Write <html lang=\"{{ str_replace('_', '-', app()->getLocale()) }}\"> in the layout.");

            $canonical = in_array($locale, $written, true)
                ? $address
                : $addresses[array_find($fallbacks[$locale], fn (string $fallback) => in_array($fallback, $written, true)) ?? $locale];
            $canonicals = array_map(fn ($node) => (string) $node->getAttribute('href'), iterator_to_array($html->querySelectorAll('link[rel="canonical"]')));
            Assert::assertSame([$canonical], $canonicals, "{$where} has the wrong canonical address. Print @seo in the layout and call Seo::for(\$record) where the record is served, with its paths in Languages::localize().");

            $alternates = [];

            foreach ($html->querySelectorAll('link[rel="alternate"][hreflang]') as $node) {
                $tag = (string) $node->getAttribute('hreflang');
                Assert::assertArrayNotHasKey($tag, $alternates, "{$where} has the hreflang tag of {$tag} twice.");
                $alternates[$tag] = (string) $node->getAttribute('href');
            }

            ksort($alternates);
            ksort($hreflang);
            Assert::assertSame($hreflang, $alternates, "{$where} has the wrong hreflang tags. Print @hreflang in the layout, and pass the paths of a translated address to Languages::localize().");

            foreach ($html->querySelectorAll('img') as $image) {
                Assert::assertTrue($image->hasAttribute('alt'), "{$where} has an image without alt: ".$html->saveHtml($image).'. Print the alt text of the media, or alt="" for an image that only decorates.');
            }
        }

        return $responses;
    }

    /**
     * Request the page in every site language and assert that none is found,
     * as for a draft.
     */
    public function assertPageNotFound(Model|string $page): void
    {
        foreach ($this->pageAddresses($page) as $locale => $address) {
            $this->resetPageState();
            $status = $this->get($address)->getStatusCode();

            Assert::assertSame(404, $status, "The page at {$address} ({$locale}) answers {$status} instead of 404.");
        }
    }

    /**
     * The address of the page in every site language: [locale => url]. Made
     * outside any request, so the language of the request before does not
     * count.
     *
     * @return array<string, string>
     */
    private function pageAddresses(Model|string $page): array
    {
        $this->resetPageState();
        $languages = app(Languages::class);

        if ($page instanceof Model && ! method_exists($page, 'url')) {
            Assert::fail($page::class.' has no url($locale) method: give the model one, or pass the path of the page.');
        }

        return array_combine($languages->all(), array_map(
            fn (string $locale) => $page instanceof Model ? $page->url($locale) : $languages->url($locale, $page),
            $languages->all(),
        ));
    }

    /**
     * @return TestResponse<Response>
     */
    private function requestPage(string $address, string $where): TestResponse
    {
        $this->resetPageState();
        $response = $this->get($address);

        try {
            $response->assertOk();
        } catch (AssertionFailedError $e) {
            Assert::fail("{$where} does not answer 200.\n".$e->getMessage());
        }

        return $response;
    }

    /**
     * What one request leaves behind for the next in a test, and a server
     * does not: the language, the tags and the addresses of the page.
     */
    private function resetPageState(): void
    {
        app()->forgetScopedInstances();
        app()->instance('request', Request::create((string) config('app.url')));
        app()->setLocale(app(Languages::class)->default());
    }

    private static function tag(string $locale): string
    {
        return str_replace('_', '-', $locale);
    }
}
