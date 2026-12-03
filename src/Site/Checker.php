<?php

namespace Melasistema\MelaCms\Site;

/**
 * Runs the checks of mela:check. Errors come first, then warnings, each in
 * the order of the checks.
 */
class Checker
{
    /**
     * @var list<class-string<Checks\Check>>
     */
    public const array CHECKS = [
        Checks\EntitySitemap::class,
        Checks\EntityHiddenValues::class,
        Checks\EntityTest::class,
        Checks\LayoutHead::class,
        Checks\TemplateView::class,
        Checks\RouteShadowsPage::class,
        Checks\ContentHome::class,
        Checks\ContentTranslation::class,
        Checks\ContentAlt::class,
        Checks\ContentDeadLink::class,
        Checks\ContentMedia::class,
    ];

    /**
     * @return list<Finding>
     */
    public function check(): array
    {
        $findings = [];

        foreach (self::CHECKS as $check) {
            array_push($findings, ...iterator_to_array(app($check)->findings(), false));
        }

        usort($findings, fn (Finding $a, Finding $b): int => ($a->level === Finding::ERROR ? 0 : 1) <=> ($b->level === Finding::ERROR ? 0 : 1));

        return $findings;
    }
}
