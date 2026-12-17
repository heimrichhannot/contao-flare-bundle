# Design: Flare sandboxes — one configuration, every Contao version side by side

Status: full design, approved by the user 2026-12-16; decisions marked as the user's were made in the brainstorming conversation, the rest
are marked *(my call)*.

## Intent

Flare supports Contao 4.13 and 5.x (later 6.x, once 4.13 is dropped), and its configuration must stay compatible
across those versions. Today, checking a change on every version means setting up and clicking through each install by
hand. The user wants local Contao installs for 4.13, 5.3 and 5.7 that always hold the same Flare configuration (lists,
filters, list view and reader elements, and the pages and records they show), so that one change in one backend can
be checked on all versions at once, side by side. The installs must be reproducible from files, so every developer
gets the same starting state and can add their own.

## Goals, non-goals, anti-goals

- **Goals**
  - Three Contao instances (4.13, 5.3, 5.7) with Flare installed by Composer from the developer's working copy, each
    at `contao{413,53,57}.flare-sandbox.localhost:<port>` (user).
  - `make sandbox reset` (the conversation's `reset-sandboxes`) rebuilds all instances from YAML files: pages,
    layouts, articles, content elements, news, events, Flare lists and filters, whatever entities (user). Bundled default YAML plus a gitignored folder for a
    developer's own YAML (user).
  - One lead instance whose backend is used for editing; every save there reaches the other instances (user).
  - `make sandbox export` writes the lead's state as YAML, so work survives a reset (user).
  - A dashboard at `flare-sandbox.localhost:<port>` that switches between the lead's backend and the three frontends
    side by side at phone width, kept in sync by JavaScript (user).
  - Works on WSL2 and Linux with only Docker (Compose v2), `make` and `git` installed (user: no DDEV). Other operating
    systems are optional (user).
  - Adding 6.x and dropping 4.13 later is adding or removing one instance folder plus its translation rules.
- **Non-goals**
  - Automated cross-version tests or screenshot diffs; this is a manual tool.
  - Syncing files (`tl_files`, images), users, themes, layouts, frontend modules or forms between instances.
  - Two-way sync, or editing in the non-lead backends.
  - Production-like setup (HTTPS, caching, mail).
  - Anything in the bundle's `src/` written for the sandbox; for now, any change to the bundle's branches at all
    (user).
  - Flare's optional integrations (Codefog Tags, Terminal42 ChangeLanguage) in the first version (user); adding them
    later means a Composer dependency per instance, their tables in the synced set, and fixtures.
- **Anti-goals** (a failure even if it technically works)
  - A preview that silently shows stale or partially synced data, so that a sync problem looks like a Contao version
    difference.
  - YAML that is silently loaded only in part: a key the loader does not know is skipped instead of reported.
  - Requiring anything beyond Docker, `make` and `git` on the host.

## Constraints

- Contao core tables differ between 4.13 and 5.x (columns, types, collations, value formats), and 5.x migrations
  rewrite 4.13 data. So every instance has its own database, and anything written into an instance passes a
  version-aware translation layer (user).
- Flare's own tables are defined by Flare's DCA and identical on every version, but they still go through the same
  layer: one path into every database.
- PHP per instance differs: 5.7 does not run on PHP 8.2 (the bundle's CI matrix excludes 8.2 for 5.7). So each instance
  is its own PHP container.
- Contao's backend refuses to be framed by another origin (`X-Frame-Options`, via nelmio's clickjacking listener).
- Flare's filter forms submit with GET (`Form/Factory/FormHarnessFactory`), so a frontend state is fully described by
  its URL.
- The sandbox lives on its own branch while the bundle's tables keep changing (e.g. the `elm_*` renames). The bundled
  YAML can fall behind the bundle; that must fail loudly, never silently.

## Approaches

Decided by the user, in this order:

1. **Lead instance vs. edit-anywhere vs. YAML-only editing.** The user chose one lead instance; the others mirror it.
2. **Starting state from YAML**, translated into each instance's database on reset; a reset wipes everything; an
   export from the lead keeps work (user).
3. **Sync trigger: on every save vs. on demand.** The user chose on every save.
4. **How the sync is built:**
   - A. Direct SQL copy between databases with a per-version column map: fast, but a second translation path beside
     the YAML loader, and value conversions in SQL are painful. Rejected.
   - B. Record-by-record through the shared translation layer, hooked into every Contao write path (save, delete,
     copy, drag-sort, toggle, undo, edit-multiple): one translator, but one missed write path desyncs silently.
     Rejected.
   - **C. Full replacement through the shared translation layer** (chosen by the user): after any lead backend request
     that changed a synced table, the lead exports the synced tables in the neutral form and each follower replaces
     its copy through its own loader. Deletions and re-sorting come free; export-to-file is the same export.
5. **What has no translation layer is blocked** in the backends instead of translated (user's addition): the lead's
   backend only offers what syncs.
6. **Packaging: orphan branch** checked out like `docs/` (user), not a folder on the bundle's branches.
7. **Export: full snapshot vs. a diff against the bundled YAML with delete markers.** The user chose the snapshot:
   simple and exact, at the price of hiding bundled updates while an export exists.

## Design

### Layout and branch

- Orphan branch `sandbox/main`, checked out as a git worktree at `dev/sandbox/` *(path my call; the user confirmed
  `dev/sandbox/` for the YAML)*.
- **Nothing on the bundle's branches changes for now** (user): no change to `v0.2`, no branch from it, no PR. The
  bundle-side additions are first kept and tried on `sandbox/main`, to be moved into the bundle later in a separate
  step the user starts:
  - `integration/sandbox.mk`: one target `sandbox` with subcommands (user), using the bundle Makefile's
    `$(filter-out $@,$(MAKECMDGOALS))` + `%:` pattern: `make sandbox setup` / `remove` (worktree, modelled on
    `docs-setup` / `docs-remove`), `make sandbox up` / `down` / `migrate`, and `reset` / `export` for what the
    conversation called `reset-sandboxes` / `export-sandboxes` *(folding those two in my call, for one scheme)*.
    Everything but `setup`/`remove` delegates to `make -C dev/sandbox <subcommand>`; an unknown subcommand or a
    missing worktree prints the usage. Written so that it can later be pasted into the bundle's `Makefile` unchanged
    (pasted rather than included, so `make sandbox setup` works on a fresh clone without the worktree).
  - `integration/README.md`: what moves into the bundle later — the `sandbox` target, `/dev/sandbox/` for the bundle's
    `.gitignore`, and the short `AGENTS.md` note (text ready to paste).
  - Until then *(my call)*: the worktree is set up by hand (`git worktree add dev/sandbox sandbox/main`, and
    `/dev/sandbox/` in the local `.git/info/exclude`, as the README says), and the commands run from the bundle's root
    as `make -f dev/sandbox/integration/sandbox.mk sandbox <subcommand>` — the same targets the bundle will offer as
    `make sandbox <subcommand>`.
- On `sandbox/main` *(structure my call)*:

  ```
  compose.yaml, .env (port, lead, PHP versions), Makefile
  integration/            sandbox.mk + README.md: the bundle-side additions, kept here until moved into the bundle
  superpowers/            this design and its plan
  proxy/                  Traefik static + dynamic config (file provider)
  dashboard/              index.html + plain JS, no build step
  instances/contao413/    composer.json (contao/managed-edition 4.13.*), config/
  instances/contao53/     … 5.3.*
  instances/contao57/     … 5.7.*
  bundle/                 the dev-only SandboxBundle (loader, translator, exporter, sync, blocking, frame script)
  fixtures/default/       bundled YAML (committed)
  fixtures/custom/        a developer's own YAML (gitignored; also the export target)
  ```

### Services

- **proxy**: Traefik (user), with the file provider, so routes are static config and Traefik needs no Docker socket
  *(my call)*. The only published port, `SANDBOX_PORT` in `.env` (default `8090`, bound to 127.0.0.1) *(my call)*.
  Routes by `Host`: `flare-sandbox.localhost` → dashboard, `contao413.flare-sandbox.localhost` → instance, and so on.
  A headers middleware on the instance routes removes `X-Frame-Options` and `Content-Security-Policy` (Traefik can
  only drop a header whole, not edit `frame-ancestors`; acceptable locally) so the dashboard can frame them. Browsers resolve `*.localhost` to loopback without hosts entries, also a Windows browser reaching
  WSL2.
- **db**: one MariaDB 10.11 server *(version my call)*, one database per instance (user), data in a named volume.
- **contao413 / contao53 / contao57**: one FrankenPHP container each (user), official `dunglas/frankenphp` images
  for PHP 8.2 / 8.3 / 8.4 *(versions my call: spreads PHP coverage; all within what each Contao version and the bundle
  require)*, serving the instance's `public/`.
  The bundle's working copy is mounted read-only and required through a Composer path repository with
  `symlink: true`; `bundle/` likewise. `vendor/` and `var/` live in per-instance volumes. Environment `dev` by
  default.
- **dashboard**: static files in a small web server container behind Traefik (Traefik serves no files)
  *(server builder's call)*.

### Reset (`make sandbox reset`)

1. Drop and recreate the three databases; clear `var/`.
2. `composer install` per instance (update when its `composer.json` or the bundle's `composer.json` changed).
3. `contao:migrate --no-interaction` per instance (schema from DCA, including Flare's migrations).
4. Each instance loads all YAML through its own loader: `fixtures/default/` (for the synced tables replaced by
   `fixtures/custom/export/` when present, see Export), then the rest of `fixtures/custom/`.
5. Each instance gets the admin user `admin` / `flare-sandbox` *(my call; local only)*.
6. A smoke check: every instance answers 200 on the fixture's home page and on the list page *(my call)*.

Since every instance loads the same YAML deterministically, ids match across instances from the start.

### YAML format and the translation layer

- One format for every version. Files hold records per table; each record has a symbolic name; references between
  records use names (`pid: list:news`, `jumpTo: page:reader`), which the loader resolves to ids. Load order across
  files is deterministic (files sorted by path; default before custom); a custom record may extend or override a
  default one by name *(merge rules builder's call, must be documented in the branch's README)*.
- **Neutral form** = the columns as Contao 5.7 names them, fixed as the baseline: when 6.x is added, rules translate
  up to it; when 4.13 is dropped, its rules are deleted; YAML files never need converting *(my call, builder
  check)*. Per table and version, the translator
  holds rules: column renamed, column absent (dropped, with a note), value conversion (format changes), and per-record
  version overrides in the YAML for anything a rule cannot express. Types and collations are handled by writing PHP
  values through DBAL with the target schema's column types.
- **Unknown keys are errors**: a column neither the target schema nor a rule knows stops the load, naming file,
  record and key. Applies equally when the bundle renamed a Flare column and the YAML is stale.
- Values not given take the column's DCA/schema default.
- Root pages: `dns` is always written empty, so a root page serves every instance's host *(my call)*.
- **Lossy translation is visible** *(my call, builder check)*: dropping a non-default value because the target lacks
  the column, or replacing a value the target cannot hold, is a warning recorded per record and shown on the
  dashboard (on reset: printed by `make`). A value no rule can convert fails the load or the apply.
- **Flare's migration markers** (`legacyBackfilled`, `calendarLimitRetired`, `calendarColumnsFilled`, and any later
  ones): loaded rows get the "already migrated" value, so a second `contao:migrate` after a reset changes nothing
  — a smoke check asserts it *(my call, builder check)*. Testing Flare's own migrations from v0.1 data is not a goal.

### Sync (lead → followers)

- **Synced tables** *(set my call, from the conversation)*: `tl_page`, `tl_article`, `tl_content`, `tl_news_archive`,
  `tl_news`, `tl_calendar`, `tl_calendar_events`, `tl_flare_list`, `tl_flare_filter`. Themes, layouts, frontend
  modules, forms, files and users come from YAML only.
- **Lead**: `.env` `SANDBOX_LEAD=contao57` (user's lead; the newest version by default *(my call)*).
- **Detection**: after every lead backend request, a cheap fingerprint of the synced tables (e.g. `CHECKSUM TABLE`)
  is compared with the last one; on a change the lead exports all synced tables in the neutral form, ids kept, and
  sends them to each follower *(trigger point and transport builder's call: e.g. `kernel.terminate` and a token-guarded
  internal endpoint on the compose network)*.
- **Apply**: a follower replaces all rows of the synced tables in one transaction through its loader, keeping the
  lead's ids (so id-based URLs match across previews), then clears what caches rows *(builder)*.
- **Generation**: each successful sync carries an increasing generation number, stored by each follower on apply. A
  failed apply leaves the follower's previous state and records the error.
- **Visibility** (anti-goal "silent stale previews"): every instance's frontend reports its generation (and the last
  error, if any) to the dashboard through the frame script; the dashboard flags any preview whose generation differs
  from the lead's or that reports an error.

### Switching the bundle's branch

The instances run the mounted working copy, so a branch switch changes Flare under them. `make sandbox migrate`
runs `contao:migrate` on every instance and then forces one sync from the lead; when that is not enough (e.g. the
YAML no longer matches), `make sandbox reset` *(my call, builder check)*.

### Export (`make sandbox export`)

- A **full snapshot** (user): the lead's synced tables in the neutral form, as YAML into `fixtures/custom/export/`,
  which each export overwrites whole (one file per table, generated names from aliases where available, else
  `<table>-<id>`; only non-default values) *(file layout my call)*.
- While `fixtures/custom/export/` exists, a reset loads it **in place of** the YAML of `fixtures/default/` for the
  synced tables; the default YAML of the other tables (themes, layouts, modules) still loads, and so do the other
  hand-written files in `fixtures/custom/` (user). Consequence, accepted: updates of the bundled YAML for the synced
  tables do not reach a developer until they delete their export; `make sandbox reset` prints a line saying the
  export is in use.
- Moving records into `fixtures/default/` to share them is a manual step.

### Backend blocking

- **Lead**: backend modules and tables without a translation layer are removed or closed (themes, layouts, frontend
  modules, forms, files manager edits, users), so editing them is not possible (user's suggestion). The layouts and
  themes still exist, from YAML.
- **File fields** in the synced tables (images of news, events, content elements) are blocked in the lead too: no
  files are synced, and a file id from the lead means nothing on a follower. The default fixture has no images
  *(my call, builder check)*.
- **Followers**: the backend stays reachable for inspection (e.g. the filter inspector's issue icons can differ per
  version), but every DCA is read-only (`closed`, `notEditable`, `notDeletable`, `notCopyable`, `notSortable`), with a
  banner naming the lead *(my call)*.

### Dashboard

- Two views (user): **Backend** — the lead's `/contao` in a full-size frame; **Previews** — the three frontends side by
  side, each labelled with its version and generation status.
- A third of the width each by default, at least 390 px (phone width), switchable to a few common fixed widths
  *(widths my call)*.
- An address field: entering a path loads it in all previews.
- **Sync**: a small script, injected by `bundle/` into every frontend HTML response, reports path + query and scroll
  position to the dashboard via `postMessage`; the dashboard relays a navigation to the other frames. Any preview
  drives; echoes are suppressed so frames do not loop. Typing is not mirrored before submit *(my call; forms are GET,
  so a submit is a navigation)*.
- Backend login inside the frame relies on all hosts being subdomains of `flare-sandbox.localhost` (same site, so
  `SameSite=Lax` cookies are sent). **To verify first in a spike**; if browsers treat them as cross-site, the fallback
  is rewriting the session cookie to `SameSite=None` (a Contao/Symfony session setting in the dev
  bundle, since Traefik cannot rewrite cookies) *(builder)*.

## Left to the builder

- Image details (extensions, worker mode or not), and how Composer and caches are kept between resets.
- The YAML schema details (record syntax, version-override syntax, custom-over-default merge rules), documented in the
  branch's README with one example per table.
- The concrete translation rules per table and version: found by diffing the 4.13 / 5.3 / 5.7 schemas of the synced
  tables plus the layout/theme tables, starting with a small default fixture (one root page, a list page with a news
  list, a reader page, a few news and events, one Flare list with two filters) and growing it.
- Sync transport and trigger point, within the rules above.
- Tests for the translator (round-trip neutral → each version → neutral) on the sandbox branch.
