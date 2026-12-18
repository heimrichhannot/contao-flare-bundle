<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Model;

use Contao\Model;

/**
 * A department of the sandbox's job board.
 */
final class JobArchiveModel extends Model
{
    protected static $strTable = 'tl_sandbox_job_archive';
}
