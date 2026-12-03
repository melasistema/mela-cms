<?php

namespace Melasistema\MelaCms\Site\Checks;

use Melasistema\MelaCms\Site\Finding;

/**
 * One thing mela:check looks at. Reads only: a check never writes a file or
 * a row, and a table that does not exist yet gives no finding.
 */
interface Check
{
    /**
     * @return iterable<Finding>
     */
    public function findings(): iterable;
}
