# Design: sample fixtures — job postings on the generic list type, a fuller newsroom

Branch `sandbox/fixtures` (from `sandbox/main` at `b2d431a`). Brainstormed with the user on 2026-12-18.

## Intent

The sandbox exists to see FLARE's lists, filters and pagination at work on three Contao versions side by side. Its
sample data is too thin for that: there is no list of the generic list type (`flare_generic_dc`) at all, the news list
has five items and one archive (so the archive filter has nothing to choose from and the paginator never shows), and
most of FLARE's filter elements appear on no list. This branch gives the sandbox realistic data that exercises every
filter element that ships with FLARE, and enough entries to page through.

## Goals, non-goals, anti-goals

Goals *(user)*:
- A sample list of the generic list type on a table built for it: **job postings**, sorted into **departments** that
  act as archives (so an archive select works on it too).
- 20 visible postings, **4 per page → 5 pages**. A posting has a **teaser only**; its body is **content elements that
  are its children**, the way `tl_article` owns `tl_content`.
- At least **25 visible news, 5 per page → 5 pages**, of good quality: specific, plausible, not "Lorem ipsum" or
  "Sandbox news three".
- **Every filter element that ships with FLARE is used on at least one list.**

Non-goals:
- The Codefog Tags filters (`cfg_tags_choice`, `cfg_tags_search`) *(user: keep Codefog out for now)*.
- Changing FLARE itself. The default reader template showing an entry's content elements is a separate idea on
  `v0.2` (`dev/superpowers/ideas/2026-12-18-reader-shows-content-elements.md`, user: postponed); the sandbox ships its
  own reader template meanwhile.
- A fixture generator (decision A below).
- Images, files, tags, comments: the sandbox has no files and blocks file fields.

Anti-goals:
- Filler content. Each news item and posting reads as written on purpose; nothing repeats with a counter in it.
- Real companies, people or brands. The employer and everyone named are invented.
- A table that differs between the three Contao versions, or rules in the translation layer for it.

## Approaches

The tables have one sensible home: the sandbox bundle, next to `tl_sandbox_state`. The choice was how the sample content
is written.

- **A. Hand-written YAML** *(chosen by the user)*: `fixtures/default/jobs.yaml` and a rewritten
  `fixtures/default/news.yaml`, loaded by the existing fixture loader. Long, but every entry is deliberate, and the data
  covers the filter edge cases on purpose.
- B. A generator script expanding compact source data into YAML. Less typing, grows easily, but reads templated (against
  "not too generic") and is one more tool to maintain.

## Design

### The setting *(proposal, accepted with the playback)*

All sample content belongs to one invented employer: a mid-sized software company that builds booking and ticketing
software for cultural venues (theatres, museums, festivals). The newsroom is its news, the job board its openings. The
events list keeps its own data. The company name is invented and must not be a well-known brand.

### Tables (sandbox bundle, `bundle/contao/dca/`)

`tl_sandbox_job_archive` — the departments. Fields: `id`, `tstamp`, `title`. `ctable: ['tl_sandbox_job']`. Five records:
Engineering, Product & Design, Sales & Marketing, Operations, Customer Success.

`tl_sandbox_job` — the postings. `ptable: 'tl_sandbox_job_archive'`, `ctable: ['tl_content']`. Fields (Contao 5.7
conventions, the same on every version):

| Field | Kind | Used by |
|---|---|---|
| `id`, `pid`, `tstamp` | standard | `pid` → department; archive and relation filters |
| `title`, `alias` | text; alias unique | reader auto-item |
| `employmentType` | select, one of `full_time`, `part_time`, `contract`, `internship`, `working_student`, with labels | select field filter |
| `location` | text (a city) | field-value choice filter |
| `remote` | checkbox | checkbox filter |
| `salaryMin`, `salaryMax` | integer, EUR per year, 0 = not stated | shown in the template only |
| `vacancies` | integer, open positions | fixed comparison filter |
| `date` | date, the posting date | date range filter, sorting |
| `teaser` | rich text | list and reader |
| `published`, `start`, `stop` | standard publication fields | published filter |

A model class for each table (registered in `$GLOBALS['TL_MODELS']`), labels in `bundle/contao/languages/en/`.

Both tables join `flare_sandbox.synced_tables`, get fixture aliases (`job_archive`, `job`) in `FixtureReader::ALIASES`,
and are edited in one new backend module on the lead (module key added to `BlockingRules::LEAD_MODULES`): departments →
postings → content elements. On the lead, content elements of a posting can be created, edited, sorted and deleted;
`tl_content` needs its parent table set for that module the way Contao's news bundle does it for news, on every
version. The followers show all three levels read-only, as for every other synced table.

### Job postings: data (`fixtures/default/jobs.yaml`)

- 20 visible postings spread over the five departments (Engineering the largest), posting dates over the last months,
  a mix of employment types, about six cities with some appearing in several departments, some remote.
- Plus edge cases that must **not** show on the list: one with `vacancies: 0` (filled), one whose `start` lies in the
  future, one whose `stop` lies in the past, one unpublished. Visible stays exactly 20.
- Each posting has a 1–2 sentence teaser and 3–4 content elements as children: headline + text sections such as
  "What you will do", "What you bring", "What we offer", and a closing text with how to apply (no forms, no files).
  Text differs per posting; shared phrasing about the company may repeat in "What we offer".

### Job postings: lists, pages, filters (`fixtures/default/jobs.yaml`, `pages.yaml`)

List **Jobs** (`flare_generic_dc`, `dc: tl_sandbox_job`, parent: `pid` → `tl_sandbox_job_archive`, auto-item `alias`,
newest posting date first). Page **Jobs** (`/jobs`) with a list view, 4 per page. Filters:

| Filter element | Configuration |
|---|---|
| `flare_published` | `published`, `start`, `stop` |
| `flare_archive` | choice control, all five departments, empty option |
| `flare_dcaSelectField` | `employmentType`, choice control |
| `flare_fieldValueChoice` | `location`, choice control |
| `flare_bool` | `remote`, checkbox control ("Remote possible") |
| `flare_dateRange` | `date`, date range control |
| `flare_search_keywords` | `title`, `teaser` |
| `flare_equation_simple` | fixed: `vacancies` greater than `0` |

List **Engineering jobs** (same table and parent) with `flare_published` and `flare_relation_belongsTo` restricted to
the Engineering department; page **Engineering jobs** with a list view, 4 per page. The relation filter has no control,
so it gets its own small list.

Hidden page **Job** (reader) with a reader element for the Jobs list; both lists link their entries to it. The reader
uses a sandbox template that shows title, department, type, location, remote, salary, posting date, teaser and the
posting's content elements through `flare_content(entry)`, with FLARE's back button.

### News (`fixtures/default/news.yaml`)

- Three archives: **Company**, **Product**, **Community**.
- At least 25 visible news over roughly two years up to now, each with a specific headline and a 2–3 sentence teaser
  (releases, customer go-lives, a conference talk, an office move, a security advisory, an accessibility audit, a
  partnership, ...). About five are `featured`. Plus the existing item that starts in 2100 (stays invisible).
- The news list shows 5 per page. Its filters: `flare_published`, `flare_archive` (now three archives),
  `flare_search_keywords` (as now), plus `flare_dateRange` on `date` and `flare_bool` on `featured`
  ("Featured only").
- The home page text describes the new set.

### Events

The events list keeps `flare_time_window` and gains `flare_published` (`published`, `start`, `stop`).

### Coverage

| Filter element | Lists |
|---|---|
| `flare_published` | News, Events, Jobs, Engineering jobs |
| `flare_archive` | News, Jobs |
| `flare_search_keywords` | News, Jobs |
| `flare_dateRange` | News, Jobs |
| `flare_bool` | News, Jobs |
| `flare_dcaSelectField` | Jobs |
| `flare_fieldValueChoice` | Jobs |
| `flare_equation_simple` | Jobs |
| `flare_relation_belongsTo` | Engineering jobs |
| `flare_time_window` | Events |

### Around it

- Homepage navigation tiles: `tl_sandbox_job` gets a briefcase icon (`Navigation/NavigationTiles`, icon partial).
- `bin/reset` page checks: the news list (newest headline), a news reader, the jobs list (newest posting), a job reader
  showing a content element's text, the Engineering jobs list, `/_sandbox/list-pages` naming `/jobs`. The checks for
  the old news headlines go.
- README: the synced tables, the lead's modules, and the fixture example mention the job tables.
- No backend inspector issue on any sample filter (every filter of every list shows clean in the lead's backend).

## Constraints

- Nothing in FLARE's `src/` changes; all code is in `dev/sandbox/`.
- All three instances load the fixtures without per-version overrides for the new tables; `make reset` passes, including
  its follower comparison.
- Times stay within the signed 32-bit `time` columns (as the existing future news item does).
- `make reset` wipes the instances' content: run it only after asking the user.
- No `Co-Authored-By` trailer; commits by path; no push unless asked.

## Left to the builder

- The company name, the people, cities and all copy, within the anti-goals.
- Exact posting and news dates, which postings are remote, salary figures.
- How the reader element picks the sandbox template (the element's template setting, or a `ReaderRenderEvent`
  listener keyed on the list's table if Twig template variants are not offered on 4.13); it must render on all three.
- Exact page aliases and the order of the new pages in the page tree.
