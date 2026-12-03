<?php

namespace Melasistema\MelaCms\Site\Checks;

use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Site\Content;
use Melasistema\MelaCms\Site\Finding;
use Melasistema\MelaCms\Site\Inspector;

/**
 * The template of each page has its view.
 */
class TemplateView implements Check
{
    public function __construct(private Inspector $inspector) {}

    public function findings(): iterable
    {
        if (! $this->inspector->hasTable(Page::class)) {
            return;
        }

        foreach (Page::query()->whereNotIn('template', array_keys(Page::templates()))->lazyById() as $page) {
            yield Finding::error(
                'template.view',
                Content::place($page),
                'The page '.Content::name($page)." uses the template {$page->template}, which has no view: it is shown with pages/default. Add resources/views/pages/{$page->template}.blade.php, or choose another template for the page.",
            );
        }
    }
}
