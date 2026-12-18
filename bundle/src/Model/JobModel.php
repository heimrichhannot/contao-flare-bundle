<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Model;

use Contao\Model;

/**
 * A job posting of the sandbox's job board; its body is its content elements.
 */
final class JobModel extends Model
{
    protected static $strTable = 'tl_sandbox_job';
}
