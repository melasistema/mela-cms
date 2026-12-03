<?php

namespace Melasistema\MelaCms\Site\Checks;

use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Site\Content;
use Melasistema\MelaCms\Site\Finding;
use Melasistema\MelaCms\Site\Inspector;
use Melasistema\MelaCms\SiteRoutes;

/**
 * No route of the site answers the address of a published page: the route
 * would win, and the page would never be shown.
 */
class RouteShadowsPage implements Check
{
    public function __construct(private Inspector $inspector, private Languages $languages) {}

    public function findings(): iterable
    {
        if (! config('mela-cms.public_pages') || ! $this->inspector->hasTable(Page::class)) {
            return;
        }

        foreach (Page::query()->published()->lazyById() as $page) {
            $addresses = [];

            foreach ($this->languages->all() as $locale) {
                $path = $page->path($locale);

                if (SiteRoutes::answer($path)) {
                    $addresses[] = parse_url($this->languages->url($locale, $path), PHP_URL_PATH) ?: '/';
                }
            }

            if ($addresses !== []) {
                yield Finding::error(
                    'route.shadows-page',
                    Content::place($page),
                    'The page '.Content::name($page).' is never shown at '.implode(', ', array_unique($addresses)).': a route of the site answers that address first. Change the address of the page, or the route.',
                );
            }
        }
    }
}
