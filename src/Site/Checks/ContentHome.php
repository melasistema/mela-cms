<?php

namespace Melasistema\MelaCms\Site\Checks;

use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\Site\Content;
use Melasistema\MelaCms\Site\Finding;
use Melasistema\MelaCms\Site\Inspector;
use Melasistema\MelaCms\SiteRoutes;

/**
 * The root of the site shows a published home page, unless a route of the
 * site serves it.
 */
class ContentHome implements Check
{
    private const string PLACE = 'settings site.home_page';

    public function __construct(private Inspector $inspector, private Settings $settings) {}

    public function findings(): iterable
    {
        if (! config('mela-cms.public_pages') || config('mela-cms.resources.pages') === null
            || ! $this->inspector->hasTable(Page::class) || SiteRoutes::answer('/')) {
            return;
        }

        $id = $this->settings->get('site.home_page');
        $home = Page::home();

        $problem = match (true) {
            blank($id) => 'No home page is chosen on the Settings page',
            $home === null => "The home page chosen on the Settings page ({$id}) does not exist any more",
            ! $home->isPublished() => 'The home page '.Content::name($home).' is a draft',
            default => null,
        };

        if ($problem !== null) {
            yield Finding::warning('content.home', self::PLACE, "{$problem}: the root of the site shows a placeholder to visitors.");
        }
    }
}
