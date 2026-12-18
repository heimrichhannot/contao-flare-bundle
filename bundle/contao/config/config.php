<?php

declare(strict_types=1);

use HeimrichHannot\FlareSandbox\Model\JobArchiveModel;
use HeimrichHannot\FlareSandbox\Model\JobModel;

// Job postings: departments → postings → content elements. Core sets tl_content's dynamic parent table from this list
// (as for news), so the postings own their content elements on every version.
$GLOBALS['BE_MOD']['content']['sandbox_jobs'] = [
    'tables' => ['tl_sandbox_job_archive', 'tl_sandbox_job', 'tl_content'],
];

$GLOBALS['TL_MODELS']['tl_sandbox_job_archive'] = JobArchiveModel::class;
$GLOBALS['TL_MODELS']['tl_sandbox_job'] = JobModel::class;
