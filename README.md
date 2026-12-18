# Flare sandbox

Three local Contao instances (4.13, 5.3, 5.7) with the working copy of the Flare bundle, rebuilt from YAML fixtures
and mirrored from one lead backend, compared side by side in a dashboard. Lives on the orphan branch `sandbox/main`,
checked out at `dev/sandbox/` of the bundle repository. Design:
[superpowers/specs/2026-12-16-sandboxes-design.md](superpowers/specs/2026-12-16-sandboxes-design.md).

How it works in short: a Compose stack (Traefik, MariaDB, one FrankenPHP container per Contao version, a static
dashboard). A dev-only Symfony bundle (`bundle/`, installed in every instance) reads the YAML fixtures into neutral
records (Contao 5.7 column names and value formats), translates them to each instance's schema and writes them in one
transaction. Every backend save on the lead pushes a full snapshot of the synced tables to the followers.

## Requirements

Docker with Compose v2, `make` and `git`. Nothing else: every PHP, Composer, Node and curl call runs in a container.
Primary platforms are WSL2 and Linux. The containers run as your user (`id -u`/`id -g`, set by the Makefile and the
`bin/` scripts; export `HOST_UID`/`HOST_GID` to override). The first `reset` runs `composer update` in each instance and
needs network.

## Manual setup

From the bundle's root:

```sh
git worktree add dev/sandbox sandbox/main        # or: git worktree add -b sandbox/main dev/sandbox origin/sandbox/main
echo '/dev/sandbox/' >> .git/info/exclude
make -f dev/sandbox/integration/sandbox.mk sandbox up
make -f dev/sandbox/integration/sandbox.mk sandbox reset
```

Until the entry point moves into the bundle's `Makefile` (see [integration/README.md](integration/README.md)) every
subcommand runs as `make -f dev/sandbox/integration/sandbox.mk sandbox <cmd>` from the bundle's root. Inside
`dev/sandbox/` the same commands except `setup` and `remove` are plain targets: `make up`, `make reset`, ...

| Command | Does |
|---|---|
| `setup` | Creates the worktree (once the entry point is in the bundle's `Makefile`; do it by hand above until then) |
| `up` | Builds the images, starts the stack, writes `dashboard/config.json` from `.env` |
| `reset` | Rebuilds every instance: fresh database, Composer, `contao:migrate`, admin user, fixtures, checks, sync; fails if a follower's synced tables differ (without `tstamp`) after the sync from what the fixture load wrote |
| `migrate` | `contao:migrate` on every instance, then a forced sync from the lead (after the bundle's DCA changed) |
| `export` | Writes the lead's synced tables to `fixtures/custom/export/` (see below) |
| `down` | Stops the stack; databases and volumes are kept |
| `remove` | Stops the stack (`down`), then removes the worktree (`git worktree remove`; refuses if it has untracked or modified files). Databases and volumes stay: for a full cleanup run `docker compose down -v` in `dev/sandbox/` before `remove` |
| `test` | `dev/sandbox/` only: the sandbox bundle's PHPUnit tests (PHP 8.2) and the dashboard's `node --test` |

An unknown subcommand, or a missing worktree, prints the usage. In `dev/sandbox/`,
`docker compose exec <instance> php vendor/bin/contao-console sandbox:sync --status` shows an instance's sync
state: generation, last error, warnings, and on the lead every follower. The sandbox bundle's console commands
are `sandbox:load`, `sandbox:export` and `sandbox:sync`.

## URLs and login

All on `SANDBOX_PORT` (default `8090`, in `.env`), published on `127.0.0.1` only:

| URL | What |
|---|---|
| `http://flare-sandbox.localhost:8090` | The dashboard |
| `http://contao413.flare-sandbox.localhost:8090` | Contao 4.13 (PHP 8.2) |
| `http://contao53.flare-sandbox.localhost:8090` | Contao 5.3 (PHP 8.3) |
| `http://contao57.flare-sandbox.localhost:8090` | Contao 5.7 (PHP 8.4), the lead |

Backend at `/contao` on any instance: `admin` / `flare-sandbox`. Every backend is logged in as `admin` by itself
(`bundle/src/Backend/AutoLoginListener.php`; logging out logs straight back in); `SANDBOX_AUTO_LOGIN` in `.env` names
the user, empty turns it off. The instances run with `APP_ENV=dev` (no page cache, the debug toolbar shows in the
previews). Browsers resolve `*.localhost` to loopback; no hosts entries needed.

## The dashboard

Two views, switched in the header (dark only):

- **Backend**: the lead's backend in a frame. Editing and saving here is the way to change data. The header's back,
  forward, reload and home buttons navigate the frame: back and forward step through the backend pages opened in it
  (the dashboard keeps that history itself, `dashboard/frame-history.js`; the browser's buttons would step through
  the previews, too), home opens `/contao`.
- **Previews**: the three frontends side by side, by default a third of the width each, but at least 390 px
  (`equal`; the view scrolls sideways below that); the width select also offers fixed widths of 390, 360, 414 and
  768 px. Switching to the view reloads all three fresh.

The path field, its buttons and the width select show in the Previews view only. The path field navigates all previews
at once; so does a click in any one of them, and scrolling one scrolls the others (by ratio). The buttons left of it
work on all previews together: back and forward step through the shared paths, reload reloads all three, home opens
`/`.

The path field suggests the list pages (the lead's `/_sandbox/list-pages`, see below; loaded at start and on every
opening): focusing or clicking it opens all of them, typing filters by page title, path, list title or type label
(no match closes the list, Enter then goes to the typed path), ↑/↓ highlight, Enter or a click goes to the page, Esc
closes and restores the path. When the lead does not answer, the field works as a plain path field (one console
warning). Paths show decoded (`/news?fl1[q]=two`, `dashboard/address.js`), except for escapes whose character would
change the URL's meaning (`%26`, `%3D`, `%2B`, `%23`, `%3F`, `%2F`, `%25`, spaces); submitting the field unchanged
goes to the exact path the previews reported.

Each preview has a badge for its sync state against the lead and a reload button:

| Badge | Meaning |
|---|---|
| `ok` | At the lead's sync generation |
| `warnings` | At the generation, but the last apply was lossy for some records (count shown; hover for the rest) |
| `stale` | Behind the lead; the dashboard reloads it up to 3 times, 1 s apart, before it shows it |
| `error` | The last apply failed; the instance keeps its previous rows (hover for the message) |
| `no report` | The frame has not reported yet: the page is still loading, or it has no frame script (not a frontend HTML page, or an error before Contao's routing, e.g. Symfony's "No route found"; the dashboard pings every page after it loaded) |

Every instance answers `GET /_sandbox/list-pages` with the pages that show a FLARE list view, as JSON
(`{"pages": [{"title", "path", "lists": [{"title", "type", "typeLabel", "table", "missing"}]}]}`, readable by the
dashboard's origin; 500 with `{"error"}` when the pages cannot be read). A page counts when it is a regular page
(hidden from the navigation or not), it and its root are published and within their start/stop times, and it has a
published article (within its times) with a visible `flare_listview` element (within its times); an element nested
in other elements counts when every one of them is visible. A list view whose list no longer exists is kept as a
missing list. Pages come in the order of the page tree, their lists in the order they are rendered; the paths are
Contao's own (language prefix and URL suffix included).

A push that failed is not retried by itself: an instance stuck on `stale` or `error` (e.g. it was down, or not yet
migrated) catches up with `make migrate` (migrates every instance, then pushes the lead's tables), or with
`docker compose exec contao57 php vendor/bin/contao-console sandbox:sync --force` (the next save on the lead also
pushes).

A red HTTP status code appears next to the badge from 400 up (it is display only, not a status of its own). The frame
script (`bundle/public/frame.js`) that does the reporting is injected into the frontend's HTML pages by the sandbox
bundle, the backend frame script (`bundle/public/backend-frame.js`, page reports, navigation and reload, through
Turbo on 5.x) into the backend's; redirects and non-HTML responses stay untouched.

## The backends

The lead keeps only the modules that edit synced content (Pages, Articles, News, Calendar, Job postings, Flare, plus
Maintenance, Log, Undo and the user's own account) and cannot use file fields (images, downloads, galleries, players,
...) in synced tables: there are no files in the sandbox. Every other instance is read-only: its backend shows the data
but offers no way to create, edit, copy, sort or delete it. A banner on each backend says which one it is. Template
Studio is off. Rules: `bundle/src/Backend/BlockingRules.php`.

## Fixtures (YAML)

`fixtures/default/*.yaml` (tracked) describe the content; `fixtures/custom/` (ignored) is yours, merged on top. Every
`.yaml`/`.yml` file below either directory is read, in this order: `default/`, then `custom/export/` (see Export), then
the rest of `custom/` in path order. The tables of the file
are `tl_*` names, each a map of record name (free text, unique per table) to columns. Columns are Contao 5.7's, with
5.7's value formats (booleans as `true`, serialized arrays as YAML lists/maps, ...); `reset` loads exactly what the
files say. An unknown column or `_` key is an error naming file, record and key, so stale YAML after a column rename
stops the load instead of loading the rest.

The synced tables are exactly `tl_page`, `tl_article`, `tl_content`, `tl_news_archive`, `tl_news`, `tl_calendar`,
`tl_calendar_events`, `tl_sandbox_job_archive`, `tl_sandbox_job`, `tl_flare_list` and `tl_flare_filter`. `tl_theme`,
`tl_layout` and `tl_module` can be written in fixtures but are not synced: each instance loads them itself and the
backends do not offer them.

```yaml
tl_theme:
  sandbox: {name: Flare sandbox, author: Flare sandbox}
tl_layout:
  main:
    pid: '@theme:sandbox'
    name: Main column
    rows: 1rw
    cols: 1cl
    template: fe_page
    modules: [{mod: '0', col: main, enable: '1'}]   # module "0" is the article output

tl_page:
  root:
    type: root
    title: Flare sandbox
    alias: flare-sandbox
    language: en
    fallback: true
    urlSuffix: ''
    includeLayout: true
    layout: '@layout:main'
    published: true
    sorting: 128
  news:
    {pid: '@page:root', type: regular, title: News, alias: news, published: true, sorting: 256}
tl_article:
  news:
    {pid: '@page:news', title: News, alias: news, inColumn: main, author: 1, published: true, sorting: 128}
tl_content:
  intro:   # ptable follows from the reference in pid
    {pid: '@article:news', type: text, text: '<p>Hello</p>', sorting: 128}
tl_news_archive:
  default: {title: News, jumpTo: '@page:news'}
tl_news:
  first:
    {pid: '@news_archive:default', author: 1, headline: First, alias: first, date: 1788220800,
     time: 1788220800, published: true}
tl_calendar:
  default: {title: Events, jumpTo: '@page:news'}
tl_calendar_events:
  today:
    {pid: '@calendar:default', author: 1, title: Today, alias: today, startDate: 1577836800,
     startTime: 1577836800, published: true}
tl_flare_list:
  news:
    {title: News, type: flare_news, dc: tl_news, fieldAutoItem: alias, jumpToReader: '@page:news',
     published: true}
tl_flare_filter:
  published:
    {pid: '@list:news', title: Published, type: flare_published, elm_fieldPublished: published,
     published: true, sorting: 128}
```

(The real examples are in [fixtures/default/](fixtures/default/): one file per topic.)

The sample content belongs to Curtainwell, a made-up company that builds ticketing software for venues:

- **Newsroom** (`news.yaml`, lists and filters in `flare.yaml`): 25 visible news in three archives (Company, Product,
  Community), 5 per page and newest first, five of them featured, plus one that starts in 2100 and never shows. Each
  news has a body of content elements (text, lists, tables). Filters: published, archive, keyword search, date range,
  featured only.
- **Job board** (`jobs.yaml`): the sandbox's own tables `tl_sandbox_job_archive` (five departments) and
  `tl_sandbox_job` (postings with a teaser; their body is content elements, children of the posting like an article's),
  edited under Job postings on the lead. The list `Jobs` (FLARE's generic list type) shows 20 postings, 4 per page;
  four more are hidden on purpose (filled, not yet started, stopped, unpublished). Filters: published, department
  (archive), employment type (select field), location (field value choice), remote (checkbox), posted (date range),
  keyword search, and a fixed "open positions > 0" comparison. The list `Engineering jobs` has only two filters:
  published and the relation filter, which keeps the Engineering department.
- **Readers**: FLARE's default reader template does not render an entry's content elements, so the job reader
  (`/job/<alias>`) and the news reader (`/news-reader/<alias>`) use the sandbox templates `sandbox_job.html.twig` and
  `sandbox_news.html.twig` in `bundle/contao/templates/content_element/flare_reader/` (facts, teaser, content
  elements through `flare_content(entry)`), picked by the list's table in
  `bundle/src/Reader/SandboxReaderTemplateListener.php`. Contao 5 also offers them as template choices for any reader
  element; they fit only their own table.
- **Events** (`events.yaml`): four events, a published and a time window filter.

Together the lists use every filter element that ships with FLARE itself (the Codefog Tags integration's two are not
installed); `bundle/tests/Fixture/DefaultFixturesTest.php` checks that, the counts and the hidden cases.

The default layout (`fixtures/default/theme.yaml`) loads none of Contao's framework files (`layout.css`,
`responsive.css`); its head tags link the sandbox stylesheet `bundle/public/theme.css` instead: a light reset, the system
sans font, `color-scheme: dark light` and padding around the page, so the previews do not show text clenched to the
frame's edges. The instances send the bundle's assets with `Cache-Control: no-cache`, so an edit shows on the next
reload.

The demo homepage (`fixtures/default/pages.yaml`, `home-navigation`) holds a **Sandbox navigation** element (type
`flare_sandbox_navigation`, offered in the backend under "Miscellaneous"): a tile for every page that shows a FLARE
list view (the pages of `/_sandbox/list-pages`, see the dashboard), with the page title, its lists and their count,
linking to the page. Its styles are `bundle/public/navigation.css`.

- **References**: a string `@alias:name` anywhere in a record, also inside lists and maps (a filter's
  `elm_whitelistParents: ['@news_archive:company']`), becomes that record's id. Aliases: `page`, `article`, `content`,
  `news_archive`, `news`, `calendar`, `event`, `job_archive`, `job`, `list`, `filter`, `theme`, `layout`, `module`. An
  unknown alias or name is an error. A `tl_content` record whose `pid` is a reference gets its `ptable` from it, unless
  given.
- **`_id: 7`**: pins the record's id. Records without it get the table's highest pinned id plus 1, 2, ... in load order,
  so ids are stable between resets. Needed for raw ids that no reference can reach.
- **`_versions`**: per Contao version (`major.minor`) columns written over the record after translation, in that
  version's own column names: `_versions: {'4.13': {someColumn: value}}`. Only for the tables that are not synced
  (`tl_theme`, `tl_layout`, `tl_module`): a synced table is replaced on every instance by the lead's data, which would
  wipe the override, so `_versions` on one is an error (put a per-version difference into the rules classes in
  `bundle/src/Translation/Rules/` instead). The keys must be versions that have rules (`'4.13'`, `'5.3'`, `'5.7'`);
  quote them, an unknown, mistyped or non-string key is an error.
- **`_delete: true`**: removes the record (as merged so far), e.g. a custom file dropping a default record. Any other
  value than a boolean is an error.
- **Merge rules**: a record with the same table and name in a later file is merged into the earlier: its columns win
  column by column, `_versions` merge per version and column, `_id` is kept unless given again. Files are read in the
  order above: defaults, the export, the other custom files.
- **Root pages**: `dns` is always written `''`.
- **Lossy translation** (a value the target version cannot hold, e.g. `searchIndexer` before 5.6) is a warning per
  record, printed by `sandbox:load` and shown as `warnings` in the dashboard; an unconvertible value is an error.
- **Flare's migration markers** (`legacyBackfilled`, `calendarLimitRetired`, `calendarColumnsFilled`) are written `'1'`
  when the column exists and never exported: a second `contao:migrate` after `reset` has nothing to do.

### Export

`make ... sandbox export` writes the lead's synced tables to `fixtures/custom/export/` (one file per table), replacing
that directory whole: ids are kept (`_id`), so ids inside serialized values stay valid, and records are named as the
fixtures name them (default, an earlier export and custom, read as the last reset loaded them, matched by id; any other
record by its alias, else `<alias>-<id>`), so a custom file that extends `tl_page: {root: ...}` still merges into the
exported record. Layouts, themes and modules are written as references to the names the fixtures give them. The export
is written to a hidden directory first and swapped in whole, so a failed export keeps the previous one. `tstamp` is not
exported: the load stamps every record with its time. While `fixtures/custom/export/` has YAML files in it, it replaces
`fixtures/default/` for the synced tables only (the other files of `default/` still apply, and so do the other files of
`custom/`, loaded after the export and so on top of it); `reset` prints `fixtures/custom/export is in use`. Delete the
directory to go back.

## Adding a version, dropping one

Adding Contao 6.x (call it `contao60`):

1. `instances/contao60/`: copy another instance's `composer.json` (change the name, `php`, the `5.7.*` constraints),
   `config/config.yaml` and `.env.local.dist` (rename the instance in its `APP_SECRET`). Everything else in the folder
   is generated and ignored.
2. `.env`: add `contao60` to `SANDBOX_INSTANCES` and `PHP_VERSION_CONTAO60`.
3. `compose.yaml`: copy a `contao57` service block, rename it (environment, volumes, build args) and add its
   `contao60-vendor` and `contao60-var` volumes.
4. `docker/db/init.sql`: `CREATE DATABASE IF NOT EXISTS contao60 ...` (runs only on a fresh database volume; `reset`
   recreates the database itself).
5. `proxy/dynamic.yaml`: a router (host `contao60.flare-sandbox.localhost`, middleware `frameable`) and a service.
6. `bundle/src/Translation/Rules/Contao60.php` implementing `VersionRules` (`versionKey()` = `'6.0'`, `rules()` = the
   differences from the neutral 5.7 form: `RenameColumn`, `AbsentColumn`, `ConvertValue`), registered in `RulesCatalog`
   (and add a test in `bundle/tests/Translation/Rules/`). Existing YAML never needs converting.
7. `make up`, `make reset`. The dashboard picks the instance up from `.env` (`bin/dashboard-config`).

Dropping a version is the reverse: remove those places and the rules class. Its Docker volumes stay until you
remove them (`docker volume rm`).

## Known limits

- No files: the lead cannot use file fields in synced tables; fixtures cannot reference files; `tl_files` is not synced.
- No integrations: Flare's optional ones (Codefog Tags, Terminal42 ChangeLanguage) are not installed.
- References inside serialized layout modules are not resolved (`tl_layout.modules` takes literal module ids; the
  fixtures use only `0`, the article output).
- Only the window's scroll is relayed between previews, not inner scroll containers. A relayed navigation that no
  preview reports back within 5 s expires.
- Previews run in `APP_ENV=dev`: no page cache, and the debug toolbar is part of every page.
- Tested in a Chromium-based browser only; Firefox is untested.

## Backend login inside the dashboard frame

Spike result: the dashboard (`flare-sandbox.localhost`) frames the lead's backend (`contao57.flare-sandbox.localhost`).
The `frameable` middleware (drops `X-Frame-Options` and `Content-Security-Policy` on instance routes) lets the login
page render in the frame, and logging in inside it works: the instances are same-site subdomains, so the default
`SameSite=Lax` session cookies suffice. No fix needed, no `cookie_samesite` change in the instances' `config.yaml`.
Tested in a Chromium-based browser (fresh profile); Firefox is untested.
