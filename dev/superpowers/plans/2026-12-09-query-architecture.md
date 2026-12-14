# Query Architecture, Stage 1 (the Query Side) — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or
> superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the priority chain of query-struct listeners with a table catalog and a driver query hook whose
building blocks the framework compiles in one fixed order — one row per entry, Count wrapping Entries — while every
filter keeps addressing its columns through today's target alias.

**Architecture:** A list carries an immutable `TableCatalog` (aliases, joins, cardinality, column definitions), built
value-free by the driver and one event. Per list × filter values the `ListQueryDirector` makes one *query build* —
driver blocks, filter invocations whose `column()` calls left name tokens, the compiled `WHERE` with one correlated
`EXISTS` per filter and to-many component, the outer join set — and derives Entries and Count from it. Stage 1 is
built additively next to the old chain (Tasks 2–9), switched over in one task (10) under reference tests captured
first (Task 1), and the old chain is deleted afterwards (Tasks 11–12).

**Tech Stack:** PHP 8.2 (Docker), Contao 4.13/5 (dev install resolves 5.3), Symfony 5.4–7, Doctrine DBAL ^3.6 || ^4.0
(installed: 3.10.6), PHPUnit 9.6 with `contao/test-case`, SQLite for the pipeline tests, PHPStan level 5, Mago 1.47.4
(local binary).

**Spec:** `dev/superpowers/specs/2026-11-04-query-architecture-design.md` (stage 1; approved 2026-12-09). Stage 2,
`dev/superpowers/specs/2026-12-09-column-names-design.md`, is **not** part of this plan.

## Global Constraints

- **Nothing is implemented before the user approved this plan.**
- **The user reviews every task individually** (user, 2026-12-09): after a task's commit the work stops; the next
  task starts only after the user's review of that task. Review findings are fixed in follow-up commits on the same
  task before moving on. The pull request exists from the start so each task can be reviewed there.
- Branch `v0.2-query`; **one commit per task**; conventional commits (`feat(query): …`, `refactor(query): …`,
  `test(query): …`, `docs(dev): …`); **no `Co-Authored-By` trailer and no other attribution line**; push only when
  the user asks.
- No compatibility shims: no `class_alias`, no deprecated aliases, no kept-for-BC methods (v0.2 is unreleased).
- **Stage 1 changes no stored value, no DCA field and no schema — there is no migration.** Everything the spec lists
  as untouched (§5) stays byte-for-byte in behavior: `tl_flare_filter.targetAlias` and its backend field,
  `AsFilterElement::$isTargeted`, `FilterCompound::$targetAlias`/`$targetingForced`/`withTargetAlias()`, the
  per-predicate `$targetAlias`, `Proposition::$targetAlias`, the stopgap
  `FilterEffectBuilderFactory::resolveTargetAlias()`, `FilterConditionsBuilder::column($column)`'s signature and its
  `FilterException` for a column outside `[A-Za-z0-9_]`, `alias()`, `abort()`, the retry with `null`,
  `ListCompound::getAutoItemField()`, every element, predicate and picker.
- `src/Integration/Terminal42Languages/` is not touched (it will reference removed classes; it is unloaded and
  excluded from PHPStan).
- Exceptions: the bundle catches `\Exception`, never `\Throwable`. Programming errors are `\Error` subclasses and
  escape unwrapped. `FilterException` is the only exception a list-level failure reaches the projector as.
- Query safety: identifiers are quoted through the connection; values are bound; alias and table names are validated
  with `Str::isValidSqlName()`; columns written by code match `[A-Za-z0-9_]+`; columns read from the schema are only
  quoted.
- Tests go through public API (no reflection into privates, no `Closure::bind`); `self::assertSame()` /
  `self::identicalTo()`; new SQL behavior is asserted by **executing on SQLite** (ids, counts, order) and by SQL
  fragments, not by whole-statement string equality.
- `declare(strict_types=1);` in every PHP file; 4 spaces; 120 characters —
  `git diff --cached -U0 -- '*.php' '*.twig' | grep '^+[^+]' | awk 'length > 121'` prints nothing.
- Mago fails on notes: brace interpolation (`"{$x}"`), never `empty()`, no unused imports.
- Commands: `make test <path>` (one path per call; `make test` alone runs everything); `make` cannot pass arguments
  that start with `-` — use `docker compose run --rm php vendor/bin/phpunit --filter <name>` for those;
  `make phpstan`; `mago lint --minimum-fail-level note`.
- **End of every task:** `make test` prints `OK`, `make phpstan` prints `[OK] No errors`,
  `mago lint --minimum-fail-level note` reports no issues, then exactly one commit.
- The reference tests of Task 1 stay green through every later task. Their expectations change only where a task
  names the accepted change of goal 11 it applies.
- `AGENTS.md` and the `docs/` worktree (branch `docs/main`, committed with `git -C docs`) change only in Tasks 15
  and 16.

## Names this plan fixes (spec, "Left to the builder")

| Concept (spec working name) | Final name | Where |
|---|---|---|
| Table catalog | `TableCatalog` (`ALIAS_MAIN = 'main'`), `TableAlias`, `TableJoin`, `ColumnDefinition`, enum `Declarer` (`Driver`, `Event`) | `src/Query/Catalog/` |
| Catalog builders | `TableDeclarationBuilderInterface` (what the event exposes), `TableCatalogBuilderInterface extends` it (the driver's; empty in this stage, stage 2 adds the auto-item field), `JoinDeclarationInterface`, `ColumnDeclarationInterface`; implementation `TableCatalogBuilder` | `src/Query/Catalog/` |
| Catalog hook context | `TableCatalogContext` (`type`, `dc`, `config`) | `src/Query/Catalog/` |
| Catalog build | `Catalog\Factory\TableCatalogFactory::create()` | called by `ListCompoundFactory` |
| Catalog on the list | `ListCompound::$catalog` | `src/List/ListCompound.php` |
| Catalog event | `ListDriverBuildTableCatalogEvent`, named `flare.list_driver.{type}.table_catalog` | `src/Event/`, `EventListener/NamedDispatch/` |
| Driver contract | `BuildQueryContract` keeps its name; hooks `buildTableCatalog()` and `buildQuery()` | `src/Contract/ListDriver/` |
| Driver query builder | `ListQueryBuilderInterface extends QueryParameterBuilderInterface` (the latter is what the event exposes); implementation `ListQueryBuilder`; product `QueryBlocks`; context `ListQueryContext` | `src/Query/` |
| Query event | `ListDriverBuildQueryEvent`, named `flare.list_driver.{type}.build_query` | `src/Event/`, `EventListener/NamedDispatch/` |
| Hook runner | `Query\Factory\QueryBlocksFactory::create(ListCompound): QueryBlocks` | `src/Query/Factory/` |
| Physical-column API | `physical(string $alias, string $column): string` on both driver-side builders; `FilterConditionsBuilder::column()` is the defined column | — |
| Deferred SQL of `column()` | `ColumnToken`: `{{alias.column}}` (a recorded name, resolved through its definition), `{{=alias.column}}` (physical) | `src/Query/ColumnToken.php` |
| Invocation result | `FilterInvocation` (`effect`, `conditions`); a proposition's product stays `FilterConditions`, which gains `getNames()`, `getReferences()`, `prefixed()` | `src/Query/` |
| Schema port | `Schema\SchemaReaderInterface::columns(string $table): array<string, string>` (name ⇒ raw type, table order); `ConnectionSchemaReader` (`SHOW COLUMNS`), `MemoizedSchemaReader` (per request) | `src/Query/Schema/` |
| Column list | `ColumnList` | `src/Query/ColumnList.php` |
| Purpose | enum `QueryPurpose` (`Entries`, `Count`) on `ListQueryConfig::$purpose`; id input `ListQueryConfig::$ids` | `src/Query/` |
| Compile step | `Executor\ListQueryCompiler` (`build()`, `entries()`, `count()`); its purpose-independent product `ListQueryBuild` | `src/Query/Executor/`, `src/Query/` |
| Expansion | `Contract\ListDriver\ExpandsRowsContract::expandRows(array $rows, ListQueryContext $context): array`; `Engine\Loader\RowExpander` | — |
| Physical id for `meta.modelRef` | row key `ListQueryCompiler::RECORD_KEY = '_flare_record'`, selected only under a redefined identity, removed from the row by `EntryCollection::forTable()` | — |
| List-level failure | `Query\ListFailure::wrap(\Exception, ListCompound, string $method): FilterException` | `src/Query/ListFailure.php` |
| Programming errors | `TableCatalogError` (declaration), `QueryCompileError` (compile, parameter ownership), `UnboundParameterError` | `src/Exception/` |

Removed without replacement in Task 12: `TableAliasRegistry`, `SqlJoinStruct`, `SqlQueryStruct`, `QueryBuilderFactory`,
`QueryHelperTrait`, `ListExecutionContext`, `ListExecutionContextFactory`. `FilterQueryBuilderFactory` and
`JoinTypeEnum` stay (the builders offer LEFT and INNER only).

## Shapes this plan fixes

**Parameter scoping.** Every bound name is unique by construction; binding one scoped name with two different values
is a `QueryCompileError`.

| Owner | Written as | Bound as |
|---|---|---|
| Filter proposition | `:name` | `:_<f>_<p>_name` — `<f>` the filter's 1-based position in `ListCompound::$filters`, `<p>` the proposition's 1-based position in its formula |
| Join condition | `:name`, declared with `parameters('name')` | `:j_<alias>_name` (the same name in every `EXISTS` that joins the alias) |
| Column definition | `:name`, declared with `parameters('name')` | `:c_<alias>_<column>_name` |
| Fixed value of a definition | `value($value)` | `:v_<alias>_<column>` |
| Driver base condition | `:name` in `where($sql, ['name' => …])` | `:b<i>_name` — `<i>` the 1-based `where()` call |
| Lookup ids | — | `:flare_ids` (`ArrayParameterType::INTEGER`) |

**SQL shapes** (SQLite quoting shown; table and alias names in `FROM`/`JOIN` are validated, not quoted, as today):

```sql
-- Entries
SELECT "main"."id" AS "id", "main"."pid" AS "pid", … FROM tl_news main
  [INNER|LEFT JOIN … ON …] WHERE (…) AND EXISTS (…) ORDER BY <keys>, "main"."id" ASC [LIMIT … OFFSET …]
-- Count
SELECT COUNT(*) FROM (SELECT 1 FROM tl_news main [joins of the activation set] WHERE …) t
-- One EXISTS per filter and to-many root; every proposition of the component in parentheses
EXISTS (SELECT 1 FROM tl_cfg_tag_news codefog_tags_news_join
        LEFT JOIN tl_cfg_tag codefog_tags_news ON "codefog_tags_news"."id" = "codefog_tags_news_join"."cfg_tag_id"
        WHERE "codefog_tags_news_join"."news_id" = "main"."id" AND (<proposition>) [AND (<proposition>)])
```

**The query build and its key** (spec §2, "the plan must state it"). `ListQueryDirector` memoizes builds per request in
a `\WeakMap<ListCompound, array<string, ?ListQueryBuild>>`: the outer key is the **list instance** — the list as
modified by engine mods, the object `InteractiveProjector` hands to both its count and its entries —, the inner key
`ListQueryConfig::buildKey()`: the filter values' `fingerprint()`s by alias (sorted by alias, `null` for no value)
plus the id list. Order, section and purpose are not part of the key: they only derive a statement from the build.
An aborted build is memoized as `null`; a failed build is not memoized. `reset()` (`ResetInterface`) clears the map.
The interactive count (`AggregationLoader`, `QueryPurpose::Count`) and the entries (`InteractiveLoader`,
`QueryPurpose::Entries`) therefore run `buildQuery()`, its event and every filter exactly once. `RowExpander` memoizes
the expanded rows under the same two keys.

**Schema reads.** A build resolves the column list of `main`, so it reads the schema of the list's table — also for
a Count — once per table and request (`MemoizedSchemaReader`). A joined alias' schema is read only when a sort key
names it; a failing read there skips the key with a warning (sorting fails open).

**Statement counts in the pipeline tests.** `EnginePipelineTrait::$queries` becomes the number of executed `SELECT`
and `PRAGMA` statements that name `tl_test` (list queries plus the one schema read), taken from a
`Doctrine\DBAL\Logging\Middleware` log. Every asserted count ≥ 1 therefore rises by exactly one — the first list
query of a test brings the `PRAGMA table_info`:

| Test | Today | After Task 10 |
|---|---|---|
| `EntryLookupTest` lines 36, 64, 138 | `1` | `2` |
| `EntryLookupTest` lines 132, 135, 166 | `0` | `0` |
| `EntryLookupTest` lines 226 / 229 / 232 (`[queries, phase1]`) | `[1, 0]` / `[2, 1]` / `[3, 2]` | `[2, 0]` / `[3, 1]` / `[4, 2]` |
| `ReaderResolverTest` line 239 | `1` | `2` |
| `ReaderResolverTest` lines 219 (`[builds, queries]`), 278 | `[1, 0]`, `[0, 0]` | unchanged |
| `BreadcrumbHookTest` | asserts no statement count today | unchanged; if one is added, the same rule applies |

## Builder's calls worth a second look

These go beyond what the spec fixed; each is small to reverse before Task 10, expensive after.

1. `ListQueryConfig` loses the intent: it carries `list`, `filterValues`, `purpose`, `ids`, `order`, `limit`,
   `offset`. The loaders translate the intent into order and section, so "the intent adds only order and section"
   is typed.
2. Every build reads the schema of `main`, also for a Count, so a failing schema read always surfaces inside the
   projector's guard (`list.failed`) instead of lazily from Twig.
3. New per-request hook failures reach `list.failed` by **wrapping** (`ListFailure::wrap()` → `FilterException`),
   not by widening `InteractiveProjector`'s guard — an SQL error keeps escaping as today.
4. `EntryCollection::forTable()` gets an optional `?string $recordKey`; without it the reference id is still the
   row's `id` (hand-made collections, ten test files). The spec says the method "stops deriving the reference from
   `row['id']`"; this keeps that derivation as the fallback for rows that carry no record key.
5. `CfgTagsJoinsRegistry` stays as the Codefog side channel; the catalog gets no metadata bag.
6. Declaration-time checks: what a definition may reference is validated when the catalog is built
   (`TableCatalogError`), not at compile time — the earliest point, and the backend sees it too.

## Review Focus

Input classes the spec implies but states no test for; each is pinned by a test in the task that owns the code.

1. **A table whose column names need quoting or are mixed-case** (`order`, `key`, `Title`): the explicit column list
   must quote every schema column and keep the schema's spelling as the row key. → Task 9,
   `testSchemaColumnsAreQuotedAndKeepTheirSpelling`.
2. **A list on a table that does not exist or has no `id` column** (a generic DC list on a dropped table): the list
   fails as `list.failed` with the form still rendered, the reader answers 500 — no exception from Twig. → Task 10,
   `testUnreadableSchemaEndsInAFailedView`.
3. **An array parameter inside an `EXISTS`, counted through the derived table** (a tags filter with several tags,
   with a second filter repeating the shape): DBAL's named-to-positional conversion must bind both statements alike.
   → Task 9, `testEntriesAndCountAgreeWithArrayParametersInsideExists`.
4. **The same list rendered twice in one request with different filter values, and two lists on one table**: the
   build memo must never serve another list's or another value set's build, nor survive `reset()`. → Task 10,
   `testBuildsAreKeptApartByListAndFilterValues`.
5. **A visitor's value that looks like a column token** (keywords `{{main.password}}`): tokens are substituted in
   SQL text only; a bound value is never touched. → Task 7, `testTokenLookingValuesStayBoundValues`.

## File structure

```
src/Query/
  ColumnToken.php  ColumnList.php  FilterInvocation.php  ListFailure.php  ListQueryBuild.php
  ListQueryBuilder.php  ListQueryBuilderInterface.php  QueryParameterBuilderInterface.php
  ListQueryContext.php  QueryBlocks.php  QueryPurpose.php
  ListQueryConfig.php (reshaped)  FilterConditions.php  FilterConditionsBuilder.php (seam)
  Catalog/   TableCatalog, TableAlias, TableJoin, ColumnDefinition, Declarer, the four interfaces,
             TableCatalogBuilder, TableCatalogContext, Factory/TableCatalogFactory
  Schema/    SchemaReaderInterface, ConnectionSchemaReader, MemoizedSchemaReader
  Executor/  ListQueryDirector (rewritten), FilterInvoker (returns FilterInvocation), ListQueryCompiler
  Factory/   QueryBlocksFactory, FilterQueryBuilderFactory (unchanged)
src/Contract/ListDriver/  BuildQueryContract (new hooks), ExpandsRowsContract
src/Engine/Loader/        RowExpander
src/Event/                ListDriverBuildTableCatalogEvent, ListDriverBuildQueryEvent
src/Exception/            TableCatalogError, QueryCompileError, UnboundParameterError
tests/Fixture/Query/      StatementLog, SqliteSchemaReader, ArraySchemaReader, TagsTablesFixture,
                          ExpandingListDriver, MultilingualListDriver, OwnerIntegrationListener
tests/Reference/          BundledListsTrait, BundledListsReferenceTest, BundledListsSqlTest
dev/superpowers/reference/  2026-12-09-query-sql-before.md, …-after.md, …-acceptance.md
```

`config/services.yaml` excludes `../src/Query/Catalog/*.php` (value objects and builders; `Catalog/Factory/` stays
a service directory). Top-level files of `src/Query/` are excluded already.

---

### Task 1: Reference snapshots of the old chain

Spec: Testing ("Before the refactor"), goal 11.

**Files:**
- Create: `tests/Fixture/Query/StatementLog.php`, `tests/Fixture/Query/TagsTablesFixture.php`,
  `tests/Reference/BundledListsTrait.php`, `tests/Reference/BundledListsReferenceTest.php`
- Create (generated, committed): `dev/superpowers/reference/2026-12-09-query-sql-before.md`

**Interfaces:**
- Consumes: `tests/Engine/EnginePipelineTrait.php` (projector registry, element registry), `ListCompoundFactory::
  create(driver, filters, config, source)`, the bundled drivers, the old chain as it is.
- Produces:
  - `StatementLog extends \Psr\Log\AbstractLogger` — the logger of `Doctrine\DBAL\Logging\Middleware`;
    `statements(): list<array{sql: string, params: array}>`, `count(?string $naming = null): int` (executed `SELECT`
    and `PRAGMA` statements, optionally only those whose SQL contains `$naming`), `reset(): void`.
  - `BundledListsTrait` — `createBundledConnection(): Connection` (SQLite in memory with the log attached, the tables
    and rows below), `createBundledList(string $type, array $filters = [], array $config = []): ListCompound` (through
    `ListCompoundFactory::create()` with the registered bundled driver), `idsOf(ListCompound, InteractiveIntent):
    list<int>` and `totalOf(ListCompound, InteractiveIntent): int` (through the projector registry;
    not `countOf()`, which collides with PHPUnit's static `Assert::countOf()`:
    `project()` → `getEntries()` → `entry.row['id']`, and the view's total), `tagsFilter(int ...$tagIds):
    FilterCompound`, `archiveTitleFilter(string $title): FilterCompound`.
  - `TagsTablesFixture` — an invokable listener that registers, for `tl_news`, the two joins
    `RegisterTagsTablesListener` registers (`codefog_tags_news_join` hidden, `codefog_tags_news`) and the
    `CfgTagsJoinsRegistry` entry. Codefog itself is not installed in the dev environment.

Fixture rows (every later task reuses them):

| Table | Rows |
|---|---|
| `tl_news_archive(id, title)` | `(1,'A')`, `(2,'B')` |
| `tl_news(id, pid, headline, alias, date, published, start, stop)` | `(1,1,'Charlie','charlie',300,'1')`, `(2,1,'alpha','alpha',100,'1')`, `(3,2,'Bravo','bravo',200,'1')`, `(4,2,'Delta','delta',200,'')`, `(5,9,'Echo','echo',400,'1')` — row 5 has no archive; `start`/`stop` are `''` |
| `tl_cfg_tag(id, name)` | `(1,'red')`, `(2,'green')`, `(3,'blue')` |
| `tl_cfg_tag_news(cfg_tag_id, news_id)` | `(1,1)`, `(2,1)`, `(1,3)`, `(3,2)`, `(7,5)` — tag 7 does not exist |
| `tl_calendar(id, title)` | `(1,'Cal')` |
| `tl_calendar_events(…)` | a single-day event, a three-day event, a weekly event with `recurrences = 3`, an unlimited weekly event with `repeatEnd` set, an unpublished event; all dates in 2001 or 2099, so no case depends on the clock |

- [ ] **Step 1: Write the reference tests** — `BundledListsReferenceTest`, one test per row; unsorted cases compare
  the sorted id list in this task (Task 10 tightens them to the exact order):

  | Test | List | Expected ids | Count |
  |---|---|---|---|
  | `testGenericListUnfiltered` | `tl_test`, the trait's rows | all | all |
  | `testGenericListPublishedOnly` | `tl_test` + `publishedOnly()` | the published rows | their number |
  | `testNewsUnfiltered` | `flare_news` | `1,2,3,4,5` | `5` |
  | `testNewsPublished` | + `flare_published` | `1,2,3,5` | `4` |
  | `testNewsArchiveFilterDropsOrphans` | + `flare_equation_simple` `title = 'A'` targeting `news_archive` | `1,2` | `2` |
  | `testNewsSortedByHeadline` | sort `main.headline ASC` (SQLite compares bytes) | exactly `3,1,4,5,2` | `5` |
  | `testNewsPublishedSortedByDateDesc` | `flare_published`, sort `main.date DESC` | exactly `5,1,3,2` | `4` |
  | `testNewsSecondPage` | `flare_published`, sort `main.headline ASC`, 2 per page, page 2 | exactly `5,2` | `4` |
  | `testOneTagsFilter` | `cfg_tags_choice` tag `1`, target `codefog_tags_news` | `1,3` | `2` |
  | `testOneTagsFilterWithTwoTags` | tags `1,2` | `1,3` | `2` |
  | `testTwoTagsFilters` | one filter tag `1`, a second tag `2` | **none** (today's shared joined row) | `0` |
  | `testEventsUnfiltered`, `testEventsTimeWindow`, `testEventsTimeWindowWithRecurrence`, `testEventsSecondPage` | `flare_events`; the window through `flare_time_window` with absolute `start_at`/`stop_at` | occurrence ids in order, with `_flare_event_group` | number of occurrences |

  The Events expectations are **captured**: run once on the old chain, check each list by hand against the fixture
  rows, then hard-code it. All other expectations above are derived from the fixture rows and must match the old
  chain as written.
- [ ] **Step 2: Run** — `make test tests/Reference`. Expected: `OK`. A mismatch in a derived row means the fixture
  or the helper is wrong, not the old chain: fix it until the table above holds.
- [ ] **Step 3: Dump the old SQL** — a test-only switch: with the environment variable `FLARE_REFERENCE_DUMP=<path>`
  set, `BundledListsReferenceTest` appends each case's statements and parameters from the `StatementLog` to that
  file as Markdown (`## <test name>`, one fenced `sql` block per statement, parameters as a JSON line). Generate
  `dev/superpowers/reference/2026-12-09-query-sql-before.md` with it; without the variable nothing is written.
- [ ] **Step 4: Run** `make test`, `make phpstan`, `mago lint --minimum-fail-level note`.
- [ ] **Step 5: Commit** — `test(query): capture reference results and SQL of the bundled lists`

---

### Task 2: Schema reader port and column tokens

Spec: §3 (pre-filled from the schema), D57, §5 (deferred SQL), Testing ("The schema reader is a port").

**Files:**
- Create: `src/Query/Schema/SchemaReaderInterface.php`, `ConnectionSchemaReader.php`, `MemoizedSchemaReader.php`,
  `src/Query/ColumnToken.php`
- Create: `tests/Fixture/Query/SqliteSchemaReader.php`, `tests/Fixture/Query/ArraySchemaReader.php`
- Modify: `config/services.yaml` (alias `SchemaReaderInterface` → `MemoizedSchemaReader`, its `$inner` →
  `ConnectionSchemaReader`)
- Test: `tests/Query/Schema/ConnectionSchemaReaderTest.php`, `MemoizedSchemaReaderTest.php`,
  `tests/Query/ColumnTokenTest.php`

**Interfaces:**
- Produces:
  ```php
  interface SchemaReaderInterface {
      /** @return array<string, string> column name => raw type, in the table's order
       *  @throws FlareException if the table cannot be read or has no columns */
      public function columns(string $table): array;
  }
  final class MemoizedSchemaReader implements SchemaReaderInterface, ResetInterface {
      public function __construct(private SchemaReaderInterface $inner) {}
  }
  final class ColumnToken {
      public static function name(string $alias, string $column): string;      // '{{alias.column}}'
      public static function physical(string $alias, string $column): string;  // '{{=alias.column}}'
      /** @return list<array{alias: string, column: string, physical: bool}> in order of appearance */
      public static function parse(string $sql): array;
      /** @param \Closure(string $alias, string $column, bool $physical): string $resolve; one pass, not recursive */
      public static function replace(string $sql, \Closure $resolve): string;
      /** @return list<string> the distinct aliases of all tokens */
      public static function aliases(string $sql): array;
  }
  ```
  `ConnectionSchemaReader` runs `SHOW COLUMNS FROM <quoted table>` and maps `Field` ⇒ `Type`, without DBAL's type
  mapping. `SqliteSchemaReader` (tests) runs `PRAGMA table_info(<quoted table>)` and maps `name` ⇒ `type`.
  `ArraySchemaReader(array<string, array<string, string>> $tables)` fakes results and counts its `reads`.

- [ ] **Step 1: Write the failing tests**
  - `ConnectionSchemaReaderTest::testReadsNamesAndRawTypesInTableOrder` — a mocked `Connection` returning
    `id int(10) unsigned`, `state enum('a','b')`, `shape geometry`: the three names in that order, the raw types
    unchanged.
  - `…::testInvalidTableNameIsRejected` — `'tl_x; DROP'` → `FlareException`, no statement executed.
  - `MemoizedSchemaReaderTest::testReadsATableOncePerRequest` — two calls, `ArraySchemaReader::$reads === 1`; after
    `reset()` a third call reads again.
  - `…::testAFailingReadIsAFlareException` — the inner reader throws `\RuntimeException` → `FlareException` with it
    as `previous`; a failed read is not memoized.
  - `…::testATableWithoutColumnsIsAFlareException`.
  - `ColumnTokenTest::testNameAndPhysicalTokens` — `'{{main.title}}'`, `'{{=main.title}}'`.
  - `…::testParseAndAliases` — `'{{main.a}} = {{=arch.b}} OR {{main.c}} > 1'` → three tokens, aliases
    `['main', 'arch']`.
  - `…::testReplaceTouchesTokensOnly` — single braces, `{{` without a closing pair and `:param` stay as they are.
- [ ] **Step 2: Run** `make test tests/Query` — fails: classes missing.
- [ ] **Step 3: Implement** the three readers, the two fixtures, `ColumnToken` and the service wiring.
- [ ] **Step 4: Run** the end-of-task commands.
- [ ] **Step 5: Commit** — `feat(query): add the schema reader port and column tokens`

---

### Task 3: The table catalog — value objects and builder

Spec: §1 (what it holds, effective cardinality, who declares it), §3 (definitions), §9 (programming errors), D21,
D29, D38, D60.

**Files:**
- Create: `src/Query/Catalog/{TableCatalog,TableAlias,TableJoin,ColumnDefinition,Declarer}.php`,
  `src/Query/Catalog/{TableDeclarationBuilderInterface,TableCatalogBuilderInterface,JoinDeclarationInterface,
  ColumnDeclarationInterface,TableCatalogBuilder}.php`, `src/Exception/TableCatalogError.php`
- Modify: `config/services.yaml` (exclude `../src/Query/Catalog/*.php`)
- Test: `tests/Query/Catalog/TableCatalogBuilderTest.php`, `tests/Query/Catalog/TableCatalogTest.php`

**Interfaces:**
- Consumes: `ColumnToken` (Task 2), `JoinTypeEnum`, `Str::isValidSqlName()`.
- Produces:
  ```php
  interface TableDeclarationBuilderInterface {
      public function join(string $alias, string $table): JoinDeclarationInterface;
      /** Redefines a column of $alias, or adds a key the table does not have. */
      public function define(string $alias, string $column): ColumnDeclarationInterface;
      /** The physical column, for join conditions and definitions. */
      public function physical(string $alias, string $column): string;
  }
  interface TableCatalogBuilderInterface extends TableDeclarationBuilderInterface {}
  interface JoinDeclarationInterface {
      public function from(string $alias): static;            // default: main
      public function on(string $condition): static;          // physical() tokens, `:name` parameters
      public function inner(): static;                        // default: LEFT
      public function requires(string ...$aliases): static;
      public function parameters(string ...$names): static;
      public function multiplying(): static;                  // default: single-valued
      public function mandatory(): static;                    // default: on demand
      public function hidden(): static;
  }
  interface ColumnDeclarationInterface {
      public function expression(string $sql): static;        // physical() tokens, `:name` parameters
      public function value(mixed $value, mixed $type = null): static;   // a fixed value, bound
      public function parameters(string ...$names): static;
  }
  final class TableCatalogBuilder implements TableCatalogBuilderInterface {
      public function __construct(string $mainTable, Declarer $declarer = Declarer::Driver);
      public function forEvent(): TableDeclarationBuilderInterface;   // same collection, Declarer::Event
      public function build(): TableCatalog;                          // validates; @throws TableCatalogError
  }
  final readonly class TableCatalog {
      public const ALIAS_MAIN = 'main';
      public static function ofMain(string $table): self;
      public function has(string $alias): bool;
      public function get(string $alias): TableAlias;                 // TableCatalogError if unknown
      public function table(string $alias): ?string;
      /** @return list<string> main first, then declaration order */
      public function aliases(): array;
      /** @return list<string> */ public function visibleAliases(): array;
      /** @return list<string> */ public function mandatoryAliases(): array;
      public function isOuterJoinable(string $alias): bool;
      /** The first to-many alias on the alias' path from main; null for an outer-joinable alias. */
      public function toManyRoot(string $alias): ?string;
      /** from-alias and requires, transitively, without $alias itself and without main. @return list<string> */
      public function closure(string $alias): array;
      public function definition(string $alias, string $column): ?ColumnDefinition;   // case-insensitive
      /** @return array<string, ColumnDefinition> keyed by the declared spelling */
      public function definitions(string $alias): array;
  }
  final readonly class TableAlias  { public string $alias; public string $table; public ?TableJoin $join;
      public bool $multiplying; public bool $mandatory; public bool $hidden; public Declarer $declarer; }
  final readonly class TableJoin   { public JoinTypeEnum $type; public string $from; public string $condition;
      /** @var list<string> */ public array $requires; /** @var list<string> */ public array $parameters; }
  final readonly class ColumnDefinition { public string $alias; public string $column; public string $sql;
      /** @var list<string> */ public array $parameters; public bool $fixed; public mixed $value; public mixed $type;
      public Declarer $declarer;
      /** @return list<string> the aliases its SQL references */ public function aliases(): array; }
  ```
  A fixed value's `sql` is the bare placeholder `:v` (bound as `:v_<alias>_<column>` at compile time).
  `build()` rejects with a `TableCatalogError`: an invalid or duplicate alias or the alias `main`; an invalid table
  or column name; a join without a condition; an unknown from-alias or `requires` alias; a cycle; a mandatory alias
  that is not outer-joinable; a second definition of a column (compared case-insensitively); a definition with
  neither or both of `expression()`/`value()`; a definition for an unknown alias; an undeclared `:name` used in a
  condition or expression, or a declared one that is not used; an alias whose closure reaches two to-many roots; a
  definition of an outer-joinable alias' column that references a to-many alias; a definition of a to-many alias'
  column that references an alias of another to-many root.

- [ ] **Step 1: Write the failing tests** — `TableCatalogBuilderTest`:
  - `testMainIsAlwaysPresent` — `ofMain('tl_news')`: `aliases() === ['main']`, `table('main') === 'tl_news'`,
    outer-joinable, no join.
  - `testDeclaresAJoinWithItsFlags` — INNER, from, requires, parameters, hidden, mandatory read back.
  - `testDriverAndEventDeclarationsCarryTheirDeclarer` — one alias through the builder, one through `forEvent()`.
  - `testEffectiveCardinality` — `rel` multiplying from `main`, `tags` single-valued from `rel`, `archive`
    single-valued from `main`: `isOuterJoinable` is true for `archive` only; `toManyRoot('tags') === 'rel'`,
    `toManyRoot('rel') === 'rel'`, `toManyRoot('archive') === null`; `closure('tags') === ['rel']`.
  - `testRequiresCountsForTheCardinality` — a single-valued alias from `main` that `requires` a multiplying one is
    to-many.
  - `testDefinitionsAreFoundCaseInsensitively` — `define('main', 'Title')`; `definition('main', 'title')` returns it
    with `column === 'Title'`.
  - `testAFixedValueIsADefinitionWithoutSqlFromTheCaller` — `value(5)`: `fixed === true`, `value === 5`,
    `aliases() === []`.
  - `testADefinitionKnowsTheAliasesItReferences` — `IFNULL(physical(translation.t), physical(main.t))` →
    `['translation', 'main']`.
  - one `test…IsRejected` per rule of the list above, each expecting `TableCatalogError` (duplicate alias, second
    definition also when the driver and the event define the same column, mandatory multiplying, unknown from-alias,
    cycle, undeclared parameter, two to-many roots in one closure, an outer definition referencing a to-many alias,
    a to-many definition referencing another root).
- [ ] **Step 2: Run** `make test tests/Query/Catalog` — fails: classes missing.
- [ ] **Step 3: Implement** the value objects, the interfaces and `TableCatalogBuilder`. The two declaration
  objects behind `join()` and `define()` are private to the builder's file set (final, `@internal`).
- [ ] **Step 4: Run** the end-of-task commands.
- [ ] **Step 5: Commit** — `feat(query): add the table catalog and its builder`

---

### Task 4: The catalog in the list's lifecycle

Spec: §1 (who declares it, where it lives, bundled declarations), §9 (catalog hooks fail the build), §10
(`with*()` carry the catalog), D11.

**Files:**
- Create: `src/Query/Catalog/TableCatalogContext.php`, `src/Query/Catalog/Factory/TableCatalogFactory.php`,
  `src/Event/ListDriverBuildTableCatalogEvent.php`,
  `src/EventListener/NamedDispatch/ListDriverBuildTableCatalogListener.php`
- Modify: `src/Contract/ListDriver/BuildQueryContract.php`, `src/List/Driver/AbstractListDriver.php`,
  `src/List/Driver/NewsListDriver.php`, `src/Integration/ContaoCalendar/ListDriver/EventsListDriver.php`,
  `src/List/ListCompound.php`, `src/List/Factory/ListCompoundFactory.php`
- Test: `tests/Query/Catalog/TableCatalogFactoryTest.php`, `tests/List/ListCompoundTest.php`,
  `tests/List/ListCompoundFactoryTest.php`; follow: `tests/Engine/EnginePipelineTrait.php`,
  `tests/Reference/BundledListsTrait.php` and every other construction of `ListCompoundFactory`

**Interfaces:**
- Consumes: Task 3.
- Produces:
  ```php
  // BuildQueryContract — added; buildTableRegistry()/buildBaseQuery() stay until Task 12
  public function buildTableCatalog(TableCatalogBuilderInterface $builder, TableCatalogContext $context): void;

  final readonly class TableCatalogContext {
      /** @param array<string, mixed> $config the list's resolved config */
      public function __construct(public string $type, public string $dc, public array $config) {}
  }
  final readonly class TableCatalogFactory {
      public function __construct(private EventDispatcherInterface $eventDispatcher) {}
      /** @throws FlareException from the hook or a listener, unwrapped */
      public function create(ListDriverInterface $driver, string $type, string $dc, array $config): TableCatalog;
  }
  final class ListDriverBuildTableCatalogEvent {
      public function __construct(
          public readonly TableDeclarationBuilderInterface $builder,
          public readonly TableCatalogContext $context,
      ) {}
  }
  // ListCompound: last constructor parameter `?TableCatalog $catalog = null`, public property `TableCatalog $catalog`
  // (null ⇒ TableCatalog::ofMain($dc)); withFilter(), withoutFilter(), withFilters(), withFailure() carry it.
  // ListCompoundFactory: fifth constructor argument TableCatalogFactory; create() and createFromListModel() pass
  // `catalog:`.
  ```
  `TableCatalogFactory::create()`: builder for `$dc` → the driver's hook if it implements `BuildQueryContract` →
  the event with `$builder->forEvent()` → `build()`. Bundled declarations: `news_archive` (`tl_news_archive`) and
  `events_archive` (`tl_calendar`), each INNER, from `main`, single-valued, on demand, visible,
  `on("{physical(alias, 'id')} = {physical('main', 'pid')}")`.

- [ ] **Step 1: Write the failing tests**
  - `TableCatalogFactoryTest::testDriverDeclaresThenListenersExtend` — a fixture driver declaring `a`, a listener
    declaring `b`: `aliases() === ['main', 'a', 'b']`, declarers `Driver` and `Event`.
  - `…::testTheEventIsAlsoDispatchedUnderItsNamedAlias` — with the named-dispatch listener registered, a listener on
    `flare.list_driver.test_list.table_catalog` runs once; one on another type's name never.
  - `…::testADriverWithoutTheContractGetsMainOnly`.
  - `…::testAFlareExceptionFromTheHookPropagates` and `…FromAListenerPropagates` — the same instance is thrown.
  - `…::testNewsAndEventsDeclareTheirArchiveJoins` — `get('news_archive')`: table `tl_news_archive`, INNER, from
    `main`, not multiplying, not mandatory, not hidden; the same for `events_archive` / `tl_calendar`.
  - `ListCompoundTest::testAListWithoutACatalogKnowsMain`, `testFilterAndFailureCopiesCarryTheCatalog` (`withFilter`,
    `withoutFilter`, `withFilters`, `withFailure`, `whole()`, `forOutput()` return lists with the identical
    `$catalog` instance).
  - `ListCompoundFactoryTest::testBothCreationPathsBuildTheCatalog` — a driver declaring an alias: `create()` and
    `createFromListModel()` return a list whose `$catalog` has it.
- [ ] **Step 2: Run** `make test tests/Query/Catalog/TableCatalogFactoryTest.php` — fails.
- [ ] **Step 3: Implement.** `AbstractListDriver::buildTableCatalog()` is a no-op.
- [ ] **Step 4: Run** the end-of-task commands (the reference tests stay green: the old chain still reads
  `buildTableRegistry()`).
- [ ] **Step 5: Commit** — `feat(query): build the table catalog with the list compound`

---

### Task 5: The backend and Codefog read the catalog

Spec: §1 (backend consumers, bundled declarations), §9 (try/catch in backend option callbacks), D66.

**Files:**
- Create: `src/Integration/CodefogTags/TagsTables.php`,
  `src/Integration/CodefogTags/EventListener/DeclareTagsTablesListener.php`
- Modify: `src/Contao/DcaContext.php`, `src/Contao/Hook/ElementDcaHook.php`,
  `src/Contao/Callback/FlareFilter/FieldsOptionsCallbacks.php`,
  `src/Integration/CodefogTags/FilterCallback/TargetAliasCallback.php`,
  `src/Integration/CodefogTags/FilterElement/CodefogTagsChoiceFilterElement.php`
- Modify (tests): `tests/Fixture/Query/TagsTablesFixture.php` (also declares into the catalog through `TagsTables`)
- Test: `tests/Integration/CodefogTags/TagsTablesTest.php`,
  `tests/Integration/CodefogTags/FilterCallback/TargetAliasCallbackTest.php`; follow
  `tests/Contao/Callback/FlareFilter/FieldsOptionsCallbacksTest.php`, `tests/Contao/Hook/ElementDcaHookTest.php`,
  `tests/Integration/CodefogTags/FilterElement/CodefogTagsChoiceFilterElementTest.php`

**Interfaces:**
- Consumes: `ListCompound::$catalog`, `ListDriverBuildTableCatalogEvent` (Task 4).
- Produces:
  ```php
  // DcaContext: getExecutionContext() is replaced
  public function getTableCatalog(): ?TableCatalog;      // null if the list cannot be built
  /** @return array<string, string> alias => table */ public function getTables(): array;
  public function getTargetTable(): string;              // the stored target's table, else the list's dc
  // constructor parameter `\Closure $executionContextFactory` becomes `\Closure $tableCatalogFactory`

  final class TagsTables {   // the declaration alone, callable without Codefog
      /** @return array{joinTable: string, joinAlias: string, tagsAlias: string} */
      public static function declare(TableDeclarationBuilderInterface $builder, string $table): array;
  }
  // CodefogTagsChoiceFilterElement: the constructor loses ListExecutionContextFactory;
  // getOptions(TableCatalog $catalog, ?string $targetAlias, …) — the remaining parameters unchanged
  ```
  `TagsTables::declare()` for `tl_news`: `codefog_tags_news_join` (`tl_cfg_tag_news`, LEFT, from `main`,
  **multiplying**, **hidden**, on demand, `join.news_id = main.id`) and `codefog_tags_news` (`tl_cfg_tag`, LEFT, from
  the join alias, single-valued, `tags.id = join.cfg_tag_id`). `DeclareTagsTablesListener` holds the resolution logic
  of `RegisterTagsTablesListener` (tags field, manager, the two warnings and the error), calls `TagsTables::declare()`
  and registers the `CfgTagsJoinAttribute`. `RegisterTagsTablesListener` stays until Task 12: the old chain needs
  its joins, and both write the same registry entry.

- [ ] **Step 1: Write the failing tests**
  - `TagsTablesTest::testDeclaresTheRelationAndTheTagsTable` — on a catalog of `tl_news`: both aliases as described;
    `isOuterJoinable()` false for both; `toManyRoot('codefog_tags_news') === 'codefog_tags_news_join'`;
    `visibleAliases()` holds the tags alias, not the relation.
  - `TargetAliasCallbackTest::testOffersTheTagsAliasesOfTheCatalog` — registry entries for two tables, the list's
    catalog holds one: one option, labelled `<alias> [tl_cfg_tag]`.
  - `CodefogTagsChoiceFilterElementTest` — `createElement()` without the factory; a new
    `testFindsTheSingleTagsRelationOfTheCatalog` for `getOptions()` / `buildChoices()` on a list whose catalog holds
    the tags alias, and one without (no choices, as today).
  - `FieldsOptionsCallbacksTest::testTargetAliasOptionsLeaveOutHiddenAliases` — `main`, `news_archive`,
    `codefog_tags_news`; not `codefog_tags_news_join`.
  - `…::testGenericFieldOptionsFollowTheStoredTargetsTable` and
    `…::testGenericFieldOptionsSurviveAListThatCannotBeBuilt` — the list build throws a `FlareException`: `[]`, no
    exception.
  - `ElementDcaHookTest` — the `DcaContext` it creates answers `getTableCatalog()`; a list that cannot be built
    gives `null` and `getTargetTable()` the model's `dc`.
- [ ] **Step 2: Run** `make test tests/Integration/CodefogTags` — fails.
- [ ] **Step 3: Implement.** No consumer in `src/Contao/` or `src/Integration/CodefogTags/` may reference
  `ListExecutionContext` or `ListExecutionContextFactory` afterwards:
  `grep -rn 'ListExecutionContext' src/Contao src/Integration/CodefogTags` prints nothing.
- [ ] **Step 4: Run** the end-of-task commands.
- [ ] **Step 5: Commit** — `refactor(query): read the table catalog in the backend and the Codefog integration`

---

### Task 6: The driver query hook

Spec: §2 (the hook, its defaults), §4 (parameters, ownership), §9, D3, D4, D12, D28, D40.

**Files:**
- Create: `src/Query/{ListQueryContext,ListQueryBuilderInterface,QueryParameterBuilderInterface,ListQueryBuilder,
  QueryBlocks,ListFailure}.php`, `src/Query/Factory/QueryBlocksFactory.php`,
  `src/Event/ListDriverBuildQueryEvent.php`, `src/EventListener/NamedDispatch/ListDriverBuildQueryListener.php`,
  `src/Exception/QueryCompileError.php`
- Modify: `src/Contract/ListDriver/BuildQueryContract.php`, `src/List/Driver/AbstractListDriver.php`
- Test: `tests/Query/ListQueryBuilderTest.php`, `tests/Query/Factory/QueryBlocksFactoryTest.php`

**Interfaces:**
- Consumes: `TableCatalog`, `Declarer`, `ColumnToken`.
- Produces:
  ```php
  // BuildQueryContract — added
  public function buildQuery(ListQueryBuilderInterface $builder, ListQueryContext $context): void;

  final readonly class ListQueryContext { public function __construct(public ListCompound $list) {} }

  interface QueryParameterBuilderInterface {
      public function joinParameter(string $alias, string $name, mixed $value, mixed $type = null): static;
      public function columnParameter(
          string $alias, string $column, string $name, mixed $value, mixed $type = null,
      ): static;
  }
  interface ListQueryBuilderInterface extends QueryParameterBuilderInterface {
      /** A base condition, AND-ed with the filters. Physical columns only.
       *  @param array<string, mixed> $parameters @param array<string, mixed> $types */
      public function where(string $sql, array $parameters = [], array $types = []): static;
      public function physical(string $alias, string $column): string;
  }
  final class ListQueryBuilder implements ListQueryBuilderInterface {
      public function __construct(TableCatalog $catalog, Declarer $declarer = Declarer::Driver);
      public function forEvent(): QueryParameterBuilderInterface;
      public function build(): QueryBlocks;
  }
  final readonly class QueryBlocks {
      /** @var list<array{sql: string, parameters: array<string, mixed>, types: array<string, mixed>}> */
      public array $conditions;
      public function hasJoinParameter(string $alias, string $name): bool;
      /** @return array{mixed, mixed} value and type */
      public function joinParameter(string $alias, string $name): array;
      public function hasColumnParameter(string $alias, string $column, string $name): bool;
      /** @return array{mixed, mixed} value and type */
      public function columnParameter(string $alias, string $column, string $name): array;
  }
  final class ListDriverBuildQueryEvent {
      public function __construct(
          public readonly QueryParameterBuilderInterface $builder,
          public readonly ListQueryContext $context,
      ) {}
  }
  final readonly class QueryBlocksFactory {
      public function __construct(private EventDispatcherInterface $eventDispatcher, private LoggerInterface $logger) {}
      /** @throws FilterException a list-level failure ({@see ListFailure::wrap()}) */
      public function create(ListCompound $list): QueryBlocks;
  }
  final class ListFailure {
      /** '[FLARE] The list has failed: <message>', previous: $e, source: $list->source ?? 'list inlined' */
      public static function wrap(\Exception $e, ListCompound $list, string $method): FilterException;
  }
  ```
  `joinParameter()`/`columnParameter()` throw a `QueryCompileError` for an unknown alias or definition, for one
  declared by the other `Declarer` (the driver cannot fill an integration's parameter and vice versa), for a name
  that was not declared, and for a second value. `QueryBlocksFactory::create()`: the driver's hook if it implements
  the contract → the event with `forEvent()` → `build()`; any `\Exception` from the hook or a listener becomes
  `ListFailure::wrap()` (one that is no `FlareException` is logged as an error first); an `\Error` escapes.

- [ ] **Step 1: Write the failing tests**
  - `ListQueryBuilderTest::testCollectsBaseConditionsInCallOrder`.
  - `…::testFillsADeclaredJoinParameter` and `…ADeclaredColumnParameter` — read back through `QueryBlocks`.
  - `…::testAnUndeclaredParameterIsAnError`, `…::testASecondValueIsAnError`,
    `…::testTheDriverCannotFillAnIntegrationsParameter`, `…::testAnIntegrationCannotFillTheDriversParameter` — each
    `QueryCompileError`.
  - `QueryBlocksFactoryTest::testADriverWithoutTheContractContributesNothing` — no conditions, no parameters.
  - `…::testTheHookRunsOnceThenTheEvent` — call order `hook, event`; the event is also dispatched as
    `flare.list_driver.test_list.build_query`.
  - `…::testAnExceptionFromTheHookIsAListLevelFailure` — a `FlareException` and a `\RuntimeException` each become a
    `FilterException` whose message starts with `[FLARE] The list has failed: ` and whose `previous` is the thrown
    one; the `\RuntimeException` is logged as an error.
  - `…::testAnExceptionFromAListenerIsAListLevelFailure`.
  - `…::testAnErrorEscapes` — a `QueryCompileError` from the hook is thrown as it is.
- [ ] **Step 2: Run** `make test tests/Query/ListQueryBuilderTest.php` — fails.
- [ ] **Step 3: Implement.** `AbstractListDriver::buildQuery()` is a no-op.
- [ ] **Step 4: Run** the end-of-task commands.
- [ ] **Step 5: Commit** — `feat(query): add the driver query hook and its parameter event`

---

### Task 7: The seam — `column()` records names and defers its SQL

Spec: §5 (all of it), §7 (invocation result), §9, D24, D65, D66; Review Focus 5.

**Files:**
- Create: `src/Query/FilterInvocation.php`
- Modify: `src/Query/FilterConditionsBuilder.php`, `src/Query/FilterConditions.php`,
  `src/Query/Executor/FilterInvoker.php`, `src/Query/Executor/ListQueryDirector.php`,
  `src/Filter/Factory/FilterEffectBuilderFactory.php`, `src/Filter/Factory/FilterEffectFactory.php`,
  `src/EventListener/QueryStructModifier/ConditionsModifierListener.php` (temporary glue),
  `src/Contao/Inspection/Inspector/FilterInspector.php`
- Test: `tests/Query/FilterConditionsBuilderTest.php` (create if missing), `tests/Query/Executor/FilterInvokerTest.php`,
  `tests/Query/Executor/ListQueryDirectorTest.php`, `tests/Filter/Predicate/TimeWindowPredicateTest.php`, the
  inspector's test under `tests/Contao/Inspection/`

**Interfaces:**
- Consumes: `ColumnToken`, `ListCompound::$catalog`.
- Produces:
  ```php
  // FilterConditionsBuilder — signatures unchanged
  public function column(string $column): string;   // returns ColumnToken::name($this->alias(), $column), records it
  public function build(?string $prefix): FilterConditions;   // hands the recorded names on

  // FilterConditions
  public function __construct(
      string $targetAlias, string $sql, array $params, array $types, array $names = [],
  );
  /** @return list<string> 'alias.column', distinct, in recording order */ public function getNames(): array;
  /** @return list<string> the target alias, then the aliases of the names, distinct */
  public function getReferences(): array;
  public function prefixed(string $prefix): self;   // the parameter re-keying build() does today

  final readonly class FilterInvocation {
      /** @param list<FilterConditions> $conditions one per proposition, in the formula's order, unprefixed */
      public function __construct(public FilterEffect $effect, public array $conditions) {}
  }
  // FilterInvoker
  public function invoke(ElementContext $context, ?ValueInterface $value): FilterInvocation;
  // FilterEffectBuilderFactory::resolveTargetAlias(ElementContext): string becomes public;
  // FilterEffectFactory::resolveTargetAlias(ElementContext): string delegates to it.
  // ListQueryDirector
  /** @return list<FilterInvocation> one per filter, in the list's order */
  public function invokeFilters(ListQueryConfig $options): array;
  ```
  `FilterInvoker::invoke()` first resolves the filter's effective target (after the stopgap) and throws a
  `FilterException` — message `The target alias "<alias>" is not a table of this list.`, wrapped with the filter's
  source like every filter failure — if `$context->list->catalog` does not have it, **before** `buildEffect()`. A
  proposition whose own target alias is not in the catalog throws the same exception before its predicate runs.
  **Temporary:** `ListQueryDirector::createQueryBuilder()` flattens the invocations and prefixes them
  `"{$f}_{$p}"` (rewritten in Task 10); `ConditionsModifierListener` replaces every token with the quoted
  `alias.column` through its connection (deleted with the listener in Task 12), so the old chain keeps producing
  today's SQL.

- [ ] **Step 1: Write the failing tests**
  - `FilterConditionsBuilderTest::testColumnReturnsATokenAndRecordsTheName` — builder on `news_archive`:
    `column('title') === '{{news_archive.title}}'`; `build(null)->getNames() === ['news_archive.title']`; a name used
    twice is recorded once.
  - `…::testAnInvalidColumnStillThrowsAFilterException` — `column('a b')`.
  - `…::testReferencesAreTheTargetAliasAndTheNamesAliases` — a builder on `main` that recorded nothing:
    `getReferences() === ['main']`; hand-made conditions on `main` with names of `rel` and `tags`:
    `['main', 'rel', 'tags']`.
  - `…::testPrefixedRekeysParametersAndLeavesTokensAlone` — `{{main.a}} = :v` with `v => 1`, `prefixed('2_1')`:
    SQL `{{main.a}} = :_2_1_v`, params `['_2_1_v' => 1]`, the names unchanged.
  - `…::testTokenLookingValuesStayBoundValues` (Review Focus 5) — the keywords predicate with the value
    `{{main.password}}`: the SQL's tokens are exactly those of the configured columns, the value appears only in the
    parameters; after `ColumnToken::replace()` the parameter is unchanged.
  - `FilterInvokerTest::testReturnsTheEffectAndOneConditionsPerProposition`.
  - `…::testAStaleTargetFailsBeforeTheEffectIsBuilt` — a targeted type with `targetAlias: 'gone'`: `FilterException`,
    the element's `buildEffect()` was never called; the same with value `null`.
  - `…::testATypeWithoutIsTargetedIsStillForcedToMain` — `targetAlias: 'gone'` on an untargeted type: no exception,
    the conditions' target is `main`.
  - `…::testAStalePerPredicateTargetFailsItsProposition` — an element adding a predicate with `$targetAlias: 'gone'`.
  - `ListQueryDirectorTest` — the existing value/role tests on the new return type; new
    `testAStaleTargetFailsAControlledFilterAlsoOnTheRetry` (a controlled filter with a submitted value: the retry
    with `null` throws too, no warning is logged) and `testAnAbortingFilterStillStopsTheInvocation`.
  - inspector test: `testAStaleTargetIsReportedAsBroken`.
  - `TimeWindowPredicateTest` — its SQL assertions compare the token (`CAST({{main.startTime}} AS SIGNED)`).
- [ ] **Step 2: Run** `make test tests/Query` — fails.
- [ ] **Step 3: Implement.** Before changing `column()`, confirm no caller inspects its return value:
  `grep -rn "column(" src/Filter/Predicate src/Query src/Integration | grep -vE '\$builder->column\(|function column'`
  must show only string interpolation and `expr()` arguments.
- [ ] **Step 4: Run** the end-of-task commands — the reference tests are green through the temporary glue.
- [ ] **Step 5: Commit** — `feat(query): record the names a proposition uses and defer their SQL`

---

### Task 8: The compile step — conditions, `EXISTS`, activation, parameters

Spec: Overview steps 3–5, §1 (multiplying aliases and `EXISTS`, outer join activation), §3 (applied wherever a column
is resolved, case-insensitive lookups), §4, §9, D21, D25, D29, D59, D60.

**Files:**
- Create: `src/Query/ColumnList.php`, `src/Query/ListQueryBuild.php`, `src/Query/Executor/ListQueryCompiler.php`,
  `src/Exception/UnboundParameterError.php`
- Create (tests): `tests/Query/Executor/CompilerFixtureTrait.php`
- Test: `tests/Query/ColumnListTest.php`, `tests/Query/Executor/ListQueryCompilerBuildTest.php`

**Interfaces:**
- Consumes: Tasks 2, 3, 6, 7 (`SchemaReaderInterface`, `TableCatalog`, `QueryBlocks`, `FilterInvocation`,
  `FilterConditions`, `ColumnToken`).
- Produces:
  ```php
  final readonly class ColumnList {
      /** @param array<string, string> $schema name => raw type  @param array<string, ColumnDefinition> $definitions
       *  @throws FlareException if neither the schema nor a definition gives the column `id` */
      public static function of(string $alias, array $schema, array $definitions): self;
      /** @return list<string> the schema's columns in table order, then the added keys in declaration order */
      public function keys(): array;
      /** The key in the list's spelling (the schema's for a schema column); null if it is no column of the list. */
      public function find(string $column): ?string;
      /** The SQL of a key: its definition's, else the physical token. */
      public function sql(string $key): string;
      public function definition(string $key): ?ColumnDefinition;
  }
  final readonly class ListQueryBuild {   // @internal — read by ListQueryCompiler::entries()/count() only
      public ListCompound $list; public ColumnList $columns; public QueryBlocks $blocks;
      /** @var list<string> finished SQL, AND-ed */ public array $where;
      /** The outer activation set in join order, conditions finished.
       *  @var list<array{alias: string, table: string, type: JoinTypeEnum, on: string}> */
      public array $joins;
      /** @var array<string, mixed> */ public array $parameters; /** @var array<string, mixed> */ public array $types;
      /** @return list<string> */ public function joinAliases(): array;
  }
  final class ListQueryCompiler {
      public const RECORD_KEY = '_flare_record';
      public function __construct(Connection $connection, SchemaReaderInterface $schema, LoggerInterface $logger);
      /** @param list<FilterInvocation> $invocations one per filter, in the list's order  @param list<int>|null $ids
       *  @throws FlareException a failing schema read  @throws QueryCompileError|UnboundParameterError */
      public function build(
          ListCompound $list, QueryBlocks $blocks, array $invocations, ?array $ids = null,
      ): ListQueryBuild;
  }
  ```
  `CompilerFixtureTrait`: the SQLite connection and rows of `BundledListsTrait` plus `tl_user(id, name)`,
  `tl_archive_tag(archive_id, tag_id)`, `tl_cat_news(cat_id, news_id)`; `createCatalog(): TableCatalog` for
  `tl_news` with `news_archive` (INNER), `archive_owner` (`tl_user`, LEFT from `news_archive`), `rel`
  (`tl_cfg_tag_news`, multiplying, hidden), `tags` (`tl_cfg_tag`, LEFT from `rel`), `cats` (`tl_cat_news`,
  multiplying), `archive_tags` (`tl_archive_tag`, multiplying, from `news_archive`); `conditions(string $target,
  string $sql, array $params = [], string ...$names): FilterConditions`; `invocation(FilterConditions ...$c):
  FilterInvocation`; `idsOf(ListQueryBuild): list<int>` — runs `SELECT main.id FROM … <joins> WHERE …` from the
  build's public properties (its joins are finished parts), ordered by id, so this task needs no `entries()`.

`build()`, in this order — the algorithm the signature and the tests do not determine:

1. `columns` = `ColumnList::of('main', $schema->columns($list->dc), $catalog->definitions('main'))`.
2. Each filter `f`, each of its conditions `p`: `prefixed("{$f}_{$p}")`. Its to-many roots are the distinct
   `toManyRoot()` of its `getReferences()`: none → an *outer* proposition; one → it belongs to the group
   `(f, root)`; two or more → `QueryCompileError`.
3. Names become SQL. In the outer scope a name `alias.column` is the alias' definition if one is declared (its
   physical tokens quoted), else the quoted column — for `main` in the schema's spelling when the column list knows
   it, otherwise as written. Inside a group, a to-many alias' name resolves the same way within the subquery, and an
   outer-joinable alias' name resolves as in the outer scope and makes that alias an **anchor**. Every definition
   used is remembered: its aliases are referenced like the proposition's own, and its parameters and fixed value
   must be bound (step 7).
4. A group becomes `EXISTS (SELECT 1 FROM <root table> <root> <joins> WHERE <root's join condition> AND (<p>) …)`:
   the joins are the to-many aliases the group's propositions and their definitions reference, closed over
   from-alias and `requires`, **never beyond the root**, each with its declared type, in catalog order. Propositions
   with empty SQL add nothing; a group in which every proposition is empty yields no `EXISTS`. In both cases the
   group's anchors — the root's from-alias and `requires`, and every outer-joinable alias its correlation or its
   propositions reference — are activated.
5. Base conditions: physical tokens quoted; an unknown or to-many alias in one is a `QueryCompileError`; their
   aliases are activated. Ids: `<quoted main.id> IN (:flare_ids)`.
6. The activation set: the mandatory aliases ∪ the outer-joinable references of every proposition (also of one
   without SQL) ∪ all anchors ∪ the aliases of the definitions used ∪ the aliases of the identity's definition ∪
   the base conditions' aliases — closed over from-alias and `requires`, in catalog order (a join always after
   what it needs).
7. Parameters per the scoping table: every declared parameter of a join in the activation set or inside an
   `EXISTS`, and of a definition used, needs a value in `$blocks` — else `UnboundParameterError`. Parameters of
   joins and definitions nothing uses are ignored.

- [ ] **Step 1: Write the failing tests** — `ListQueryCompilerBuildTest` (ids from the fixture rows of Task 1):
  - `testAnOuterPropositionStaysInTheOuterWhere` — `{{main.published}} = :v` (`'1'`): ids `1,2,3,5`; `where` holds
    no `EXISTS`; `joinAliases() === []`.
  - `testAToManyPropositionBecomesOneCorrelatedExists` — target `tags`, `{{tags.id}} IN (:ids)` with `[1]`: ids
    `1,3`; one `where` part starting `EXISTS (SELECT 1 FROM tl_cfg_tag_news rel LEFT JOIN tl_cfg_tag tags ON`;
    `joinAliases() === []`.
  - `testPropositionsOfOneFilterShareTheExistsOfTheirComponent` — one filter, a proposition on `rel` and one on
    `tags`: exactly one `EXISTS`.
  - `testFiltersNeverShareAnExists` — two filters, tag `1` and tag `2`: two `EXISTS`, ids `1`.
  - `testARelationOnlyConditionJoinsNothingBelowTheRoot` — `{{rel.cfg_tag_id}} = 7`: ids `5`; the `EXISTS` contains
    no `JOIN`.
  - `testJoinsBelowTheRootKeepTheirDeclaredType` — one proposition naming both,
    `{{rel.cfg_tag_id}} = 7 OR {{tags.name}} = 'red'` (the literals as parameters): ids `1,3,5`.
  - `testIsNullOnAToManyAliasIsExistential` — `{{tags.id}} IS NULL`: ids `5`, not the untagged `4`.
  - `testAPropositionOverTwoToManyRootsIsRejected` — names of `tags` and `cats` → `QueryCompileError`.
  - `testTheClosureStopsAtTheToManyRoot` — a proposition naming `tags.name` and `main.published`: the `EXISTS`
    contains neither `tl_news` nor ` main ` as a table; ids are those with a red tag that are published.
  - `testAToManyDefinitionIsResolvedInsideItsExists` — `tags.name ⇒ LOWER(tags.name)`, value `RED` lower-cased by
    the test: the `EXISTS` contains `LOWER(`; ids `1,3`.
  - `testAnchorsOfTheCorrelationAreActivated` — target `archive_tags`: `joinAliases() === ['news_archive']`; row `5` is
    not an id.
  - `testEmptyConditionsYieldNoExistsButActivateTheirAnchors` — an empty proposition on `archive_tags`: no `EXISTS`,
    `joinAliases() === ['news_archive']`.
  - `testAPropositionWithoutSqlActivatesItsTargetAlias` — empty conditions on `news_archive`: `joinAliases() ===
    ['news_archive']`, ids `1,2,3,4`.
  - `testActivationFollowsFromAliasAndRequires` — a proposition on `archive_owner`: `joinAliases() ===
    ['news_archive', 'archive_owner']`; an alias that `requires` another activates it.
  - `testAMandatoryAliasIsAlwaysJoined`.
  - `testANameResolvesToItsDefinition` — `main.headline ⇒ UPPER(main.headline)`: `{{main.headline}} = :v` with
    `ALPHA` finds id `2`.
  - `testANameWithoutDefinitionPassesAsTheQuotedColumn` — also for a column the schema does not have: the build
    succeeds (the SQL error comes when the statement runs, as today).
  - `testColumnsAreFoundCaseInsensitively` — `{{main.HEADLINE}}` with a definition declared as `Headline`: the
    definition applies.
  - `testFilterParametersArePrefixedPerFilterAndProposition` — `parameters` holds `_1_1_v` and `_2_1_v`.
  - `testAJoinParameterIsScopedAndBound` — a mandatory `translation` join with `:lang`:
    `parameters['j_translation_lang']` is the value from the blocks.
  - `testAJoinParameterInsideSeveralExistsIsBoundOnce` — a parameterized to-many join used by two filters.
  - `testAnUnboundParameterOfAnActiveJoinIsAnError` → `UnboundParameterError`;
    `testAParameterOfAnInactiveJoinNeedsNoValue`.
  - `testADefinitionsParameterAndFixedValueAreBound` — `c_main_headline_x` and `v_main_score`.
  - `testABaseConditionIsAndedAndActivatesItsAliases` — `physical(news_archive.title) = :t`: ids `1,2`, the join
    active, the parameter `b1_t`.
  - `testABaseConditionOnAToManyAliasIsAnError` → `QueryCompileError`.
  - `testIdsRestrictOnThePhysicalId` — ids `[3, 1]`, with `main.id ⇒ main.id + 100` defined: ids `1,3`.
  - `ColumnListTest::testSchemaColumnsFirstThenAddedKeys`, `testARedefinitionKeepsTheSchemasSpellingAndPosition`
    (`define('main', 'HEADLINE')` on schema `headline`: key `headline`, in place), `testFindIsCaseInsensitive`,
    `testATableWithoutIdCannotBeListed` (→ `FlareException`), `testARedefinedIdSatisfiesTheIdentity`.
- [ ] **Step 2: Run** `make test tests/Query/Executor/ListQueryCompilerBuildTest.php` — fails.
- [ ] **Step 3: Implement** `ColumnList`, `ListQueryBuild`, `UnboundParameterError` and
  `ListQueryCompiler::build()`.
- [ ] **Step 4: Run** the end-of-task commands.
- [ ] **Step 5: Commit** — `feat(query): compile filter conditions into the outer where and correlated subqueries`

---

### Task 9: The compile step — Entries, Count, sorting

Spec: Overview steps 6–7, §2 (Count, identity), §3 (the column list, `meta.modelRef`), §6, D15, D16, D26, D34, D37,
D39, D41, D58; Review Focus 1 and 3.

**Files:**
- Modify: `src/Query/Executor/ListQueryCompiler.php`, `src/Sort/SortOrder.php`
- Test: `tests/Query/Executor/ListQueryCompilerStatementTest.php`, `tests/Sort/SortOrderTest.php` (create if
  missing)

**Interfaces:**
- Consumes: `ListQueryBuild` (Task 8), `SortOrderSequence`.
- Produces:
  ```php
  // ListQueryCompiler
  public function entries(
      ListQueryBuild $build, ?SortOrderSequence $order = null, ?int $limit = null, int $offset = 0,
  ): QueryBuilder;
  public function count(ListQueryBuild $build): QueryBuilder;

  // SortOrder — a key is not necessarily a column
  public static function of(string $alias, string $column, string $direction = self::ASC): self;   // key 'alias.column'
  public static function ofKey(string $key, string $direction = self::ASC): self;                  // any non-empty key
  public function key(): string;
  public function isColumn(): bool;        // the key matches ^[A-Za-z_]\w*\.[A-Za-z0-9_]+$
  public function getAlias(): ?string;     // null unless isColumn()
  public function getColumn(): ?string;
  ```
  `getQualifiedColumn()` stays until Task 12 (the old `OrderModifierListener` reads it). The stored `sortSettings`
  format and `SortOrderSequenceFactory` are untouched. **Key format:** a column key never contains `:`; the next
  PR's hint keys always will, so no stored key needs migrating.

  `entries()`: one select part per key of the column list, `<sql> AS <quoted key>` (the identity is the key `id`);
  under a redefined `main.id` additionally the physical `main.id AS "_flare_record"`; the build's joins with their
  declared types; then the closure of every alias a projected definition or a resolved sort key references that is
  not in the build's set — **each of them, ancestors included, as a LEFT join**; the parameters of joins and
  definitions only Entries uses; `ORDER BY` the resolved keys, then the physical `main.id ASC`; limit and offset.
  A sort key is resolved when it is a column key, its alias is in the catalog and outer-joinable, and its column is
  a key of the alias' column list (`main`: the build's; another alias: its table's schema ∪ its definitions) — its
  SQL is the definition or the quoted column. Anything else is skipped with a warning naming the key and the
  reason; so is a key whose alias' schema cannot be read. `count()`:
  `SELECT COUNT(*) FROM (SELECT 1 FROM <main> <the build's joins> WHERE <the build's where>) t` with the build's
  parameters — no column list, no identity, no `main.id`, no order, no limit.

- [ ] **Step 1: Write the failing tests** — `ListQueryCompilerStatementTest` (executed on SQLite):
  - `testTheProjectionListsTheSchemaColumnsInTableOrder` — the first row's keys are exactly the schema's column
    names in order; an added key `score` (fixed value `5`) comes last with the bound value.
  - `testSchemaColumnsAreQuotedAndKeepTheirSpelling` (Review Focus 1) — a table with the columns `id`, `Title`,
    `order`, `key`: the statement runs, the row's keys are `id`, `Title`, `order`, `key`; `SortOrder::of('main',
    'title')` sorts by `Title`.
  - `testARedefinedColumnIsProjectedUnderItsKey` — `main.headline ⇒ UPPER(main.headline)`: `row['headline'] ===
    'CHARLIE'` for id `1`.
  - `testAColumnOfAJoinedAliasAsAKeyJoinsItLeft` — `main.archiveTitle ⇒ news_archive.title`: the SQL contains
    `LEFT JOIN tl_news_archive`; five rows, row `5` with `archiveTitle === null`; `count()` is `5` and its SQL has
    no `JOIN`.
  - `testAProjectionOnlyPathIsLeftWithItsAncestors` — `main.ownerName ⇒ archive_owner.name`: both joins LEFT, five
    rows, `count()` `5` (D58).
  - `testAnActiveInnerJoinStaysInnerUnderAProjectedChild` — the same definition plus a proposition on
    `news_archive`: `INNER JOIN tl_news_archive`, `LEFT JOIN tl_user`, four rows, `count()` `4`.
  - `testTheIdentityIsNeverOverridden` — `main.id ⇒ main.id + 100`: `row['id']` is `101`, `row['_flare_record']`
    is `1`.
  - `testTheRecordKeyIsSelectedOnlyUnderARedefinedIdentity` — without the definition no row has `_flare_record`.
  - `testThereIsNoGrouping` — the SQL of `entries()` and `count()` contains no `GROUP BY`, also with a tags filter.
  - `testTheTieBreakerIsThePhysicalId` — sort `main.date DESC`: ids `5,1,3,4,2` (rows `3` and `4` tie on `200`);
    unsorted: `1,2,3,4,5`.
  - `testASortKeyResolvesThroughItsDefinition` — sort by `main.headline` under `LOWER(main.headline)`: `2,3,1,4,5`.
  - `testASortOnlyJoinIsLeftWithItsAncestors` — sort `archive_owner.name ASC`: five rows; `count()` unchanged and
    without a `JOIN`.
  - `testUnresolvableSortKeysAreSkippedWithAWarning` — one sequence with `gone.x`, `main.nope`, `tags.name` (a
    to-many alias), `ofKey('hint:score')` and `main.headline`: the order is that of `main.headline` alone; four
    warnings, each naming its key.
  - `testCountWrapsTheEntriesQuery` — the SQL starts with `SELECT COUNT(*) FROM (SELECT 1 FROM`, ends with `) t`,
    holds no `ORDER BY` and no `LIMIT`; `fetchOne()` equals the number of rows of `entries()`.
  - `testEntriesAndCountShareTheActivationSet` — an archive filter: both statements `INNER JOIN tl_news_archive`.
  - `testEntriesAndCountAgreeWithArrayParametersInsideExists` (Review Focus 3) — two filters, each
    `{{tags.id}} IN (:ids)` with two ids (`ArrayParameterType::INTEGER`): both statements execute; the count equals
    the number of entries.
  - `testADefinitionOnlyTheProjectionUsesBindsInEntriesOnly` — `count()`'s parameters do not hold `c_main_x_p`;
    `entries()`' do; without a value `entries()` throws `UnboundParameterError` and `count()` does not.
  - `testLimitAndOffsetApplyToEntriesOnly`.
  - `testAStoredKeyWithoutAnAliasSortsByMain` — `SortOrderSequenceFactory::createFromSettings()` with the bare
    column `headline`: the statement orders by the quoted `main.headline`.
  - `SortOrderTest::testAColumnKeyKnowsItsAliasAndColumn`, `testAnyOtherKeyIsNoColumn` (`ofKey('hint:score')`:
    `isColumn()` false, alias and column `null`, `key()` unchanged), `testSerializationKeepsTheKey`.
- [ ] **Step 2: Run** `make test tests/Query/Executor/ListQueryCompilerStatementTest.php` — fails.
- [ ] **Step 3: Implement** `entries()`, `count()` and the `SortOrder` generalization.
- [ ] **Step 4: Run** the end-of-task commands.
- [ ] **Step 5: Commit** — `feat(query): derive entries and count from one query build`

---

### Task 10: The switch — the director, the loaders and the entries run on the new build

Spec: Overview, §2 (purpose, reader queries, the lookup by ids, the shared build), §3 (`meta.modelRef`), §9, §10,
D12, D28, D35, D41; goal 11; Review Focus 2 and 4.

**Files:**
- Create: `src/Query/QueryPurpose.php`
- Modify: `src/Query/ListQueryConfig.php`, `src/Query/Executor/ListQueryDirector.php`,
  `src/Engine/Loader/{InteractiveLoader,AggregationLoader,ValidationLoader}.php`,
  `src/Engine/Intent/ValidationIntent.php` (no `PaginatedIntentInterface`, no paginator config),
  `src/Engine/ListEntry/{EntryCollector,EntryLookup}.php`, `src/List/Entry/EntryCollection.php`,
  `src/Integration/ContaoCalendar/Loader/{EventsInteractiveLoader,EventsAggregationLoader}.php` (config only)
- Modify (tests): `tests/Engine/EnginePipelineTrait.php`, `tests/Reference/BundledListsTrait.php`,
  `tests/Fixture/Query/TagsTablesFixture.php` (catalog only), `tests/Reference/BundledListsReferenceTest.php`
- Test: `tests/Query/Executor/ListQueryDirectorTest.php`, `tests/Engine/Loader/ValidationLoaderTest.php`,
  `tests/Engine/Projector/InteractiveProjectorTest.php`, `tests/Engine/ListEntry/{EntryLookupTest,
  EntryCollectorTest}.php`, `tests/List/Entry/EntryCollectionTest.php`, `tests/Contao/Reader/ReaderResolverTest.php`;
  follow `tests/Engine/View/InteractiveViewTest.php`, `tests/Contao/Hook/BreadcrumbHookTest.php`, the reader
  controller's test

**Interfaces:**
- Consumes: Tasks 6–9.
- Produces:
  ```php
  enum QueryPurpose { case Entries; case Count; }

  final readonly class ListQueryConfig {
      /** @param array<string, ?ValueInterface> $filterValues  @param list<int>|null $ids */
      public function __construct(
          public ListCompound $list,
          public array $filterValues = [],
          public QueryPurpose $purpose = QueryPurpose::Entries,
          public ?array $ids = null,
          public ?SortOrderSequence $order = null,
          public ?int $limit = null,
          public int $offset = 0,
      ) {}
      public function with(…): self;        // one nullable argument per property
      public function buildKey(): string;   // the filter values' fingerprints by alias (sorted), and the ids
  }
  final class ListQueryDirector implements ResetInterface {
      public function __construct(
          private QueryBlocksFactory $queryBlocksFactory, private FilterInvoker $filterInvoker,
          private ListQueryCompiler $compiler, private LoggerInterface $logger,
      ) {}
      /** null if a filter aborted. @throws FilterException the list has failed, a filter failed closed, or a
       *  per-request hook or the schema read failed (list-level)  @throws FlareException */
      public function createQueryBuilder(ListQueryConfig $config): ?QueryBuilder;
      /** @return list<FilterInvocation> */ public function invokeFilters(ListQueryConfig $options): array;
  }
  // EntryCollection
  public static function forTable(
      string $table, array $rows, ?\Closure $linker = null, ?string $recordKey = null,
  ): self;
  ```
  `createQueryBuilder()`: the list's failures first (unchanged) → the memoized build
  (`QueryBlocksFactory::create()` → `invokeFilters()` → `ListQueryCompiler::build()`; an `AbortFilteringException`
  makes it `null`, logged at debug as today; a `FlareException` that is neither a `FilterException` nor an abort —
  the schema read — goes through `ListFailure::wrap()`) → `count()` or `entries($order, $limit, $offset)` by
  purpose. Nothing modifies the returned query builder afterwards.

  Loaders: `InteractiveLoader` passes the intent's `SortOrderSequence` (`SortableIntentInterface`) and the
  paginator's items per page (`0` ⇒ `null`) and offset (`PaginatedIntentInterface`) — what `OrderModifierListener`
  and `PageModifierListener` read today. `AggregationLoader` passes `QueryPurpose::Count`. `ValidationLoader`
  passes neither order nor paging: `fetchEntryByAutoItem()` keeps its added filter and its strict comparison and
  drops the paging reset and `addOrderBy()`; `fetchEntriesByIds()` passes `ids:` and drops `andWhere()` and the
  reset. The two Events loaders only build the new config (no attributes, no order, no paging; the count fetches
  whole rows) — Task 11 removes them.

  Entries: `EntryCollector::collect()` calls `forTable(…, recordKey: ListQueryCompiler::RECORD_KEY)`; `forTable()`
  takes a row's reference id from that key and removes it from the row, and from `id` for a row that does not
  carry it; a row without `id` still throws `MissingEntryIdError`. `EntryLookup::fetch()` indexes its rows by
  `(int) ($row[RECORD_KEY] ?? $row['id'])`.

  `EnginePipelineTrait`: the connection gets a `StatementLog` (`Doctrine\DBAL\Logging\Middleware`);
  `$this->queries` is replaced by a method over the log (`SELECT`/`PRAGMA` statements naming `tl_test`); the
  director is built from `QueryBlocksFactory`, `FilterInvoker`, `ListQueryCompiler` with a `MemoizedSchemaReader`
  over `SqliteSchemaReader`; the five modifier listeners and the `ModifyListQueryStructEvent` counter go.

- [ ] **Step 1: Write the failing tests**
  - `ListQueryDirectorTest::testCountAndEntriesShareOneBuild` — a spy driver and a spy element: after a Count and
    an Entries config on the same list instance and filter values, `buildQuery()` ran once and the element's
    `buildEffect()` once.
  - `…::testBuildsAreKeptApartByListAndFilterValues` (Review Focus 4) — the same list with two value sets: two
    builds, each statement bound with its own value; two list instances on `tl_test` with different filters: each
    its own `WHERE`; after `reset()` the hook runs again.
  - `…::testAnAbortedBuildIsMemoizedAsAborted` — two calls return `null`, the aborting element ran once.
  - `…::testAFailedBuildIsNotMemoized`.
  - `…::testOrderAndSectionDoNotMakeANewBuild` — page 1 and page 2: one build.
  - `…::testAListWithFailuresIsNeverBuilt` (existing, follows).
  - `InteractiveProjectorTest::testAFailingQueryHookEndsInAFailedView` — the driver's `buildQuery()` throws a
    `FlareException`: `failed === true`, no entries, the form present; in debug mode the `FilterException` is
    rethrown.
  - `…::testUnreadableSchemaEndsInAFailedView` (Review Focus 2) — a list on a table that does not exist, and one on
    a table without `id`: a failed view, no statement but the schema read; through `ReaderResolver` the same list
    gives a resolution with a `failure`.
  - `…::testCountAndEntriesComeFromOneBuild` — a full `project()` + `getEntries()` on the pipeline: one schema read,
    one `COUNT`, one `SELECT`.
  - `ValidationLoaderTest::testTheReaderQueryIsNeverPaged` — more matching rows than any page size: all are read.
  - `…::testOfStrictlyEqualRowsTheLowestIdWins` (existing, follows — now through the tie-breaker).
  - `…::testFetchEntriesByIdsRestrictsInTheQuery` — the statement contains `IN (` and no `LIMIT`.
  - `EntryCollectionTest::testTheRecordKeyNamesTheRecordAndLeavesTheRow` — rows `['id' => 101, '_flare_record' =>
    1]`: `meta.modelRef->id` is `1`, `row` has no `_flare_record`, `row['id']` is `101`;
    `testWithoutARecordKeyTheIdIsTheRecord`.
  - `EntryLookupTest` — the counts of the table in "Shapes this plan fixes"; new
    `testALookupFindsAnEntryByItsRecordIdUnderARedefinedIdentity` (fixture driver defining `main.id ⇒ main.id +
    100`: `lookup(2)` returns the entry whose `row['id']` is `102`).
  - `ReaderResolverTest` — line 239 expects `2`.
  - `BundledListsReferenceTest` — `testTwoTagsFilters` now expects ids `1`, count `1` (goal 11, second bullet);
    every unsorted case asserts the exact order by id (goal 11, last bullet). Nothing else changes.
- [ ] **Step 2: Run** `make test tests/Query/Executor/ListQueryDirectorTest.php` — fails.
- [ ] **Step 3: Implement** in this order: `ListQueryConfig` and `QueryPurpose`; the director; the three loaders
  and `ValidationIntent`; the entries side; the two Events loaders; the trait. `LoaderFactory` and
  `AbstractProjector::createQueryBuilder()` keep their signatures.
- [ ] **Step 4: Run** the end-of-task commands. The old chain is dead code now (`ModifyListQueryStructEvent` and
  `QueryBaseInitializedEvent` are no longer dispatched); it is removed in Tasks 11 and 12.
- [ ] **Step 5: Commit** — `refactor(query): build every list query from the table catalog and one query build`

---

### Task 11: Entry expansion — Events as an expanding driver

Spec: §2a, §9 (`expandRows()` failures), D19, D36; goal 11 (counts that exceeded the entries; occurrence ties).

**Files:**
- Create: `src/Contract/ListDriver/ExpandsRowsContract.php`, `src/Engine/Loader/RowExpander.php`,
  `tests/Fixture/Query/ExpandingListDriver.php`
- Modify: `src/Engine/Loader/{InteractiveLoader,AggregationLoader}.php`, `src/Engine/Factory/LoaderFactory.php`,
  `src/Integration/ContaoCalendar/ListDriver/EventsListDriver.php`,
  `src/Integration/ContaoCalendar/Projector/EventsInteractiveProjector.php` (keeps `supports()`, `priority()`,
  `createView()`)
- Delete: `src/Integration/ContaoCalendar/Loader/` (both loaders),
  `src/Integration/ContaoCalendar/Projector/EventsAggregationProjector.php`,
  `src/Integration/ContaoCalendar/EventListener/{DoNotPaginate,CountEvents}ModifierListener.php` and their tests
- Test: `tests/Engine/Loader/RowExpanderTest.php`, `tests/Engine/Projector/ExpandingListTest.php`,
  `tests/Integration/ContaoCalendar/ListDriver/EventsListDriverTest.php`; follow the reference trait and
  `tests/Integration/ContaoCalendar/InteractiveEventsViewTest.php`

**Interfaces:**
- Consumes: `ListQueryDirector`, `ListQueryConfig::buildKey()`, `ListFailure` (Tasks 6, 10).
- Produces:
  ```php
  interface ExpandsRowsContract {
      /** The occurrence rows in their final order; a row may be annotated. Rows are passed on as they are —
       *  an expansion copies a row, it never rebuilds one.
       *  @param list<array<string, mixed>> $rows ordered by the physical main.id
       *  @return list<array<string, mixed>> */
      public function expandRows(array $rows, ListQueryContext $context): array;
  }
  final class RowExpander implements ResetInterface {
      public function __construct(private ListQueryDirector $listQueryDirector, private LoggerInterface $logger) {}
      /** The list's expanded rows for these filter values, fetched and expanded once per request; [] if a filter
       *  aborted. @param array<string, ?ValueInterface> $filterValues
       *  @throws FilterException a failing expansion (list-level)  @throws FlareException */
      public function expand(ListCompound $list, array $filterValues): array;
  }
  // LoaderFactory: third constructor argument RowExpander, handed to the interactive and the aggregation loader.
  ```
  For a list whose driver implements the contract, `InteractiveLoader::fetchEntries()` returns
  `\array_slice($expanded, $offset, $limit)` and `AggregationLoader::fetchCount()` `\count($expanded)`; a stored
  sort order is ignored. `ValidationLoader` never expands. `RowExpander` queries
  `new ListQueryConfig($list, $filterValues)` — Entries, no order, no paging — and memoizes like the director
  (list instance, `buildKey()`); any `\Exception` from `expandRows()` becomes `ListFailure::wrap()`.
  `EventsListDriver::expandRows()` flattens `groupEntriesByDate($rows)` date by date and sets
  `_flare_event_group` to the date on each occurrence row — what `EventsInteractiveLoader` did.

- [ ] **Step 1: Write the failing tests**
  - `RowExpanderTest::testFetchesAndExpandsOncePerListAndFilterValues` — two calls: one `SELECT`, one
    `expandRows()`; other filter values: a second; after `reset()` a third.
  - `…::testTheRowsReachTheDriverOrderedByIdAndUnpaged` — rows inserted out of order arrive as `1,2,3`; the
    statement has no `LIMIT`.
  - `…::testAnAbortedBuildExpandsNothing` — `[]`, `expandRows()` never called.
  - `…::testAFailingExpansionIsAListLevelFailure` — `expandRows()` throws `\RuntimeException` → `FilterException`
    starting `[FLARE] The list has failed: `.
  - `ExpandingListTest::testCountAndPageComeFromOneExpansion` — a fixture driver that doubles every row, 3 rows, 4
    per page: total `6`, page 1 four entries, page 2 two; one `SELECT` on `tl_test` for the whole `project()` +
    `getEntries()`.
  - `…::testAPageBeyondTheLastIsEmpty` — page 3: no entries, total still `6`; items per page `0`: all six.
  - `…::testOccurrencesOfOneRecordShareItsModelRef` — two entries with equal `meta.modelRef`, one entries event
    for the page.
  - `…::testTheReaderAndTheLookupDoNotExpand` — the auto-item query and `lookup([1, 2])` return one entry per
    record; `expandRows()` not called.
  - `…::testAFailingExpansionEndsInAFailedView`.
  - `EventsListDriverTest::testExpandsMultiDayAndRecurringEventsInDateOrder` — the Task 1 event rows: the occurrence
    ids and `_flare_event_group` values the reference test captured.
  - `…::testOccurrencesWithEqualTimesFollowTheId` — two events with equal start and end, passed as ids `1,2`: that
    order within the date.
- [ ] **Step 2: Run** `make test tests/Engine/Loader/RowExpanderTest.php` — fails.
- [ ] **Step 3: Implement.** The reference trait's projector registry loses `EventsAggregationProjector`; the four
  Events reference tests stay green without changing an expectation.
- [ ] **Step 4: Run** the end-of-task commands; `grep -rn 'ContaoCalendar_' src tests` prints nothing.
- [ ] **Step 5: Commit** — `refactor(query): expand event occurrences through a driver capability`

---

### Task 12: Remove the old chain

Spec: §10, goal 10, anti-goals (no shims).

**Files:**
- Delete: `src/Event/{ModifyListQueryStructEvent,QueryBaseInitializedEvent}.php`,
  `src/EventListener/QueryStructModifier/` (five listeners), `src/Query/{ListExecutionContext,TableAliasRegistry,
  SqlJoinStruct,SqlQueryStruct,QueryHelperTrait}.php`,
  `src/Query/Factory/{ListExecutionContextFactory,QueryBuilderFactory}.php`,
  `src/Integration/CodefogTags/EventListener/RegisterTagsTablesListener.php`, and the tests that cover only these
- Modify: `src/Contract/ListDriver/BuildQueryContract.php` and `src/List/Driver/AbstractListDriver.php`
  (`buildTableRegistry()` and `buildBaseQuery()` go), `src/List/Driver/NewsListDriver.php`,
  `src/Integration/ContaoCalendar/ListDriver/EventsListDriver.php`, `src/Sort/SortOrder.php`
  (`getQualifiedColumn()` goes), `src/Sort/Factory/SortOrderSequenceFactory.php`,
  `src/Filter/Element/TimeWindowFilterElement.php`, `src/Filter/Factory/FilterEffectBuilderFactory.php`,
  `src/Engine/Loader/ValidationLoader.php`, `src/Contao/Callback/FlareList/FieldsOptionsCallbacks.php` and every
  other remaining user (`TableAliasRegistry::ALIAS_MAIN` → `TableCatalog::ALIAS_MAIN`),
  `tests/Fixture/Query/TagsTablesFixture.php`, any `config/` entry naming a deleted class

**Interfaces:**
- Produces: `BuildQueryContract` with exactly `buildTableCatalog()` and `buildQuery()`.

- [ ] **Step 1: Write the failing test** — `tests/Query/RemovedQueryChainTest::testNoClassOfTheOldChainIsLeft`: for
  each class named under "Delete" above, `class_exists()` / `interface_exists()` is false; and
  `method_exists(BuildQueryContract::class, 'buildTableRegistry')` is false.
- [ ] **Step 2: Run** `make test tests/Query/RemovedQueryChainTest.php` — fails.
- [ ] **Step 3: Delete and re-point.**
- [ ] **Step 4: Run** the end-of-task commands, then
  `grep -rnE 'TableAliasRegistry|ListExecutionContext|SqlJoinStruct|SqlQueryStruct|QueryBaseInitializedEvent|ModifyListQueryStructEvent|\bQueryBuilderFactory\b|getQualifiedColumn|buildTableRegistry|buildBaseQuery|isCounting|onlyId' src tests config`
  — it prints only lines under `src/Integration/Terminal42Languages/` and of `tests/Query/RemovedQueryChainTest.php`.
- [ ] **Step 5: Commit** — `refactor(query): remove the query struct listeners and the execution context`

---

### Task 13: Expressibility proof and the bundled drivers' SQL

Spec: §8, Testing ("Expressibility proof", "Generated SQL for the bundled drivers", "The SQLite pipeline follows").

**Files:**
- Create: `tests/Fixture/Query/MultilingualListDriver.php`, `tests/Fixture/Query/OwnerIntegrationListener.php`,
  `tests/Query/ExpressibilityTest.php`, `tests/Reference/BundledListsSqlTest.php`
- Create (generated, committed): `dev/superpowers/reference/2026-12-09-query-sql-after.md`

**Interfaces:**
- Consumes: only the public API — `BuildQueryContract`, the builder interfaces, the two events, `ListCompoundBuilder`
  /`ListDriverBuildListEvent`, the engine through `EnginePipelineTrait`. The two fixtures must not import a class
  marked `@internal`, nor `TableCatalogBuilder`, `ListQueryBuilder`, `ListQueryCompiler` or `ListQueryBuild`.
- Produces:
  - `MultilingualListDriver` (type `test_ml`, table `tl_ml(id, langPid, language, alias, title, published)`):
    catalog — `translation` on `tl_ml`, LEFT, **mandatory**, single-valued,
    `translation.langPid = main.id AND translation.language = :lang`; definitions `id`, `alias`, `title` as
    `IFNULL(translation.<f>, main.<f>)`; a multiplying path `ml_rel` (`tl_ml_tag(ml_id, tag_id)`) → `ml_tags`
    (`tl_cfg_tag`). `buildQuery()` — `joinParameter('translation', 'lang', <its language>)`, the base condition
    `physical(main.langPid) = :pid` with `0`, and, when the list's config `localized` is true,
    `physical(translation.id) IS NOT NULL`. It counts its `buildQuery()` calls.
  - `OwnerIntegrationListener`: in the catalog event a join `owner` (`tl_user`, LEFT, `owner.id = main.author AND
    owner.tenant = :tenant`) and the key `main.ownerName ⇒ owner.name`; in the query event
    `joinParameter('owner', 'tenant', 1)`.
  - Rows: fallback records `1` (alias `one`, translated to `de`: record `11`, alias `eins`), `2` (alias `two`,
    untranslated), `3` (unpublished).

- [ ] **Step 1: Write the failing tests**
  - `ExpressibilityTest::testEntriesAndCountComeFromOneDriverResultAndAgree` — `project()` + `getEntries()` in
    `de`: `buildQuery()` ran once; total `2` equals the number of entries; rows carry the translated values
    (`eins`) and the fallback values (`two`).
  - `…::testNoTranslationRowIsAnEntry` — no entry's `meta.modelRef->id` is `11`.
  - `…::testTheDisplayModeComesFromTheList` — with `localized: true`: entries and count are `1`, and the reader
    does not find `two`.
  - `…::testModelRefNamesTheFallbackRecord` — the entry with `row['id'] === 11` has `meta.modelRef->id === 1`.
  - `…::testTheReaderFindsAnEntryByItsTranslatedAlias` — auto-item `eins` in `de` finds the entry;
    `ReaderUrlGenerator::generate()` for it yields `eins` again; in the fallback language `one` finds it and
    `eins` does not.
  - `…::testALookupFindsAnEntryByItsFallbackId` — `lookup(1)` in `de` returns the entry with `row['id'] === 11`;
    `lookup(11)` returns none.
  - `…::testTheLookupAndTheReaderSeeTheWholeList` — with a filter exclusive to the list view, both still find the
    entry the list view hides.
  - `…::testATagsLikeFilterAddsNoRows` — a filter on `ml_tags` for a record with two matching relation rows: one
    entry, count equal.
  - `…::testTheIntegrationsJoinAndColumnWork` — `row['ownerName']` is the owner's name; removing the
    `joinParameter()` call makes the first projection throw `UnboundParameterError` while the count still works.
  - `…::testTheFixturesUseThePublicApiOnly` — the `use` statements of both fixture files name none of the classes
    listed under "Consumes".
  - `BundledListsSqlTest::testGenericListHasNoGroupByAndNoJoin`, `testNewsJoinsItsArchiveOnlyWhenAFilterUsesIt`,
    `testEventsAreFetchedUnpagedAndOrderedById` (`ORDER BY "main"."id" ASC`, no `LIMIT`),
    `testATagsFilterIsAnExistsOverRelationAndTagsTable` (one `EXISTS`, both tables inside, no outer join),
    `testCountIsWrapped` — each on the statements the `StatementLog` recorded for a reference case.
- [ ] **Step 2: Run** `make test tests/Query/ExpressibilityTest.php` — fails where the engine cannot yet express a
  case; a failure here is a defect of Tasks 3–11 and is fixed in the class that owns it, not in the fixture.
- [ ] **Step 3: Implement** the fixtures; fix what the proof uncovers.
- [ ] **Step 4: Generate** `2026-12-09-query-sql-after.md` with `FLARE_REFERENCE_DUMP`; run the end-of-task
  commands.
- [ ] **Step 5: Commit** — `test(query): prove a multilingual driver and an integration with the public API`

---

### Task 14: Manual acceptance matrix

Spec: Testing ("Manual acceptance"). CI has no MySQL or MariaDB; this run is the user's, on their sandbox.

**Files:**
- Create: `dev/superpowers/reference/2026-12-09-query-acceptance.md`

- [ ] **Step 1: Write the checklist.** One table row per case, each with the columns *list*, *state*, *ids before*,
  *count before*, *ids after*, *count after*, *expected difference*:
  generic DC list (unsorted; sorted by a column; sorted by a column with ties; a stored sort key whose column was
  dropped); News (unfiltered; an archive-targeting filter; a list view page 2); Events (time window with and
  without recurrence; a page boundary inside one day; a to-many filter — the count now matches the entries); Codefog
  (one tags filter; two tags filters — now ANDed; `flare_equation_simple` `IS NULL` on the tags alias; a tags filter
  with many tags, list view and count); a filter of a targeted type with a stale target alias (now `list.failed`,
  the inspector shows *broken*); a table with more than 60 columns and with an `enum` column; the reader by
  auto-item for two aliases differing only by case; `flare_reader.lookup()` of related ids.
  Above the table: how to record *before* on `v0.2` and *after* on `v0.2-query`; `SELECT @@sql_mode` must contain
  `ONLY_FULL_GROUP_BY`; the run is repeated on MySQL 8 and MariaDB; the only differences allowed are those of goal
  11, quoted there.
- [ ] **Step 2: Commit** — `docs(dev): add the manual acceptance matrix of the query refactor`
- [ ] **Step 3 (user):** run the matrix on MySQL 8 and MariaDB and fill in the table. The pull request is opened
  only after every row matches its expectation.

---

### Task 15: `AGENTS.md`

Spec: §10 (Documentation).

**Files:**
- Modify: `AGENTS.md` (`CLAUDE.md` is a symlink to it)

- [ ] **Step 1: Rewrite the affected passages**
  - Vocabulary, *Intent*: it decides the order and the section shown, never what the list's entries are.
  - The execution flow: `ListCompoundBuilder` builds `ListCompound::$catalog`; the projector's loaders go through
    `ListQueryDirector` (blocks → invocations → build → Entries/Count); `RowExpander` for expanding drivers.
  - The filter execution paragraph: `FilterInvoker` returns a `FilterInvocation`; `column()` records a name and
    returns a token; a target alias missing from the catalog fails the filter whatever its value.
  - Lifecycle taxonomy: `buildTableRegistry`/`buildBaseQuery` → `buildTableCatalog`/`buildQuery`.
  - Notable subsystems: a new `src/Query/` entry (catalog, effective cardinality, column list and definitions,
    physical vs. defined columns, parameter scoping, the build memo and its key, the schema port, `QueryPurpose`,
    the error classes); `src/List/` (`$catalog`); `src/List/Entry/` (`EntryMeta::$modelRef` is the physical record;
    `forTable()`'s record key); `src/Engine/ListEntry/` (`EntryLookup` restricts in the query and indexes by the
    record id); `src/Contao/Reader/` (`ValidationLoader`: no paging, order by the tie-breaker alone); the Calendar
    integration (`ExpandsRowsContract`).
  - Event system: add `flare.list_driver.{type}.table_catalog` (`ListDriverBuildTableCatalogEvent`) and
    `flare.list_driver.{type}.build_query` (`ListDriverBuildQueryEvent`); delete the sentence that the query events
    are "left as they are until the query architecture is reworked".
  - Query safety: `ListQueryCompiler`, `TableCatalog`, tokens, bound parameters; `TableAliasRegistry` goes.
  - Key Directories: `dev/superpowers/reference/` (captured SQL and acceptance matrices of a refactor).
- [ ] **Step 2: Check** — `grep -nE 'TableAliasRegistry|ModifyListQueryStructEvent|QueryBaseInitializedEvent|buildTableRegistry|buildBaseQuery' AGENTS.md`
  prints nothing.
- [ ] **Step 3: Commit** — `docs(dev): describe the query architecture in AGENTS.md`

---

### Task 16: The docs worktree

Spec: §10 (Documentation, migration notes). Committed in `docs/` on branch `docs/main`, never in this repository.

**Files (all under `docs/docs/`):**
- Modify: `spec/query-struct.md`, `spec/filtering.md`, `spec/projection.md`, `dev/contracts/build-query-contract.md`,
  `dev/events.md`, `dev/list-types/index.md`, `dev/entries.md`, `templating.mdx`, `removed-in-v0.2.md`,
  `migrating-from-v0.1.md`

- [ ] **Step 1: Rewrite** each page for the state after this stage: the catalog and its declaration API with one
  complete driver example and one integration example (taken from the fixtures of Task 13); `buildQuery()`, base
  conditions and parameters; column definitions and `physical()`; the `EXISTS` compilation and what "to-many" means
  for a filter; Count; entry expansion; sort keys (resolvable, skipped with a warning, the tie-breaker); the two
  new events; `entry.meta.modelRef` (the physical record) and the keys of `entry.row`.
- [ ] **Step 2: Write the migration notes** in `migrating-from-v0.1.md` and `removed-in-v0.2.md`: each accepted
  change of goal 11 in the spec's wording, and for every former use of the removed events its replacement —
  conditions → a programmatic filter through `ListDriverBuildListEvent`; joins → the catalog event; projection →
  column definitions; order → an added key of `main` with the expression as its definition, named in
  `sortSettings`; grouping → not possible until derivations.
- [ ] **Step 3: Check** — `grep -rnE 'TableAliasRegistry|SqlQueryStruct|ModifyListQueryStructEvent|QueryBaseInitializedEvent|buildTableRegistry|buildBaseQuery' docs/docs`
  prints only lines of `removed-in-v0.2.md` and `migrating-from-v0.1.md`.
- [ ] **Step 4: Commit** — `git -C docs add -A && git -C docs commit -m "docs: describe the query architecture of v0.2"`
  (no trailer; not pushed).
