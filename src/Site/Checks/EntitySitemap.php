<?php

namespace Melasistema\MelaCms\Site\Checks;

use Melasistema\MelaCms\Site\Finding;
use Melasistema\MelaCms\Site\Inspector;

/**
 * A model of the site with an address of its own is in the sitemap.
 */
class EntitySitemap implements Check
{
    public function __construct(private Inspector $inspector) {}

    public function findings(): iterable
    {
        foreach ($this->inspector->models() as $class => $model) {
            if (in_array('HasSlug', $model['traits'], true) && method_exists($class, 'paths') && ! $model['sitemap']) {
                yield Finding::error(
                    'entity.sitemap',
                    (string) $model['file'],
                    "{$class} has an address of its own (HasSlug and paths()) but is not in the sitemap list of config/mela-cms.php: search engines are not told about its records.",
                    Finding::guide('entity.md#7-sitemap'),
                );
            }
        }
    }
}
