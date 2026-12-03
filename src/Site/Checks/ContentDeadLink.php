<?php

namespace Melasistema\MelaCms\Site\Checks;

use Illuminate\Support\Str;
use Melasistema\MelaCms\Install\Project;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Site\Content;
use Melasistema\MelaCms\Site\Finding;
use Melasistema\MelaCms\SiteRoutes;

/**
 * A link inside the content to the site itself reaches a page, a route or a
 * public file. Worked out from the pages and the routes: no request is made.
 */
class ContentDeadLink implements Check
{
    /**
     * The address of each published page in each language: [locale => [path => true]].
     *
     * @var array<string, array<string, true>>|null
     */
    private ?array $pages = null;

    public function __construct(private Content $content, private Languages $languages, private Project $project) {}

    public function findings(): iterable
    {
        foreach ($this->content->models() as $model) {
            foreach ($this->content->published($model) as $record) {
                foreach ($this->content->texts($record) as $path => $text) {
                    foreach ($this->links($text) as $link) {
                        if (! $this->answers($link)) {
                            yield Finding::warning(
                                'content.dead-link',
                                Content::place($record),
                                "The link {$link} in {$path} of ".Content::name($record).' reaches no page, route or file of the site.',
                            );
                        }
                    }
                }
            }
        }
    }

    /**
     * The links of a text: the href of each anchor, or the whole text when
     * it is an address, as a link field holds it.
     *
     * @return list<string>
     */
    private function links(string $text): array
    {
        if (preg_match('~^/(?!/)[^\s<>"\']*$~', $text) === 1) {
            return [$text];
        }

        preg_match_all('/<a\b[^>]*\bhref\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $text, $matches);

        return array_values(array_unique(array_map(
            fn (string $double, string $single): string => html_entity_decode($double !== '' ? $double : $single),
            $matches[2],
            $matches[3],
        )));
    }

    /**
     * Whether an address of the site answers the link. A link elsewhere, or
     * one that is not an address (mailto:, #top), is not checked.
     */
    private function answers(string $link): bool
    {
        $url = parse_url($link);

        if ($url === false) {
            return true;
        }

        $locale = $this->languages->default();
        $site = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (isset($url['scheme']) || isset($url['host'])) {
            $host = $url['host'] ?? null;

            if (! in_array($url['scheme'] ?? 'https', ['http', 'https'], true) || $host === null || $site === null) {
                return true;
            }

            if ($host !== $site) {
                $subdomain = config('mela-cms.locale_urls') === 'subdomain' && str_ends_with($host, ".{$site}")
                    ? $this->languages->fromSlug(Str::beforeLast($host, ".{$site}"))
                    : null;

                if ($subdomain === null) {
                    return true;
                }

                $locale = $subdomain;
            }
        }

        $path = $url['path'] ?? '';

        if (! str_starts_with($path, '/')) {
            return true;
        }

        $path = trim(rawurldecode($path), '/');

        if (config('mela-cms.locale_urls') !== 'subdomain') {
            $prefix = $this->languages->fromSlug(Str::before($path, '/'));

            if ($prefix !== null) {
                $locale = $prefix;
                $path = Str::after($path, '/') === $path ? '' : Str::after($path, '/');
            }
        }

        return $path === ''
            || isset($this->pages()[$locale][$path])
            || SiteRoutes::answer($path)
            || (! str_contains($path, '..') && is_file($this->project->path("public/{$path}")));
    }

    /**
     * @return array<string, array<string, true>>
     */
    private function pages(): array
    {
        if ($this->pages !== null) {
            return $this->pages;
        }

        $this->pages = array_fill_keys($this->languages->all(), []);

        if (in_array(Page::class, $this->content->models(), true) && config('mela-cms.public_pages')) {
            foreach (Page::query()->published()->lazyById() as $page) {
                foreach ($page->slugs() as $locale => $slug) {
                    if ($slug !== null) {
                        $this->pages[$locale][$slug] = true;
                    }
                }
            }
        }

        return $this->pages;
    }
}
