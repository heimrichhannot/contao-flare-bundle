# Flare Sandboxes Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Three local Contao instances (4.13, 5.3, 5.7) with the developer's Flare working copy, rebuilt from YAML by
`make sandbox reset` (for now through `integration/sandbox.mk`), mirrored from one lead backend on every save, and compared side by side in a dashboard.

**Architecture:** A Compose stack (Traefik, MariaDB, one FrankenPHP container per Contao version, a static
dashboard) on the orphan branch `sandbox/main`, checked out at `dev/sandbox/`. A dev-only Symfony bundle installed in
every instance owns the one translation path: YAML or a lead export becomes neutral records (Contao 5.7 column
names), which each instance translates to its own schema and writes in one transaction. The lead detects changes after
each backend request and pushes a full snapshot of the synced tables to the followers; a frame script reports each
frontend's path, scroll and sync generation to the dashboard, which relays navigation.

**Tech Stack:** Docker Compose v2, Traefik v3 (file provider), MariaDB 10.11, `dunglas/frankenphp` (PHP 8.2/8.3/8.4),
Contao managed edition 4.13/5.3/5.7, Symfony 5.4–7, Doctrine DBAL 3/4, Symfony Yaml, PHPUnit 9, plain JS (tests with
`node --test` in a `node` container).

**Spec:** `superpowers/specs/2026-12-16-sandboxes-design.md` on `sandbox/main`. Read it first; this plan argues from it.

## Global Constraints

- Host requirements: Docker (Compose v2), `make`, `git` only. Every PHP, Composer, Node or curl call runs in a
  container. Primary platforms WSL2 and Linux.
- Hosts: `flare-sandbox.localhost` (dashboard), `contao413.flare-sandbox.localhost`, `contao53.…`, `contao57.…`, all on
  `SANDBOX_PORT` (default `8090`), published on `127.0.0.1` only, by Traefik alone.
- Instances → PHP: `contao413` → 8.2, `contao53` → 8.3, `contao57` → 8.4; Contao constraints `4.13.*`, `5.3.*`,
  `5.7.*`.
- One MariaDB 10.11 server, one database per instance, named after the instance (`contao413`, …).
- Lead: `SANDBOX_LEAD=contao57` in `.env`; admin login `admin` / `flare-sandbox` on every instance.
- Synced tables (exactly): `tl_page`, `tl_article`, `tl_content`, `tl_news_archive`, `tl_news`, `tl_calendar`,
  `tl_calendar_events`, `tl_flare_list`, `tl_flare_filter`.
- Neutral form = Contao 5.7 column names and value formats, fixed.
- Unknown keys are errors naming file (or source), record and key; lossy translation is a warning per record; an
  unconvertible value is an error.
- Root pages: `dns` always written `''`.
- Flare migration markers `legacyBackfilled`, `calendarLimitRetired`, `calendarColumnsFilled`: written `'1'` when the
  column exists, never exported; a second `contao:migrate` after reset has nothing to do.
- Export target `fixtures/custom/export/`, overwritten whole; while it exists it replaces `fixtures/default/` for the
  synced tables only, and reset prints that it is in use.
- Make: `integration/sandbox.mk` offers `make sandbox {setup,remove,up,down,migrate,reset,export}` (run for now as
  `make -f dev/sandbox/integration/sandbox.mk sandbox <cmd>` from the bundle's root); `dev/sandbox/Makefile` has the
  same subcommands as targets plus `test`. Unknown subcommand or missing worktree → usage.
- Dashboard preview widths: a third each with a 390 px minimum (default), or fixed 390, 360, 414, 768 px.
- **No change to the bundle's branches**: do not modify `v0.2`, create no branch from it, open no PR. The
  bundle-side additions (make target, `.gitignore` line, `AGENTS.md` note) live in `integration/` on `sandbox/main`
  until the user moves them. The spec and this plan live on `sandbox/main` under `superpowers/`.
- Branch: all work on the orphan `sandbox/main` (exists, pushed, checked out at `dev/sandbox/`). Commit
  messages follow the repo (no `Co-Authored-By` trailer); never push without being asked.
- PHP in `bundle/`: `declare(strict_types=1);`, PER style, 120 chars, namespace `HeimrichHannot\FlareSandbox\`, must
  run on PHP 8.2 with Symfony 5.4 and on PHP 8.4 with Symfony 7.

## Review Focus

1. **Overlapping syncs** — two backend saves terminate close together, their snapshots arrive out of order: a follower
   must never apply an older generation over a newer one. Task 8 `testAnOlderGenerationIsIgnored`.
2. **A follower fails to apply** (e.g. unconvertible value): it keeps its previous rows completely (no half-replaced
   tables) and reports the error; the dashboard flags it. Task 8 `testAFailedApplyRollsBackAndRecordsTheError`,
   Task 10 `testAnErrorIsFlagged`.
3. **Stale YAML after a Flare column rename** — the load stops with file, record and key, instead of loading the rest.
   Task 6 `testAnUnknownColumnIsAnErrorNamingFileRecordAndKey` and its smoke step.
4. **Preview echo loops** — a relayed navigation reports back from every frame; frames must settle, not ping-pong,
   also when an instance redirects (e.g. a trailing slash or different suffix). Task 10
   `testARelayedNavigationDoesNotEcho`, `testARedirectedFrameDoesNotDriveTheOthers`.
5. **An export with deleted records and gaps in ids** reloads to the same ids, so raw id references (e.g. archive ids
   inside a filter's serialized config) stay valid. Task 7 `testExplicitIdsSurviveARoundTrip`, round-trip smoke step.

---

### Task 1: The make entry point, kept in `integration/`

**Files (all on `sandbox/main`, in `dev/sandbox/`):**
- Create: `integration/sandbox.mk`, `integration/README.md`, `README.md` (stub: what this is, link to the spec, the
  manual setup), `Makefile` (stub targets that print "not yet implemented"), `.gitignore`
- The bundle's `Makefile`, `.gitignore` and `AGENTS.md` stay untouched.

**Interfaces:**
- Produces: `make -f dev/sandbox/integration/sandbox.mk sandbox <cmd>` from the bundle's root (later `make sandbox
  <cmd>` once included); for every `<cmd>` except `setup`/`remove`: `$(MAKE) -C dev/sandbox <cmd>`.

- [ ] **Step 1: Worktree** — `sandbox/main` exists and is checked out at `dev/sandbox` with `/dev/sandbox/` in the
  bundle's local `.git/info/exclude`; if not (fresh clone), `git worktree add dev/sandbox sandbox/main` and add the
  exclude line.
- [ ] **Step 2: `integration/sandbox.mk`** — paths relative to the bundle's root (the including Makefile's
  directory); defines `.PHONY: sandbox` and a `sandbox:` target, `SANDBOX_CMD = $(word 2,$(MAKECMDGOALS))`, and a
  `%:` catch-all (so the second goal does not run as its own target) only when used standalone —
  `ifeq ($(words $(MAKEFILE_LIST)),1)` — since the bundle's `Makefile` already has one;
  - `setup`: fail if `dev/sandbox` exists; `git fetch origin` (ignore failure); `git worktree add dev/sandbox
    sandbox/main` (falls back to `origin/sandbox/main` when only the remote branch exists); print next steps.
  - `remove`: like `docs-remove` for `dev/sandbox`.
  - one of `up down migrate reset export`: `$(MAKE) -C dev/sandbox $(SANDBOX_CMD)`; missing `dev/sandbox` → print
    "run `make sandbox setup` first" and exit 1.
  - anything else or nothing → usage listing the seven subcommands, exit 1.
- [ ] **Step 3: `integration/README.md`** — the later move into the bundle, ready to paste: the `sandbox` target
  copied into the bundle's `Makefile` (recommended: then `make sandbox setup` works on a fresh clone, where the
  worktree and so the `.mk` do not exist yet; an `-include` of the `.mk` would leave `setup` manual), the
  `.gitignore` line `/dev/sandbox/`, and three lines for `AGENTS.md` (what the sandbox is, `make sandbox setup`, link
  to `dev/sandbox/README.md`).
- [ ] **Step 4: Verify** from the bundle's root — `make -f dev/sandbox/integration/sandbox.mk sandbox` → usage, exit
  1; `… sandbox foo` → usage; `… sandbox up` → stub message from `dev/sandbox/Makefile`; additionally, in a scratch
  copy of the bundle's `Makefile` (outside the repo) with the `sandbox` target pasted as the README says,
  `make -f <copy> sandbox up` →
  stub message and `make -f <copy> help` still works; `git -C <bundle root> status` is clean.
- [ ] **Step 5: Commit** in `dev/sandbox`.

### Task 2: Stack — Traefik, MariaDB, three Contao instances, reset to an empty Contao

**Files (all in `dev/sandbox/`):**
- Create: `compose.yaml`, `.env`, `Makefile`, `proxy/traefik.yaml`, `proxy/dynamic.yaml`,
  `docker/frankenphp/Dockerfile`, `docker/frankenphp/Caddyfile`, `docker/db/init.sql`,
  `instances/contao{413,53,57}/composer.json`, `instances/*/config/config.yaml`, `instances/*/.env.local.dist`,
  `bin/reset`, `bin/smoke`
- Modify: `.gitignore` (`instances/*/vendor`, `instances/*/var`, `instances/*/public` except what Composer needs,
  `instances/*/.env.local`, `instances/*/composer.lock`, `fixtures/custom/`, `dashboard/config.json`)

**Interfaces:**
- Produces: services `proxy`, `db`, `contao413`, `contao53`, `contao57`; per instance env `SANDBOX_INSTANCE`,
  `SANDBOX_LEAD`, `SANDBOX_TOKEN`, `SANDBOX_DASHBOARD_ORIGIN` (`http://flare-sandbox.localhost:${SANDBOX_PORT}`),
  `DATABASE_URL`; mounts: instance dir → `/app`, bundle repo (`../..`) → `/flare` read-only, `bundle/` → `/sandbox-bundle`
  read-only, `fixtures/` → `/fixtures`; named volumes per instance for `vendor` and `var`; make targets `up`, `down`,
  `reset`; `bin/smoke <instance> <path>…` (curl inside the instance container with the instance's Host header, fails
  on non-2xx).

- [ ] **Step 1: `.env`** — `SANDBOX_PORT=8090`, `SANDBOX_LEAD=contao57`, `SANDBOX_TOKEN=flare-sandbox-local`,
  `SANDBOX_INSTANCES="contao413 contao53 contao57"`, PHP versions per instance, DB root password.
- [ ] **Step 2: Image** — `docker/frankenphp/Dockerfile` with `ARG PHP_VERSION`, `FROM dunglas/frankenphp:1-php${PHP_VERSION}`,
  `install-php-extensions gd intl pdo_mysql zip bcmath`, Composer copied from `composer:2`, a user with the host's
  UID/GID (build args, defaulting to 1000); Caddyfile serves `/app/public` with `php_server` on `:80`.
- [ ] **Step 3: Instances** — `composer.json` per instance: `contao/managed-edition` with the version's constraint,
  `contao/news-bundle`, `contao/calendar-bundle`, `heimrichhannot/contao-flare-bundle: "*@dev"` and
  `heimrichhannot/flare-sandbox-bundle: "*@dev"` from path repositories `/flare` and `/sandbox-bundle`
  (`symlink: true`), `extra.public-dir: public` (4.13 defaults to `web`), `config.policy.advisories.block: false`
  only for `contao413` (see `compatibility.yaml` comment). Until Task 4, `bundle/` holds an empty package so the
  require resolves.
- [ ] **Step 4: Traefik** — static config: one entrypoint `:80`, file provider on `/etc/traefik/dynamic.yaml`; dynamic
  config: one router per host (`Host(\`contao413.flare-sandbox.localhost\`)` etc., matching with any port), middleware
  `frameable` with `customResponseHeaders: {X-Frame-Options: "", Content-Security-Policy: ""}` on instance routers, and
  the dashboard route (Task 10; a placeholder service until then). Publish `127.0.0.1:${SANDBOX_PORT}:80`.
- [ ] **Step 5: `bin/reset`** (called by `make reset`): drop and create every instance database; per instance
  `composer install` (`composer update` when `composer.json` is newer than `composer.lock` or `/flare/composer.json`
  changed since the last install — store its hash in `var/`), clear `var/cache`, `contao:migrate --no-interaction`,
  `contao:user:create --username=admin --name=Admin --email=admin@flare-sandbox.localhost --password=flare-sandbox
  --admin` (password via the option the version supports; 4.13 and 5.x differ — check `--help`). Stops on the first
  failing command with its output.
- [ ] **Step 6: Verify** — `make up && make reset`; `bin/smoke contao413 /contao/login` and likewise for 53 and 57 →
  200; from the host `curl -sI -H 'Host: contao57.flare-sandbox.localhost:8090' http://127.0.0.1:8090/contao/login`
  has no `X-Frame-Options` (the curl check may use a `curlimages/curl` container with `--network host` where the host
  has no curl); a Windows browser under WSL2 opens `http://contao413.flare-sandbox.localhost:8090/contao` and logs in.
- [ ] **Step 7: Commit.**

### Task 3: Spike — backend login inside a frame of the dashboard host

Throwaway check that decides one setting; keep only the outcome.

**Files:**
- Create: `dashboard/index.html` (temporary: one full-size `<iframe>` of the lead's `/contao`), its Traefik route
  served by a `dashboard` service (`caddy:2-alpine` with `file_server` on `/srv`, mounting `dashboard/`)
- Modify (only if needed): `instances/*/config/config.yaml`

- [ ] **Step 1:** Open `http://flare-sandbox.localhost:8090/` in Chrome and Firefox (on Windows for WSL2): log in
  inside the frame, open a list, save a record.
- [ ] **Step 2:** If it works: note in `README.md` ("same-site subdomains; Lax cookies suffice"). If the login
  fails, find out in the browser's devtools whether a header (frame refused) or the cookie (not sent) blocks it.
  Header: extend the `frameable` middleware. Cookie: set `framework.session.cookie_samesite: none` and
  `cookie_secure: true` in every instance's `config/config.yaml` (browsers treat `*.localhost` as a secure context,
  so `Secure` cookies work over HTTP there); retest both browsers. Record the finding and the fix in `README.md`.
  If neither works, stop and ask the user.
- [ ] **Step 3: Commit** the dashboard service and route (the page itself is rewritten in Task 10).

### Task 4: The sandbox bundle skeleton and its test runner

**Files:**
- Create: `bundle/composer.json` (`heimrichhannot/flare-sandbox-bundle`, type `contao-bundle`, PSR-4
  `HeimrichHannot\FlareSandbox\` → `src/`, require `symfony/yaml`, dev `phpunit/phpunit ^9.6`),
  `bundle/src/FlareSandboxBundle.php`, `bundle/src/ContaoManager/Plugin.php` (loads after `ContaoCoreBundle`,
  `ContaoNewsBundle`, `ContaoCalendarBundle`, Flare), `bundle/config/services.yaml` (parameter `flare_sandbox.synced_tables` with the nine synced tables),
  `bundle/src/Instance.php`,
  `bundle/phpunit.xml.dist`, `bundle/tests/InstanceTest.php`
- Modify: `compose.yaml` (service `tools`: the 8.2 image, `/sandbox-bundle` mounted read-write, own vendor volume),
  `Makefile` (`test`: `composer install` + `vendor/bin/phpunit` in `tools`, then the JS tests from Task 10)

**Interfaces:**
- Produces: `final readonly class Instance { public function __construct(public string $name, public string
  $contaoVersion, public bool $isLead) }` with `static fromEnvironment(): self` (`SANDBOX_INSTANCE`, `SANDBOX_LEAD`,
  version from `Composer\InstalledVersions::getVersion('contao/core-bundle')` reduced to `major.minor`) and
  `versionKey(): string` (`'4.13'`, `'5.3'`, `'5.7'`).

- [ ] **Step 1: Test** `InstanceTest::testTheVersionKeyIsMajorDotMinor` — `new Instance('contao413', '4.13.52', false)`
  → `versionKey() === '4.13'`; `testTheLeadComesFromTheEnvironment` — env `SANDBOX_INSTANCE=contao57`,
  `SANDBOX_LEAD=contao57` → `isLead`.
- [ ] **Step 2: Run** `make test` → FAIL.
- [ ] **Step 3: Implement** `Instance`; bundle class and plugin.
- [ ] **Step 4: Run** `make test` → PASS; `make reset` → all instances still answer 200;
  `contao-console debug:container --parameters` in each instance lists `flare_sandbox.synced_tables` with the nine
  tables.
- [ ] **Step 5: Commit.**

### Task 5: Fixtures and the neutral record model

**Files:**
- Create: `bundle/src/Record/NeutralRecord.php`, `bundle/src/Record/Dataset.php`, `bundle/src/Fixture/FixtureReader.php`,
  `bundle/src/Fixture/FixtureException.php`, `bundle/tests/Fixture/FixtureReaderTest.php`, test fixtures under
  `bundle/tests/Fixture/files/`

**Interfaces:**
- Produces:
  - `final class NeutralRecord { __construct(string $table, string $name, ?int $id, array $values, array
    $versionOverrides, string $source) }` — `$values` column → scalar|null|list|map, references unresolved;
    `$versionOverrides` version key → partial values; `$source` "file:line" or "sync".
  - `final class Dataset` — ordered records per table; `add(NeutralRecord)`, `tables(): list<string>`,
    `records(string $table): list<NeutralRecord>`, `only(list<string> $tables): self`, `without(list<string>): self`.
  - `FixtureReader::read(string $defaultDir, string $customDir, list<string> $syncedTables): Dataset` and a
    `notices(): list<string>` (e.g. "export in use").
- YAML syntax (decided): one file holds `table: { recordName: { column: value, …, _id: 12, _versions: { '4.13': {
  column: value } } } }` for any number of tables. A reference is a string `@<table-alias>:<name>`; aliases `page`,
  `article`, `content`, `news_archive`, `news`, `calendar`, `event`, `list`, `filter`, `theme`, `layout`, `module`
  (alias → table map in `FixtureReader`). Lists and maps are serialized on write (Task 6); references may appear
  inside lists.
- Merge rules (decided): files load sorted by path, `defaultDir` before `customDir`; a later record with the same
  table and name merges column by column over the earlier one (`_versions` merged per version); `_delete: true`
  removes it.

- [ ] **Step 1: Tests** (`FixtureReaderTest`):
  - `testRecordsLoadInPathOrderDefaultBeforeCustom`
  - `testACustomRecordMergesOverTheDefaultByName` — default `title: A, alias: a`, custom `title: B` → `title: B,
    alias: a`.
  - `testDeleteRemovesTheRecord`
  - `testTheExportReplacesDefaultsForSyncedTablesOnly` — `customDir/export/` holds `tl_page`; the default `tl_page`
    records are gone, the default `tl_layout` records stay; `notices()` contains `fixtures/custom/export is in use`.
  - `testAnUnknownTableAliasInAReferenceIsAnError` — message contains file, record and the alias.
  - `testAMalformedFileIsAnErrorNamingTheFile`.
- [ ] **Step 2: Run** `make test` → FAIL.
- [ ] **Step 3: Implement** with `Symfony\Component\Yaml\Yaml::parseFile`; `source` is the file path (relative
  to the fixtures root) plus the record name — no line numbers.
- [ ] **Step 4: Run** `make test` → PASS.
- [ ] **Step 5: Commit.**

### Task 6: Translator, writer and `sandbox:load`; the default fixtures; reset loads YAML

**Files:**
- Create: `bundle/src/Translation/TableSchema.php`, `bundle/src/Translation/Rule/{Rule,RenameColumn,AbsentColumn,
  ConvertValue}.php`, `bundle/src/Translation/VersionRules.php`, `bundle/src/Translation/Rules/Contao413.php`,
  `Contao53.php`, `Contao57.php`, `bundle/src/Translation/Translator.php`, `bundle/src/Translation/TranslatedRow.php`,
  `bundle/src/Translation/TranslationException.php`, `bundle/src/Reference/ReferenceResolver.php`,
  `bundle/src/Store/Writer.php`, `bundle/src/Store/SchemaReader.php`, `bundle/src/Command/LoadCommand.php`,
  `fixtures/default/*.yaml`, tests `bundle/tests/Translation/TranslatorTest.php`,
  `bundle/tests/Reference/ReferenceResolverTest.php`
- Modify: `bin/reset` (after the admin user: `contao-console sandbox:load` per instance; print its notices and
  warnings), `bin/smoke`

**Interfaces:**
- Consumes: `NeutralRecord`, `Dataset`, `FixtureReader` (Task 5), `Instance` (Task 4).
- Produces:
  - `final readonly class TableSchema { __construct(string $table, array $columns) }` — column → `{type: string (DBAL
    type name), default: mixed, nullable: bool}`; `SchemaReader::read(list<string> $tables): array<string,TableSchema>`
    via DBAL's schema manager.
  - `interface VersionRules { public function versionKey(): string; /** @return list<Rule> */ public function
    rules(): array; }` — rules translate neutral (5.7) ↔ this version; `Contao57` returns `[]`.
  - `Translator::toTarget(NeutralRecord, TableSchema, VersionRules): TranslatedRow` and
    `Translator::toNeutral(string $table, array $row, TableSchema $source, VersionRules): array` (Task 8 uses it).
  - `final readonly class TranslatedRow { array $values; array $types; list<string> $warnings }`.
  - `ReferenceResolver::assignIds(Dataset): Dataset` (explicit `_id` kept; others get `max(explicit ids of the table)
    + 1, + 2, …` in load order) and `resolve(NeutralRecord): NeutralRecord` (references → ids; `tl_content` with a
    referenced `pid` gets `ptable` from the reference unless given).
  - `Writer::replace(Dataset, array<string,TableSchema>, VersionRules): list<string> $warnings` — one transaction:
    delete all rows of every table in the dataset, insert each row with its id; rollback and rethrow on any error.
  - Console command `sandbox:load` (reads `/fixtures/default`, `/fixtures/custom`, the synced-table list from a
    bundle parameter `flare_sandbox.synced_tables`).
- Translation rules (decided): a neutral column absent in the target → dropped, warning if the value differs from the
  neutral default; a target column not in the record → schema default; a record column that is neither in the target
  schema nor handled by a rule → `TranslationException` with source, record and column; lists and maps → PHP
  `serialize()` after reference resolution; `true`/`false` → `'1'`/`''` for string columns, `1`/`0` for integer
  columns; `tl_page.dns` → `''`; marker columns (constants listed in `Translator::MARKERS`) → `'1'` when present
  in the target schema, never in the neutral form. `_versions[<this version>]` values override after the rules.

- [ ] **Step 1: Tests** (`TranslatorTest`, schemas built in the test):
  - `testAnUnknownColumnIsAnErrorNamingFileRecordAndKey`
  - `testADroppedNonDefaultValueWarns` / `testADroppedDefaultValueIsSilent`
  - `testARenamedColumnIsWrittenUnderTheTargetName` and back with `toNeutral`
  - `testListsAreSerializedAfterReferencesResolve`
  - `testBooleansFollowTheColumnType`
  - `testTheRootPageDnsIsAlwaysEmpty`
  - `testMarkersAreSetWhenTheColumnExistsAndNeverExported`
  - `testAVersionOverrideWinsOverTheRules`
  - `ReferenceResolverTest::testExplicitIdsSurviveARoundTrip` — records with `_id` 3 and 7 and one without → 3, 7, 8.
  - `ReferenceResolverTest::testContentGetsPtableFromItsParentReference`
  - `ReferenceResolverTest::testAnUnresolvableReferenceIsAnError`
- [ ] **Step 2: Run** `make test` → FAIL.
- [ ] **Step 3: Implement** translator, resolver, writer, schema reader and `sandbox:load`.
- [ ] **Step 4: Default fixtures** (`fixtures/default/`): `theme.yaml` (one theme, one layout with only the main
  column showing articles), `pages.yaml` (root page: language `en`, `fallback`, `urlSuffix: ''`, published; pages `home`,
  `news` (list), `news-reader` (reader, hidden in navigation), `events`; one article each), `news.yaml` (archive
  `default` with `jumpTo: @page:news-reader`; five news, published, one with a future `start`), `events.yaml` (calendar
  with four events: past, current, recurring, future), `flare.yaml` (list `news`: type `flare_news`, filters
  `flare_published` and `flare_archive` with control `flare_choice` and `flare_search_keywords` with `flare_keywords`;
  list `events`: type `flare_events`, filter `flare_time_window`; content elements `flare_listview` on `news` and
  `events`, `flare_reader` on `news-reader`; columns as the Flare DCAs name them, `flare_listId`, `flare_jumpTo…`).
- [ ] **Step 5: Discover the rules** — `make reset`; for each error or warning on `contao413`/`contao53`, add the
  narrowest rule to that version's `VersionRules` (or a `_versions` override when it concerns one fixture record),
  until all three load without errors and without warnings for the default fixtures. Record each rule's reason in a
  one-line comment.
- [ ] **Step 6: Smoke** — `bin/smoke` per instance: `/`, `/news`, `/events`, one reader URL (`/news-reader/<alias>`)
  → 200, and the news page body contains the titles of the four visible news; `contao:migrate --dry-run
  --no-interaction` reports no pending migration and no pending schema update (ignoring deletes). Then rename one
  Flare column in a copy of `flare.yaml` under `fixtures/custom/` (e.g. `elm_doesNotExist`) → `make reset` stops
  with that file, record and key; remove the copy.
- [ ] **Step 7: Commit.**

### Task 7: Export and the export-replaces-defaults reset

**Files:**
- Create: `bundle/src/Store/Reader.php`, `bundle/src/Export/YamlExporter.php`, `bundle/src/Command/ExportCommand.php`,
  `bundle/tests/Export/YamlExporterTest.php`
- Modify: `Makefile` (`export`: `sandbox:export` in the lead container)

**Interfaces:**
- Consumes: `Translator::toNeutral`, `SchemaReader`, `Dataset`, `VersionRules`.
- Produces:
  - `Reader::read(list<string> $tables, array<string,TableSchema>, VersionRules): Dataset` — rows by id, neutral form,
    `_id` set, serialized values unserialized to lists/maps (`unserialize(…, ['allowed_classes' => false])`),
    columns equal to the schema default omitted, markers omitted. Name = `alias` when the table has one and it is
    unique, else `<alias-of-table>-<id>`.
  - `YamlExporter::write(Dataset, string $dir): void` — empties `$dir`, one file per table (`tl_page.yaml` …),
    references: `pid` (with `ptable` for `tl_content`), `jumpTo`-like columns, `layout`, `subpageLayout`,
    `flare_listId`, and every column whose DCA has `foreignKey` or `relation.table` pointing to a dataset table or to
    `tl_layout`/`tl_theme`/`tl_module` → `@alias:name`; other values raw.
  - `sandbox:export` (lead only; refuses on a follower with a clear message).

- [ ] **Step 1: Tests** — `testDefaultValuesAndMarkersAreOmitted`, `testSerializedValuesBecomeLists`,
  `testReferencesBecomeNamesAndOtherIdsStayRaw`, `testNamesFallBackToTableAndIdWhenAliasIsMissingOrDuplicate`,
  `testTheExportDirectoryIsReplacedWhole`.
- [ ] **Step 2: Run** `make test` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Round trip** — `make reset && make export` → files A; delete one news in the lead (SQL via
  `contao-console doctrine:query:sql` is fine here); `make export` → files B; `make reset` (prints "export in use")
  → `make export` → files C; B and C identical (`diff -r`); `bin/smoke` passes; remove `fixtures/custom/export`.
- [ ] **Step 5: Commit.**

### Task 8: Sync — detect, push, apply, generations

**Files:**
- Create: `bundle/contao/dca/tl_sandbox_state.php` (`id`, `tstamp`, `name` varchar(64) unique, `value` mediumtext; no
  backend module), `bundle/src/Sync/State.php`, `bundle/src/Sync/ChangeDetector.php`,
  `bundle/src/Sync/SyncListener.php`, `bundle/src/Sync/Snapshot.php`, `bundle/src/Sync/Pusher.php`,
  `bundle/src/Sync/Applier.php`, `bundle/src/Controller/ApplyController.php`, `bundle/src/Command/SyncCommand.php`,
  `bundle/config/routes.yaml`, tests `bundle/tests/Sync/ChangeDetectorTest.php`, `bundle/tests/Sync/ApplierTest.php`
- Modify: `Makefile` (`migrate`: `contao:migrate --no-interaction` per instance, then `sandbox:sync --force` in the
  lead)

**Interfaces:**
- Consumes: `Reader` (Task 7), `Writer`, `Translator`, `SchemaReader`, `Instance`.
- Produces:
  - `State` — `get(string $name): ?string`, `set(string $name, string $value): void`, `increment(string $name):
    int` (atomic, in one statement); names `fingerprint`,
    `generation`, `last_error`, `last_warnings` (JSON), `followers` (JSON, lead only: per follower generation/error).
  - `ChangeDetector::fingerprint(list<string> $tables): string` (`CHECKSUM TABLE` of each, concatenated, hashed) and
    `hasChanged(): bool` (compares with `State::fingerprint`, stores the new one).
  - `Snapshot` — `{int $generation, string $source, Dataset $records}` ↔ JSON (`toJson()`, `fromJson()`).
  - `SyncListener` on `kernel.terminate`, lead only, main backend requests only (Contao `ScopeMatcher`): if
    `hasChanged()`, generation = atomically incremented `generation`, `Pusher::push(Snapshot)`.
  - `Pusher::push(Snapshot): array<string, ?string>` — per follower `POST http://<follower>/_sandbox/apply` (compose
    service name, `Host` header of the follower) with header `X-Sandbox-Token`, 10 s timeout; result stored in
    `followers`. Uses `symfony/http-client` (add to `bundle/composer.json`).
  - `ApplyController` `POST /_sandbox/apply` — 403 without the right token, 409 on the lead; `Applier::apply(Snapshot):
    void`.
  - `Applier::apply` — ignore (204, no change) when `generation` ≤ stored; else `Writer::replace` of the synced tables
    in one transaction, then store `generation`, clear `last_error`, store warnings; on any exception: rollback, store
    `last_error` (message + source), respond 500 with it.
  - `sandbox:sync [--force] [--status]` — on the lead: push now (with `--force` even without a change);
    `--status` (any instance) prints `generation`, `last_error`, `last_warnings` and, on the lead, `followers`.

- [ ] **Step 1: Tests** (`ApplierTest` against an SQLite or in-memory DBAL connection with the synced tables of a
  minimal schema):
  - `testAnOlderGenerationIsIgnored`
  - `testAFailedApplyRollsBackAndRecordsTheError` — second table's row has an unknown column → first table's rows
    unchanged, `last_error` names table, record, column.
  - `testIdsOfTheLeadAreKept`
  - `ChangeDetectorTest::testAnUnchangedFingerprintReportsNoChange` / `testAChangedFingerprintIsStored` (fingerprint
    source injected).
- [ ] **Step 2: Run** `make test` → FAIL.
- [ ] **Step 3: Implement.** Writer must run on SQLite for the test (no MariaDB-only SQL in `Writer`).
- [ ] **Step 4: Verify** — `make reset`; log in to the lead backend in a browser, change a news headline and save →
  within 2 s `bin/smoke contao413 /news` body contains the new headline; `State` `generation` equal on all three
  (`sandbox:sync --status`); sort a news by drag and drop, delete a filter, toggle a
  content element → each reaches both followers. `make migrate` → all three pass `bin/smoke`.
- [ ] **Step 5: Commit.**

### Task 9: Backend blocking and banners

**Files:**
- Create: `bundle/src/Backend/BlockingListener.php` (Contao hooks `initializeSystem` and `loadDataContainer` via
  `#[AsHook]`; 4.13 has the attribute), `bundle/src/Backend/Banner.php`, `bundle/tests/Backend/BlockingRulesTest.php`

**Interfaces:**
- Consumes: `Instance`, `flare_sandbox.synced_tables`.
- Produces:
  - Lead: remove `BE_MOD` entries `design.themes`, `design.tpl_editor`, `content.form`, `accounts.*`, `system.files`,
    `system.settings` (keep `content.article`, `news`, `calendar`, `design.page`, Flare's module); on
    `loadDataContainer` of a synced table remove every field with `inputType: fileTree` and the selectors `addImage`,
    `addEnclosure`, `useImage`, `overwriteMeta` from all palettes and subpalettes; remove from `TL_CTE` every type
    whose palette contains a `fileTree` field. On every backend request `Message::addInfo('Lead sandbox (Contao X):
    changes reach the other instances on save.')`.
  - Followers: on `loadDataContainer` of every table set `config.closed`, `config.notEditable`, `config.notDeletable`,
    `config.notCopyable`, `config.notSortable` to true; info message `'Mirror of <lead> — edit in the lead's backend.'`.
- Pure part (`BlockingRules::forDca(array $dca, bool $isLead, bool $isSynced): array`) is unit-tested; hooks only call
  it.

- [ ] **Step 1: Tests** — `testTheLeadLosesFileFieldsInSyncedTables`, `testTheLeadKeepsNonFileFields`,
  `testFollowersGetEveryTableReadOnly`, `testContentTypesWithFileFieldsAreRemoved`.
- [ ] **Step 2: Run** `make test` → FAIL. **Step 3: Implement.** **Step 4: Run** `make test` → PASS.
- [ ] **Step 5: Verify** in a browser: lead shows no Themes/Users/Files/Forms/Settings, a news has no image
  fields, the content type list has no image/gallery/download(s)/player; a follower backend shows the banner and no
  edit, delete, copy or new buttons on any list.
- [ ] **Step 6: Commit.**

### Task 10: Frame script and dashboard

**Files:**
- Create: `bundle/public/frame.js`, `bundle/src/Frame/FrameScriptListener.php`, `bundle/tests/Frame/FrameScriptListenerTest.php`,
  `dashboard/index.html`, `dashboard/style.css`, `dashboard/app.js`, `dashboard/relay.js`, `dashboard/relay.test.js`
- Modify: `Makefile` (`up` writes `dashboard/config.json` from `.env`: `{port, lead, instances: [{id, label}]}`;
  `test` also runs `docker run --rm -v $PWD/dashboard:/d -w /d node:22-alpine node --test`)

**Interfaces:**
- Messages (frame → dashboard): `{type: 'flare-sandbox:page', instance, path (pathname+search+hash), generation,
  error, warnings (count), title}` on load; `{type: 'flare-sandbox:scroll', instance, ratio}` throttled to 100 ms.
  (dashboard → frame): `{type: 'flare-sandbox:navigate', path}`, `{type: 'flare-sandbox:scroll', ratio}`.
  Both sides check `event.origin` (frame: `data-dashboard-origin`; dashboard: `http://<id>.<location.host>`).
- `FrameScriptListener` on `kernel.response`: main frontend requests, `text/html` responses with `</body>` → insert
  `<script src="/bundles/flaresandbox/frame.js" data-instance data-generation data-error data-warnings data-dashboard-origin
  defer></script>` before `</body>`. Never on backend, `/_sandbox/*` or non-HTML responses.
- `relay.js` (pure, ES module): `createRelay(instances) → { onPage(instance, path) → list<{instance, path}>,
  onScroll(instance, ratio) → list<{instance, ratio}>, status(leadGeneration) → map instance → 'ok'|'warnings'|'stale'|'error' }` (precedence: error, stale,
  warnings, ok).
  Rule: the relay holds `current`; a page report equal to `current` or to the last navigation sent to that frame
  produces nothing; a report from a frame that was just sent a navigation (redirect result) updates that frame's
  expectation without driving others; any other report becomes `current` and navigates every frame whose last
  report differs.

- [ ] **Step 1: Tests** — `relay.test.js`: `testAPageReportNavigatesTheOthers`, `testARelayedNavigationDoesNotEcho`,
  `testARedirectedFrameDoesNotDriveTheOthers`, `testScrollIsRelayedButNotEchoed`, `testAStaleGenerationIsFlagged`,
  `testAnErrorIsFlagged`, `testWarningsAreShown`. PHP: `testTheScriptIsInjectedIntoFrontendHtmlOnly`, `testBackendAndApplyResponsesStayUntouched`.
- [ ] **Step 2: Run** `make test` → FAIL. **Step 3: Implement** `relay.js`, `FrameScriptListener`, `frame.js` (no
  action unless `window.parent !== window`), dashboard: header with view switch (Backend / Previews), width select,
  address field; Backend view = one full-size frame of the lead's `/contao`; Previews = one frame per instance,
  version label and status badge above each, "reload" per frame; switching to Previews reloads all three; on a
  `stale` badge the dashboard reloads that frame up to 3 times, 1 s apart, before showing it.
- [ ] **Step 4: Run** `make test` → PASS.
- [ ] **Step 5: Verify** in a browser at `http://flare-sandbox.localhost:8090/`: click a news in the 4.13 preview →
  5.3 and 5.7 follow; submit the keyword filter in 5.7 → the others show the same query; scroll one → the others
  scroll; save a change in the Backend view, switch to Previews → all badges `ok` and the change visible; stop the
  `contao53` container's apply by breaking a fixture value only it cannot convert (temporary `_versions` entry) →
  its badge shows the error.
- [ ] **Step 6: Commit.**

### Task 11: README and the end-to-end pass

**Files:**
- Modify: `dev/sandbox/README.md`

- [ ] **Step 1: README** — what it is; requirements; the manual setup and the interim invocation
  (`make -f dev/sandbox/integration/sandbox.mk sandbox up|reset|export|migrate|down|remove`); the
  URLs and login; the YAML syntax with one example per synced table plus theme/layout, references, `_id`,
  `_versions`, `_delete`, the merge rules, the export-replaces-defaults rule; adding a version (instance folder,
  `.env`, Traefik router, `VersionRules` class) and dropping one; known limits (no files, no integrations,
  references inside serialized layout modules not resolved, the spike's finding from Task 3).
- [ ] **Step 2: End to end** on a clean clone under WSL2: the manual setup, then `up` and `reset` through
  `integration/sandbox.mk` → dashboard works; Task 8 Step 4 and Task 10 Step 5 checks pass; `down` and `remove`
  leave the bundle's `git status` clean.
- [ ] **Step 3: Commit** on `sandbox/main`, then hand back; not pushed unless asked, the bundle's branches untouched.
