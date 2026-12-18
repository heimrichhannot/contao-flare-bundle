<?php

declare(strict_types=1);

$GLOBALS['TL_LANG']['tl_sandbox_job']['title'] = ['Title', 'The posting\'s job title.'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['alias'] = [
    'Alias',
    'The posting\'s URL name; generated from the title when empty.',
];
$GLOBALS['TL_LANG']['tl_sandbox_job']['employmentType'] = ['Employment type', 'How the position is employed.'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['location'] = ['Location', 'The city the position is based in.'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['remote'] = ['Remote possible', 'The position can be worked remotely.'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['vacancies'] = ['Open positions', 'How many people are hired; 0 when filled.'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['date'] = ['Posted', 'The date the posting went up.'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['salaryMin'] = ['Salary from', 'EUR per year; 0 when not stated.'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['salaryMax'] = ['Salary to', 'EUR per year; 0 when not stated.'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['teaser'] = ['Teaser', 'One or two sentences for the list.'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['published'] = ['Publish posting', 'Make the posting visible.'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['start'] = ['Show from', 'Hide the posting before this time.'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['stop'] = ['Show until', 'Hide the posting from this time on.'];

$GLOBALS['TL_LANG']['tl_sandbox_job']['title_legend'] = 'Title and alias';
$GLOBALS['TL_LANG']['tl_sandbox_job']['job_legend'] = 'Position';
$GLOBALS['TL_LANG']['tl_sandbox_job']['salary_legend'] = 'Salary';
$GLOBALS['TL_LANG']['tl_sandbox_job']['teaser_legend'] = 'Teaser';
$GLOBALS['TL_LANG']['tl_sandbox_job']['publish_legend'] = 'Publish settings';

$GLOBALS['TL_LANG']['tl_sandbox_job']['employmentTypes'] = [
    'full_time' => 'Full-time',
    'part_time' => 'Part-time',
    'contract' => 'Contract',
    'internship' => 'Internship',
    'working_student' => 'Working student',
];

// Operations: the keys of 5.x's default operations, which 4.13's DCA uses too; a label set here wins over 5.x's
// default label.
$GLOBALS['TL_LANG']['tl_sandbox_job']['new'] = ['New posting', 'Create a new posting'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['children'] = ['Edit content', 'Edit the content elements of posting ID %s'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['edit'] = ['Edit posting', 'Edit the settings of posting ID %s'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['copy'] = ['Duplicate posting', 'Duplicate posting ID %s'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['cut'] = ['Move posting', 'Move posting ID %s'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['delete'] = ['Delete posting', 'Delete posting ID %s'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['toggle'] = ['Publish/unpublish posting', 'Publish/unpublish posting ID %s'];
$GLOBALS['TL_LANG']['tl_sandbox_job']['show'] = ['Posting details', 'Show the details of posting ID %s'];
