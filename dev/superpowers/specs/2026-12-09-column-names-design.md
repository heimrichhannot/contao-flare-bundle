# Design: column names — filters address columns by name, the target goes

Status: **stage 2 of two** of the query architecture refactor, split off on 2026-12-09 (user's decision, D64) from
`2026-11-04-query-architecture-design.md` — "the query design" below, stage 1 —, approved by the user on 2026-12-09. It
builds on stage 1 merged. Its content was decided on 2026-12-08 (user's idea: column names replace targeting) and
reviewed three times as part of the query design (two Fable 5.2 reviews on 2026-12-08, Opus 5.5 and Fable 5.2 over
the whole branch on 2026-12-09); §1–§3 are moved from there (its former §3 "Column names" and "The column listing"
and its former §5), with only the cross-references changed. New here: Intent to Approaches, the overview, §4–§7
as sections of their own, and D67. Written before stage 1 is implemented: it must be re-checked against the merged
stage 1 before it is planned, as the query design was after PRs #54 to #58. Branch: its own, off `v0.2` once stage 1
is merged (working name `v0.2-column-names`) — Claude's call. `v0.2` is the unreleased major version: breaking
changes are fine, no BC shims, no `class_alias`.

References: "query §n" names a section of the query design; a bare "§n" names a section of this document. D-numbers are
shared by both documents and each decision lives in one of them: D43–D56, D61–D63 and
D67 here, all others there. "The next PR" always means the sort-hint PR that follows both stages.

## Intent

After stage 1 the framework assembles a list's query from the driver's catalog and column list, and its compile step
already works on the **names** each proposition used. But a filter still reaches it through a **target alias**:
`tl_flare_filter.targetAlias` names one alias, `FilterConditionsBuilder::column('title')` means "`title` of my
target", only types registered with `isTargeted` honor the stored target, and all others are forced to `main` by a
stopgap in `Filter/Factory/FilterEffectBuilderFactory::resolveTargetAlias()`. Pickers read the DCA of the target's
table themselves, a wrong stored column surfaces as an SQL error when a visitor submits a value, and a list's
auto-item field silently falls back to `alias` or `id` when its stored field is gone.

What the user wants instead, and why:

- **Targeting is finished — by replacing it with column names** (deferred since `2026-10-14-filter-forms-design.md`
  §15, "to be redesigned before the v0.2 release"; revised by the user on 2026-12-08): once every key has a
  definition, a filter needs no target alias. `$builder->column('main.title')` addresses a key of the list's column
  list, `$builder->column('news_archive.title')` a column of any other alias the list offers, without adding a key for
  it. Every name is qualified, `main` included, and is stored and shown in the backend as written.
- **The list offers its columns to the backend**, each with its kind, so an element's picker asks the list ("the
  int columns") instead of reading the DCA or the database itself.
- **A wrong name fails closed and is visible**: a name an editor configured that does not resolve makes its filter
  broken — the list fails, the inspector says why — as soon as the query is built, not when a visitor happens to
  submit a value; a wrong name in code is a programming error. A list's reader URLs never change silently.
- **Stored data is converted once**: a migration qualifies every stored name; there is no second spelling to carry.

## Goals

1. **Column names instead of targets**: `FilterConditionsBuilder::column()` takes a qualified name — `main.title`
   for a key of `main`'s column list, `alias.column` for any other catalog alias, single-valued or to-many; a filter
   has no target alias (§1, §3).
2. The **column listing**: the list offers its columns with kind and cardinality to backend pickers; the elements
   that are targeted today take their options from it (§2).
3. **Declared names, checked**: every bundled element declares the names it will use; a form check before anything
   consumes a stored name, and a name check after all effects ran; a declared name that fails makes the filter
   broken and the list fail closed, any other is an `\Error` (§3).
4. **The auto-item field is declared by the driver** in the catalog and checked when the list is built; it fails
   closed instead of falling back (§3).
5. One **helper and the shared `DcaHelper` functions** convert between names and DCA fields or row keys; they take
   qualified names only (§3).
6. A **qualifying migration**: every stored name of the bundled filter types and of the list config is qualified
   once (§3).
7. **Removal of the target**: `targetAlias` and its backend field, `isTargeted`, `FilterCompound::$targetAlias`,
   `$targetingForced`, `withTargetAlias()`, the per-predicate `$targetAlias`, the stopgap, and the backend consumers
   stage 1 only re-pointed (§4, §7).
8. Once migrated, the bundled lists return the same entries, counts and order as after stage 1. Accepted exceptions,
   named in the docs' migration notes:
    - a proposition activates the joins of the names it used (§4); a filter targeted at a joined alias whose
      proposition names no column no longer activates that join — with the INNER archive joins it used to drop orphan
      rows (no bundled predicate does this; Claude's call, 2026-12-08);
    - a list with a failing filter after a filter that calls `abort()` now fails (`list.failed`) instead of showing
      no entries (§3);
    - a filter whose declared column no longer exists fails its list as soon as the query is built — today a
      controlled one renders until a visitor submits a value and only then ends in an SQL error (§3);
    - a `cfg_tags_choice` without a tags target (today it runs `main.id IN (tag ids)`) is broken (§3);
    - a generic list whose stored `fieldAutoItem` does not resolve (a field the table's DCA no longer has) fails
      closed instead of silently falling back to `alias`/`id` or ending in an SQL error; News and Events lists no
      longer read `fieldAutoItem` at all, so a stale value there cannot matter (D56). Assumed (user, 2026-12-09): on
      such a list the stored field was always `alias`, so its URLs stay; a list that stored another field — today
      every driver reads it — would move to `main.alias`;
    - a stored sort key without an alias — possible only before the migration ran or after an old version of a list
      was restored — is skipped with a warning instead of sorting by `main` (§4);
    - between deploying the code and running `contao:migrate`, every stored bare name is malformed: its filter fails
      closed, and a generic list with a bare stored `fieldAutoItem` does not build (§3).

## Non-goals

- Anything of stage 1: the catalog, the driver hooks, the `EXISTS` compilation, Count, the column list, the entry
  expansion and the sorting are built there and are not reopened beyond §4.
- Keys added by effects (derivations, e.g. a keywords filter's `score`): their API comes with the next PR. This
  stage places the name check and the backend column listing after the effects, so those keys only join them (§3,
  §5).
- Revising the bundled elements that read the list's table without a target today (`flare_archive`,
  `flare_relation_belongsTo`, `flare_dcaSelectField`, `flare_fieldValueChoice`, `flare_published`, `flare_dateRange`,
  `flare_time_window`): they keep addressing `main` (by `main.` names, §3); letting each pick its columns from the
  list's listing (e.g. the time window offering only int columns, joined ones included) is their individual revision
  after this stage (user, 2026-12-08).
- Offering columns of aliases other than `main` in the `sortSettings` backend widget (it stays `main`-only, as in
  stage 1).
- "Title or tag" in one keyword search, "tags or categories" in one proposition, and `NOT EXISTS` semantics: they
  need the explicit `exists()` helper of the next PR (query §7).
- Changing `FilterConditionsBuilder`'s condition API beyond `column()` (qualified names, §3), the predicates' SQL,
  or the filter failure semantics beyond the name check and `abort()` (D46, D51: `FilterFailure` and the retry with
  `null` stay).
- Porting the DC_Multilingual integration; under redefined columns some raw table lookups and the time window's DCA
  check see the physical column (notes for the port: §3 and query §3).
- The `ListModel` exception (`ListCompound`, `ListCompoundBuilder`, `ListCompoundFactory`, `BaseListOptions` keep
  taking a `ListModel`).
- A database service in CI.

## Anti-goals

- Two spellings side by side: reading both a bare and a qualified stored name, a fallback to `main` for a name
  without a dot, a deprecated `targetAlias` that still works. The one exception is the `equation` engine mod (D53).
- A stored value that makes a request fail with an `\Error`: no stored name reaches a throwing helper unchecked.
- A wrong name that silently addresses something else — another column, `main` instead of a joined alias, another
  auto-item field and with it other public reader URLs.
- A name check that depends on the visitor's value, on filter order or on whether a filter happened to add a
  predicate.
- Reopening stage 1's compile step, or an interface shape that forces the sort-hint PR to rebuild the invocation,
  the name check or the column listing.
- Raw, unbound values or unvalidated identifiers in SQL: a name is validated in both parts and quoted, never
  interpolated.
- Migrations that drop or delete.

## Constraints

- Stage 1 is merged; this design uses its working names (`buildTableCatalog()`, the table catalog, the column list,
  `FilterInvoker`'s invocation result) and must be re-checked against the names and shapes stage 1 actually chose.
- Project conventions (`AGENTS.md`), as in the query design's Constraints: vocabulary *Compound / Effect / Context /
  Intent*; `configure*` declarative and memoizable, `build*` per invocation, hook parameters "subject first, context
  supplementary"; event naming; the bundle catches `\Exception`, not `\Throwable`; programming errors are `\Error`s
  that escape unwrapped; `FilterException` is the public failure of a filter.
- Naming taste (user): short, sober nouns with the concrete term last; no "Setup", "Prepared*", "Assembly",
  "Environment", "Frame", "Scope", "Config". The names below are working names.
- Query safety: identifiers quoted through the connection, values bound; a column name is validated by one validator
  for both of its parts (§1); columns read from the schema are only quoted.
- MySQL 5.7/8 and MariaDB; PHP ^8.2; the migration's SQL runs on both, serialized values are rewritten in PHP.
- Migrations never delete or drop (memory `migrations-never-delete`); deletes are run only after all migrations and
  schema updates (memory `deletes-after-all-migrations`) — and the migration is guarded for the case that rule is
  broken (§3).
- Testable through public API (memory `testable-without-private-access`).
- The deploy window is real: between deploying the code and `contao:migrate` stored names are bare. Nothing may
  throw an `\Error` then; lists fail closed, and the migration notes say "deploy and migrate together".

## Approaches

The delivery was decided on 2026-12-09, together with the split (the query design's Approaches has the full
comparison): one PR for everything; **two stages with the compile step final after the first** (chosen; user, D64
and D65); two stages with a thin first one; names first on the old chain. For this stage it means: stage 1 already
records names per proposition, defers their SQL and compiles from them, so this stage swaps what goes into
`column()` and adds what depends on declared names — it does not touch how the query is compiled (§4).

Within this stage two ways were considered on 2026-12-08, when column names replaced the earlier targeting design:

- **Finish targeting, then replace it**: every element targetable, an eager target check, a migration resetting
  stale targets (the query design's superseded D5, D6, D17, D18, D22, D23, D27, D31–D33), and column names as a
  later revision. Dropped: it builds a mechanism only to remove it.
- **Column names directly** (chosen; user, D43, D47): the targeted elements are converted here, the others keep
  `main` by `main.` names and are revised one by one afterwards.

## Design

### Overview

```
after stage 1                                        after this stage
  a filter stores a target alias (honored per type)    a filter stores qualified names in its own config
  column('title') records <target alias>.title         column('main.title') records the name as written
  a proposition references target + names              a proposition references its names only
  names are substituted unchecked                      form check → every filter invoked → name check → substitution
  the first abort() stops the invocation               an abort is recorded; a failure wins over it
  pickers read the DCA of the target's table           pickers narrow the list's column listing
  the auto-item field comes from the list model        the driver declares it in the catalog; checked at the build
  stored names are bare                                qualified once by a migration
```

### 1. Column names

Decided by the user on 2026-12-08. Filters, sort keys and pickers address a column by one name; a name resolves
against the catalog and the column list of stage 1 (query §1, query §3):

- A name is **always qualified**, `alias.column` (user, 2026-12-08): `main.title`, `main.startTime`, an added key
  `main.archiveTitle` are keys of `main`'s column list; `news_archive.title`, `codefog_tags_news.id` are columns of
  other catalog aliases — one their table has in the schema, or one defined for them. A joined column is addressable
  without an added key (user); it appears in `row` only if the driver or an integration adds a key for it —
  addressable is not projected (Claude's call).
- One spelling only: a bare `title` is no name (malformed: classified by the form check if declared, else by the
  name check, §3). Stored values and the
  keys of picker options are the qualified name as written; nothing is normalized. Labels (Claude's call after the
  builder check): the pickers built on `DcaHelper::getFieldOptions()` keep theirs (`table.field`, §3); the column
  listing's label shows alias and column, its exact form is the builder's call. Allowed characters per part stay
  today's (`[A-Za-z0-9_]`, a leading digit included), checked by **one validator for both parts** (after the third
  review: today `column()` takes that set while `SortOrder` validates with `Str::isValidSqlName()`, which rejects a
  leading digit). Columns read from the schema are only quoted, never validated, so a column outside the set is
  projected but cannot be addressed by name. Names **resolve case-insensitively**, as MySQL and MariaDB
  compare column names and `DcaHelper::getColumn()` does: `main.Title` finds `title`, and the schema's spelling is
  used in the SQL and as the row key (Claude's call after the reviews; D60 in the query design, where the column
  list is looked up the same way). The list's
  stored `sortSettings` already have this form (`DcaHelper::getFieldOptions(…, alias: 'main')`, which now always
  qualifies, D62).
- Names and `row` keys differ by the alias: `main.x` is the column behind the row key `x`; columns of other aliases
  have no row key unless one is added. Where a component needs the row key or a DCA field of `main`, one helper and
  the shared `DcaHelper` functions convert — they take qualified names only and throw an `\Error` for a bare one, so
  a forgotten call site fails loudly (§3, "Where names meet field names", D62). The `equation` engine mod is the one
  place that takes a
  bare name and qualifies it with `main.` (§3, D53).
- Every column has a **kind** (user): read from the `sql` of its field in the table's DCA where one exists (as
  `Util/SqlColumnKind` does today), else from the schema's type; a definition that is an SQL expression (`IFNULL(…)`,
  an inner SELECT) declares its kind, and a redefined column has its definition's kind. The set distinguishes at
  least integers, strings, SQL date/time types and other — its cases and whether `SqlColumnKind` becomes public or is
  replaced are the builder's call.
- Every column carries its **cardinality**: whether its alias is to-many (query §1). Consumers that need one value per
  entry — sorting, the projection, later a time window — leave to-many columns out.

### 2. The column listing

**The column listing** (user, 2026-12-08): what the list offers to the backend — every column of every visible alias:
`main`'s column list (added keys included) and, for every other visible alias, its schema columns and definitions;
each with name, label, kind, cardinality, alias, table and physical column. Hidden aliases are left out; their
columns stay addressable by code. A picker narrows the listing (by kind, cardinality, table) instead of reading the
DCA or the database itself — the elements that are targeted today move to it in this PR; the others as they are
revised (non-goals). The listing is taken **after all effects ran** (user): the backend invokes all of the list's
filters with their default values, the way the `FilterInspector` does through `FilterInvoker`, so that keys effects
add (next PR, §5) are offered with the catalog's columns. No effect adds keys in this PR; the service is built in that
shape anyway, so the next PR only adds what the effects contribute (Claude's call). A filter whose invocation fails
contributes nothing (the inspector reports it). Memoized per list and request; its name and whether it builds on or
replaces `FilterListTableResolver` are the builder's call.

**Backend consumers** move to the column listing: the pickers of the converted elements (`flare_bool`,
`flare_equation_simple`'s left operand, `flare_search_keywords`, `cfg_tags_choice`: each its own options from the
listing, joined and to-many columns included; §3), and `CodefogTagsChoiceFilterElement::buildChoices()`/`getOptions()`
(the tag manager from the alias part of the picked name). `Contao/Callback/FlareFilter/FieldsOptionsCallbacks::
getFieldOptions_fieldGeneric()` (the shared default, which also serves `flare_dateRange` and
`flare_fieldValueChoice`) stays `main`-only and offers `main.<field>`;
`Contao/Callback/FlareList/FieldsOptionsCallbacks::getFieldOptions_sortSettings()` keeps offering `main` only. Since
PR #58 the backend has a second way to the list's table: `Contao/DataContainer/FilterListTableResolver` builds a
filter's list like the runtime (memoized per list id) and returns its `dc`, for the time window's column pickers
(`Contao/Callback/FlareFilter/TimeWindowCallbacks`). It memoizes only that `dc` string, not the list; the time window
keeps its pickers on `main`'s table until its revision (non-goals), and the listing's backend service, which needs
the built list, may replace the resolver.

### 3. Column names instead of targets

Decided by the user on 2026-12-08; it replaces the targeting of the earlier drafts (D5, D6, D17, D18, D22, D23, D27,
D31–D33 are superseded, see the query design's Decisions). Revised the same day after two reviews (D46, D48, D50,
D52–D56; D57 is in the query design).

- **No target.** A filter has no target alias. `FilterConditionsBuilder::column($name)` resolves a column name (§1) —
  `alias.column` for any catalog alias, `main` included, single-valued or to-many — and applies its definition. A
  predicate that addresses several aliases takes several names as options. Removed (§7): the per-predicate
  `$targetAlias` of `FilterEffectBuilderInterface::addPredicate()`, `FilterCompound::$targetAlias` and
  `withTargetAlias()`, `AsFilterElement::$isTargeted`, `FilterCompound::$targetingForced`, the stopgap
  `FilterEffectBuilderFactory::resolveTargetAlias()`, the `targetAlias` backend field and its callbacks,
  `DcaContext::getTargetTable()`, `FilterConditionsBuilder::alias()`, `FilterConditions::getTargetAlias()`. The stored
  column `tl_flare_filter.targetAlias` leaves the DCA and stays in the database until the deletes are run (migrations
  never delete).
- `column()` **records** every name it is given, per proposition: the aliases they reference decide between the outer
  `WHERE` and an `EXISTS` and activate joins (query §1). It never throws: since a name may name a key that another
  filter's effect adds later in the same build (next PR), `column()` cannot inline the definition when called; what it
  returns
  is substituted by the column's SQL only after the name check — a placeholder in the proposition's SQL, or another
  deferral; builder's call. A malformed name (not `alias.column` of two SQL names) is classified by the same check
  as an unresolvable one (D54: so a malformed literal in code is an `\Error`, not a `FilterException` that the retry
  with `null` would swallow). The recording and the deferral exist since stage 1 (query §5); this stage changes what
  goes in — the name as written — and puts the checks before the substitution, so neither it nor the next PR
  rebuilds the invocation (Claude's call; anti-goal "an interface shape that forces the sort-hint PR to rebuild …").
- **Example** (the Codefog tags choice element): its config holds the picked column instead of a target.

  ```php
  // config: tagsColumn = 'codefog_tags_news.id'   (picked from the listing, see below)
  $builder->addPredicate(IntegerIdChoicePredicate::class, [
      'field' => $context->get('tagsColumn'),
      'ids'   => $tagIds,
  ]);
  // the predicate is unchanged: $builder->where($builder->expr()->in($builder->column($options['field']), ':ids'))
  ```

  `codefog_tags_news` is to-many, so the proposition becomes the filter's `EXISTS` over relation and tags table (query
  §1).
  Its picker offers the listing narrowed to to-many columns `id` of the table `tl_cfg_tag`; `buildChoices()` finds
  the tag manager by the alias part of the name (`CfgTagsJoinsRegistry` is keyed by alias), so "the single active
  tags relation" is no longer guessed.
- **Declared names** (user, proposed by Claude; revised after the reviews, D46): an element declares the column
  **names** it will use — value-free, from its resolved config and its `ElementContext` (the list's config, its own
  knowledge), never by running the effect; the shape of the declaration hook is the builder's call. A declared name
  is one an editor configured, directly (a picker) or through the list's config, or one the element relies on as a
  convention of its table (`flare_archive`'s `main.pid`/`main.ptable`): if it does not resolve, the configuration is
  wrong, not the code. Only names that **apply** under the resolved config are declared (Claude's call after the
  builder check): Contao keeps the values of hidden subpalette fields, so stale names must not fail a list — the time
  window declares its recurrence columns only with `use_recurrence` (`CalendarColumnsMigration` filled the event
  columns into every row), `flare_relation_belongsTo` its ptable column only when the parent-table inference uses one.
  Every bundled element declares its names in this PR (D50):
  - `flare_bool` (`field`), `flare_equation_simple` (`left`), `flare_search_keywords` (`columns`, see below),
    `cfg_tags_choice` (`tagsColumn`, new);
  - `flare_time_window`: `start_field`, `stop_field`, with recurrence `recurring_field`, `recurrences_field`,
    `repeat_end_field`; `flare_published`: its applying `published_field`, `start_field`, `stop_field` (fallbacks
    `main.published`/`main.start`/`main.stop`); `flare_relation_belongsTo`: `field_pid` and, whenever
    `PtableInferrer::tryGetDynamicPtableField()` returns a ptable column — a dynamic `whichPtable`, and also `auto` on
    a table whose DCA sets `dynamicPtable` (after the third review) —, that column (its own `elm_fieldPtable`, the
    list's `fieldPtable` or `main.ptable`, whichever it uses today); `flare_archive`: `main.pid` and, where it uses
    one, the ptable column; `field` of `flare_dateRange`, `flare_dcaSelectField` and `flare_fieldValueChoice`.

  A `null` value is no name and is not declared. The list's config keys are not declared by themselves (Claude's call
  after the reviews): `fieldPid` and `fieldPtable` only feed the parent-table inference, and they reach the query only
  through an element that uses them — which declares them. `fieldAutoItem` is checked by the catalog instead (D56,
  below).
- **The name check, after all effects** (user): once every filter of a query build has been invoked, the framework
  resolves (a) every name given to `column()` and (b) every declared name of every filter in the build — also of
  filters that added nothing (no value, `abort()`) — against the catalog's columns (next PR: plus the keys effects
  added). Declared names are evaluated first (D55): a name that is both declared and used counts as declared.
  Unresolvable or malformed:
  - a **declared** name: the filter is **broken** — the list fails closed (a list-level failure: `list.failed`,
    reader 5xx, §6), without the retry with `null` (the value plays no part); the `FilterInspector` reports it as
    *broken* by running the same check over its invocation with the default value, also for rows outside the list
    (unpublished rows, later duplicates, "with the list as theirs"). One reusable check serves both;
  - **any other** name — a literal in code, a name an element computed, a key an effect failed to add — is a
    **programming error** (an `\Error`, escaping unwrapped). An effect that adds a key adds it whatever its value
    (user: otherwise the adding or the using element is wrong; separating the addition of keys from the addition of
    predicates may come later), and adds it before it may call `abort()`: the effect builder keeps what was added
    before an abort, so an aborted effect's keys exist too (D55; contract of the next PR).

  **`abort()` no longer stops the invocation** (Claude's call after the builder check): today
  `ListQueryDirector::invokeFilters()` stops at the first aborting filter, so later filters are never invoked and
  their failures never surface. Now every filter of the build is invoked, an abort is recorded, the check runs, and
  only then is the query skipped as "legitimately matches nothing". So a failure — a broken name, or a filter that
  fails as before — after an aborting filter fails the list where it showed no entries before: failures win over
  `abort()`, and the outcome no longer depends on filter order. An abort comes from two places, both recorded the
  same way: an element's `buildEffect()` (through the effect builder) and a predicate's `buildConditions()` (the
  static `FilterConditionsBuilder::abort()`, e.g. `BelongsToRelationPredicate`, `DcaSelectPredicate`). The inspector
  and the column listing invoke the same way. (An invalid submission builds no query, so the name check does not run
  and its failures do not win there — as today for every query-time failure.)

  There is no resolution check at list build: names may name keys that exist only after the effects ran (user).
  Part (b) covers what the eager target check of the earlier drafts was for — a filter that adds no predicate for a
  null value still has its declared names checked by every query build and by the inspector. The check runs per
  query build, so a filter exclusive to the list view fails the list view, not the reader's whole list
  (`ListCompound::whole()`), unlike the `FilterFailure`s recorded at build, which fail every output. Filters added
  after the build through `ListCompound::withFilter()` (`ValidationLoader`, `SimpleEquationMod`) are checked by the
  same query-time check.
- **The form check, before a name is used** (after the third review, D63): the helpers of D62 throw an `\Error` on a
  bare name, but stored data can hold one — between deploying the code and `contao:migrate` (§7), and after an
  editor restores an old version of a filter or a list (both tables keep versions). Such a name must make the filter
  broken, not the request fail. So every declared name is checked for **form** before anything consumes it: two parts
  in the set of §1 joined by a dot, and of `main` where the element declares it as a name of `main` (every element
  that converts it to a DCA field or a row key). The form check is value-free and needs no catalog, so it runs first:
  - in the invocation, before `buildEffect()`: a malformed declared name makes the filter broken without invoking the
    element — no retry with `null`, the list fails closed as for an unresolvable declared name; the inspector, which
    invokes the same way, reports it as *broken*;
  - before the element hands out choices (`ChoiceSourceContract`): the control gets none and the filter is broken;
  - in the backend, before `buildDca()`, the pickers and the callbacks that read a stored name
    (`WhichPtableCheckCallback` of filter and list, `getOptions_whitelistParents()`): a malformed stored name counts
    as unset, so the edit form opens, the picker shows no selection and the editor can pick again.

  Resolution stays after the effects (a name may be a key an effect adds). The helpers keep throwing an `\Error`, now
  only for names that come from code. The auto-item check and the sort keys apply the same form check themselves: a
  malformed auto-item field fails the build closed (below), a malformed sort key is skipped like an unresolvable one
  (§4; query §6). How the shielded consumers see "unset" is the builder's call; the requirement is that no stored name
  reaches
  a throwing helper unchecked.
- **Bundled elements.** Converted in this PR (they are targeted today): `flare_bool`, `flare_equation_simple` (left
  operand; the right one is a value), `flare_search_keywords`, `cfg_tags_choice`; each gets options from the column
  listing (§2) in its own `buildDca()` (`flare_bool` and the equation element set their options there today, through
  `getTargetTable()`; `flare_search_keywords` gets its own instead of the shared default). `cfg_tags_search` is
  unsupported and keeps its DCA; only `isTargeted` leaves it (its stored names are qualified by the migration like the
  others).
  - **Keyword search rejects a mix** (user, D52): its OR over the columns is one proposition, so a to-many column would
    put all of it into the `EXISTS`, and an entry without a related row would no longer be found by its title. The
    rejection is value-independent (after the reviews): the element declares its columns as one **group that must
    not mix** outer-joinable and to-many aliases, and the framework checks the group with the declared names, after
    the effects (in the next PR it knows the cardinality of effect-added keys only then) — a broken filter, reported by
    the inspector, never degraded by the retry with `null`. Only outer-joinable columns, or only columns of one
    connected to-many component, are allowed; the picker may disable mixing. "Title or tag" comes with the `exists()`
    helper of the next PR (query §7). How a group is declared is the builder's call.
  - All other bundled elements keep addressing `main` with their pickers as they are, until their revision
    (non-goals), except that every name they store, offer or use becomes `main.<field>` in this PR. The shared
    default options callback of `elm_fieldGeneric`/`elm_columnsGeneric`
    (`FieldsOptionsCallbacks::getFieldOptions_fieldGeneric()`, which serves `flare_dateRange` and
    `flare_fieldValueChoice`) becomes `main`-only — today it follows the stored `targetAlias` — and offers
    `main.<field>`.
  - **Where names meet field names** (after the reviews; D62): a name becomes a DCA field, a row key or a physical
    column in **one helper and the shared `DcaHelper` functions**, never by hand at a call site. A small helper
    (working name `ColumnName`) owns the conversion — `main.title` ⇒ `title`, `title` ⇒ `main.title` — and throws an
    `\Error` (working name `InvalidColumnNameError`) for a bare name or one of another alias where a name of `main` is
    required. The shared helpers take and return qualified names only:
    - `DcaHelper::getFieldOptions()` always keys its options `main.<field>` (labels unchanged, `table.field`); its
      `$alias` parameter goes. Every picker built on it — `getFieldOptions_fieldBool()` (`elm_fieldPublished`),
      `getFieldOptions_fieldDatim()`, `getFieldOptions_fieldPid()`/`_fieldPtable()` of filter and list,
      `getFieldOptions_sortSettings()`, the shared `getFieldOptions_fieldGeneric()` — offers qualified names without a
      change of its own;
    - the two pickers that read the DCA themselves today are converted (after the third review): the list's
      `FlareList/FieldsOptionsCallbacks::getFieldAutoItemOptions()` takes the auto-item candidates (below; its
      fallback without a table becomes `main.alias`/`main.id`), and
      `DcaSelectFieldFilterElement::getFieldGenericOptions()` keys its select fields `main.<field>`;
    - `DcaHelper::getColumn()` and a new `DcaHelper::getField()` (the one way to a DCA field definition by name) take
      a name of `main`; a bare name is the `\Error` above. `DcaSelectFieldFilterElement::getOptionsField()` (the
      multi-select detection in `buildEffect()` and the options) and `FieldValueChoiceFilterElement::getForeignValues()`
      (the labels from the foreign key) go through `getField()`;
    - `DcaHelper::tryGetColumnName()` takes a name of `main` and returns a qualified one (its fallbacks too:
      `main.alias`, `main.id`); the defaults of both `FieldsLoadAndSaveCallbacks` (`main.published`, `main.start`,
      `main.stop`, `main.pid`, `main.ptable`) come out qualified through it; the list's auto-item default comes from the
      auto-item candidates (below).

    A forgotten call site therefore fails loudly — in tests, not as a blank picker, raw-id labels or a filter that
    silently matches nothing. What still converts by hand is code that builds SQL or reads rows from a field directly,
    each through the helper:
    - `Contao/PtableInference/PtableInferrer`: strips on the way in (`fieldPid === 'pid'`,
      `fields[$fieldPid]['foreignKey']`) and qualifies the ptable column it hands on, which
      `BelongsToRelationFilterElement` gives to `column()`; its backend users (`FlareList/WhichPtableCheckCallback`,
      `FlareFilter/WhichPtableCheckCallback`, `getOptions_whitelistParents()`) follow;
    - `FieldValueChoiceFilterElement`'s raw lookup of local values (`quoteIdentifier()` of the field);
    - the catalog's auto-item field (D56) where the row is read: `ReaderUrlGenerator` (`$entry->row[…]`) and
      `ValidationLoader`'s strict comparison (`$row[$field]`); the intents' default `autoItemField = 'id'` becomes
      `'main.id'`;
    - the time window's DCA check in `buildEffect()` (through `getColumn()`) and `TimeWindowCallbacks` (options, and
      the prefill, which writes `main.startTime` etc.).

    Code that writes names writes them qualified: `PublishedFilterElement::transformFilterModel()`'s fallbacks
    (`main.published`, `main.start`, `main.stop`), both `FieldsLoadAndSaveCallbacks` (filter and list defaults), the
    drivers' published filters in `buildList()`, the reader's auto-item filter (`ValidationLoader`),
    `ArchiveFilterElement`'s literals (`main.pid`, `main.ptable`), the option defaults of `ArchivePredicate`
    (`'pid'` → `main.pid`) and `IntegerIdChoicePredicate` (`'id'` → `main.id`) and every literal handed to a
    predicate.

    Tests: `getField()`/`getColumn()` throw on a bare name; one data-provider test runs every bundled element on
    migrated (qualified) stored values — its `buildDca()` options contain the stored value, `buildEffect()` produces
    its condition, its choices keep their labels — and the backend pickers (the auto-item and the select-field picker
    included) offer the qualified stored values; a second one runs every bundled element on a bare stored name (as
    before the migration, or from a restored version): the filter is broken, nothing throws an `\Error`, and its edit
    form opens.
  - **The `equation` engine mod qualifies at its boundary** (user, D53): `SimpleEquationMod` takes `operand1` from
    Twig templates (`flare.addMod('equation', { operand1: 'medium', … })`), where the docs teach bare names and no
    migration reaches. A bare `operand1` becomes `main.<operand1>`; a qualified one is taken as is. It is the only
    place that accepts a bare name.
  - The time window's picker columns are `varchar(64)` today, too short for a qualified 64-character identifier: they
    widen to `varchar(130)` — a worst-case qualified name is 64 + 1 + 64 characters — and so do the other stored
    column fields (`varchar(128)` today) and `elm_tagsColumn` (a schema change, nothing dropped). `PublishedFilterElement`
    stays on `main`, which keeps the drivers' "has the list a published filter" check in `buildList()` sound (since
    PR #56 a second path — a published filter exclusive to an output — is reported by
    `ExclusivePublishedFilterListener`; unchanged here). The time window keeps its own DCA check in `buildEffect()`
    until its revision; under a redefined column the check sees the physical column while `column()` yields the
    definition — a note for the multilingual port.
- **The auto-item field** (D56; user, 2026-12-09): the **driver declares it in `buildTableCatalog()`**
  (`$builder->autoItem('main.alias')`, working name; a second call is an `\Error`, like a second definition of a
  column). The catalog event's builder does not offer it — integrations only add aliases, joins and definitions (D2);
  a driver may still name an integration's added key. Without a declaration the framework default applies:
  `main.alias` if it is an auto-item candidate (below), else `main.id` — News and Events declare nothing, never read
  `fieldAutoItem` (their palettes do not show it) and keep today's URLs — on the assumption that their stored field, which
  `ListCompound::getAutoItemField()` reads for every driver today, was always `alias` (user, 2026-12-09, answering
  the builder check). `GenericDataContainerListDriver` (and later the
  multilingual driver) declares the stored `fieldAutoItem` when one is set, else nothing.
  **One function lists the auto-item candidates** of a list (after the third review): `main`'s DCA fields — any field,
  with or without `sql`, as the picker and the save default accept today — plus the added keys of `main`, all
  qualified. It feeds all four uses: the `fieldAutoItem` picker, its save default
  (`FlareList/FieldsLoadAndSaveCallbacks::fieldAutoItem()`: `main.alias` if a candidate, else `main.id`), the
  framework default and the check — so the picker never offers what the check rejects, and saving a list never moves
  its auto-item (today's rule kept; a `sql` requirement would have moved the default of a table whose DCA fields
  carry none from `alias` to `id`, changing its URLs). The picker gets the candidates also while the stored field is
  broken (they need the catalog, not the check; how is the builder's call — at worst the DCA fields alone), so an
  editor can repair it. After the catalog event the framework **checks** the declared field: form (as above) and
  membership in the candidates — no database read, case-insensitive, the found spelling kept. A DCA field without a
  database column passes; the reader's auto-item filter declares it (`flare_equation_simple`'s `left`), so the reader
  fails closed at its first query instead of at the build. A declared field that does not pass **fails closed**
  (user): the `ListCompound` build throws a `FlareException` — the list view answers with
  `ListViewController`'s error response, the reader with 5xx (§6) — and the backend reports it on the list (how is the
  builder's call). Today's silent fallback to `alias`/`id`, which changes public reader URLs unnoticed, goes (goal 8).
  The catalog carries the field, so `withFilter()`, `whole()` and `forOutput()` keep it; the intent factories, the
  reader's auto-item filter, the lookup and `ReaderUrlGenerator` read it from there. `ListCompound::getAutoItemField()`
  and `ListModel::getAutoItemField()` are removed (§7). Only `main.` names are valid (the reader reads the row key).
- **Qualifying migration** (Claude's call; it replaces the stale-target reset and its marker; revised after the
  reviews, D48): a run-once migration in `src/Migration/` qualifies every stored column name of the bundled filter
  types and of the list config. Today's `column()` rejects dots, so every stored name is bare; the rule is "a
  non-empty name without a dot gets a prefix", and the dot rule is what makes a rerun harmless.
  - **Rows**: every row of a bundled type (a frozen list in the migration: the types of this bundle, both calendar
    keys, `cfg_tags_search` included — the attributes are not read). Userland types are left alone.
  - **Columns** (a frozen map; the DCA is not read): `elm_fieldGeneric`, `elm_equationLeft`, every entry of the
    serialized `elm_columnsGeneric`, the time window's five picker columns, `elm_fieldPublished`, `elm_fieldStart`,
    `elm_fieldStop`, `elm_fieldPid`, `elm_fieldPtable` — **all of them on every row of a bundled type**, whether the
    type uses the column or not: a stale value becomes valid again when an editor switches the type back
    (`submitOnChange`), and the pending condition stays simple. On `tl_flare_list`: `fieldAutoItem`, `fieldPid`,
    `fieldPtable` and every `column` of the serialized `sortSettings` (0.0.34 stored them bare; today
    `SortOrderSequenceFactory` defaults them to `main`). An unreadable serialized value is skipped.
  - **Prefix** (narrowed after the reviews): the row's `targetAlias`, when it is neither `''` nor `main`, only for
    the three generic columns `elm_fieldGeneric`, `elm_equationLeft`, `elm_columnsGeneric` on rows of the five types
    targeted today (`flare_bool`, `flare_equation_simple`, `flare_search_keywords`, `cfg_tags_choice`,
    `cfg_tags_search`); `main.` for everything else — the published, pid/ptable and time-window columns, which every
    type reads on `main` today, and every column of an untargeted type (whose stored target was ignored); always
    `main.` on `tl_flare_list`.
  - **Tags**: a `cfg_tags_choice` row with a target and an empty `elm_tagsColumn` gets `'<targetAlias>.id'`; a row
    without a tags target gets none and is reported as broken (goal 8).
  - `targetAlias` is cleared to `''` in the same `UPDATE` as the row's names, one statement per row, so a row's names
    and target never disagree after an interrupted run.
  - **Pending** is exactly the set the run rewrites: a row of a bundled type with a bare non-empty value in a mapped
    column (skipped values excluded), a tags row as above, or a list row with a bare value. Rerun safe by the dot
    rule; no marker. A row saved by the new backend is always qualified.
  - **Deletes run too early** (the upgrade rule says the deletes run only after all migrations and schema updates; this
    guards the case it is broken): the migration waits for the schema update (`elm_tagsColumn`, the widened picker
    columns), and the same diff offers to drop `targetAlias`. Without the `targetAlias` column the rows of the five
    targeted types are left alone and are not pending — their bare names stay unresolvable, so they fail closed and
    the inspector reports them instead of silently addressing `main` (as `CalendarColumnsMigration` stays quiet
    without its legacy column). All other rows are still qualified with `main.`.
  - `CalendarColumnsMigration` stays as it is and writes bare event columns; on an install that still runs it, the
    qualifying migration is pending again afterwards and qualifies them in the next round (`contao:migrate` repeats
    until nothing is pending).
  - Values only, never drops or deletes; SQL for MySQL and MariaDB (serialized values rewritten in PHP). Between
    deploying the code and running `contao:migrate`, every stored bare name is malformed: its filter fails closed
    (the form check, above), and a generic list with a bare stored `fieldAutoItem` does not build at all — list view
    error response, reader 5xx. The migration notes say so plainly: deploy and migrate together (`contao:migrate` as
    part of the deploy, or a maintenance window); they also tell authors of
    userland types to qualify their stored names, and those registered with `isTargeted: true` that their target is
    gone.

### 4. What changes behind the seam

Stage 1 left one seam (query §5): the compile step is final, but its input is today's targeting. This stage closes
it (Claude's calls, D67). Nothing else of the query design is reopened.

- **The input of `column()`**: a qualified name instead of a bare column of the builder's alias. The conditions
  builder has no alias any more: `FilterConditionsBuilder::alias()`, `FilterConditions::getTargetAlias()` and the
  `$alias` argument of `FilterQueryBuilderFactory::create()` go. `column()` no longer throws a `FilterException` for
  an invalid column; it never throws (D54).
- **What a proposition references**: the aliases of the names it used, nothing else. In stage 1 its target alias
  counted as a reference of its own, also for a proposition that named no column; that goes with the target (goal 8,
  first exception; D49). A name declared but not used by any proposition activates nothing.
- **The name check before the substitution**: stage 1 substitutes every recorded name unchecked — a definition where
  one is declared, else the column itself. Now the form check and the name check (§3) decide first; a name that does
  not resolve never reaches the SQL.
- **The rejection of a proposition over two independent to-many roots** (query §1, D59) is an `\Error` in stage 1,
  where only code can cause it. Here stored names can: as soon as one of the names that reach the two roots is declared,
  it is a
  broken filter, classified by the name check; only when none is declared does it stay an `\Error` (stage 1's
  rejection in the compile step remains as the backstop).
- **`abort()`** no longer stops the invocation (§3, D51): stage 1's director stops at the first aborting filter.
- **The catalog's builder gains the auto-item field** (`autoItem()`, working name; §3, D56) and **a column
  definition gains a declared kind** (§1). Both are additions to stage 1's builders; nothing existing changes shape.
  `ListCompound::getAutoItemField()` and `ListModel::getAutoItemField()` go.
- **Sort keys** are names: a stored key without an alias is malformed and skipped with a warning (stage 1 keeps
  defaulting it to `main`, as `SortOrderSequenceFactory` does today), after the migration qualified the stored
  `sortSettings`. The one validator of §1 replaces `SortOrder`'s `Str::isValidSqlName()`.
- **The target's backend consumers** are removed (§7): those stage 1 re-pointed at the catalog —
  `DcaContext::getTargetTable()`, `getOptions_targetAlias()`, Codefog's `TargetAliasCallback` — and
  `AddTargetAliasFieldCallback`. The `FilterException` stage 1 throws for a target alias missing from the catalog goes
  with
  them; a stale alias in a stored name is an unresolvable declared name now (§3).
- **The schema reader** of stage 1 already returns each column's raw type (query D57); the kind of a column
  without a DCA field is taken from it, the port itself does not change.
- **Unchanged**: what a driver or an integration declares — aliases, join conditions, column definitions, base
  conditions, physical access — keeps the shape stage 1 gave it. Only filters, sort keys and pickers speak in names.
- **The expressibility proof** of stage 1 (`tests/Fixture/`) follows: its filters use qualified names, its driver
  declares its auto-item field.

### 5. Prepared for the next PR (outlook, not built)

On top of the query design's §7:

- **Name resolution against a scope**: `column()` resolves names against the catalog's columns ∪ keys and aliases
  local to the invocation, and the name check (§3) runs after all effects, so keys an effect adds (a keywords
  filter's `score`) resolve for every filter and sort key of the build and appear in the backend's column listing
  (§2). An effect adds its keys whatever its value (user, D45). The per-filter `EXISTS` scoping already introduces
  filter-local aliases; a derivation alias like `{$ovl}.score` (filter-scope spec §8) becomes one more kind of local
  alias.
- **The listing is taken after the effects** already (§2), so the next PR only adds what the effects contribute.
- **Sort keys are names**, so the Sortinator's whitelist will be a set of names of the listing.
- **"Title or tag" and "tags or categories"** — a keyword search mixing outer-joinable and to-many columns (D52), a
  proposition over two to-many roots (D59) — become possible with the explicit `exists()` helper (query §7); until
  then both are rejected.

### 6. Failure semantics

On top of the query design's §9:

- The check of the declared **auto-item field** (§3, D56) runs inside the `ListCompound` build, after the catalog
  event: a field that does not pass is a `FlareException` there and fails the list like a failing catalog hook —
  `ListViewController`'s error response, the reader HTTP 500 —, and the backend reports it on the list.
- An unresolvable or malformed **declared** column name (§3; a malformed one already by the form check, before the
  element is invoked), a keyword search mixing outer-joinable and to-many columns, and a proposition over two
  independent to-many roots caused by declared names (§4) are list-level failures (`list.failed`, the reader HTTP
  500): no retry with `null`; the inspector reports the filter as *broken*. Since the name check runs per query
  build, it fails the outputs whose build contains the filter — a filter exclusive to the list view fails the list
  view, not the reader's whole list.
- The **column listing** (§2) builds the list and invokes every filter of it. It catches a `FlareException` from
  the build, so a broken catalog does not crash every filter edit form, and it also catches `\Error` outside debug
  mode, as the `FilterInspector` does: one filter with a programming error (logged as critical) contributes nothing
  instead of breaking every picker of the list (D61).
- Programming errors — an unresolvable or malformed column name that is not declared (§3), a key an effect failed
  to add (next PR), a bare name or a name of another alias given to a helper that needs a name of `main`
  (`InvalidColumnNameError`, D62), a second declaration of the auto-item field — are `\Error`s and escape unwrapped
  (the request fails), consistent with `UndefinedConfigKeyError`. They come from code only: every stored name passes
  the form check first (D63).
- `abort()` keeps meaning "legitimately matches nothing"; it no longer hides the failure of a later filter (D51).

### 7. Removals, moves and documentation

Removed with the target (§3): `AsFilterElement::$isTargeted` (and its pass-through in
`DependencyInjection/Compiler/RegisterFilterElementsPass`), `FilterCompound::$targetAlias`, `$targetingForced` and
`withTargetAlias()` (and the target parameters of `Filter/Factory/FilterCompoundFactory` and
`Contao/Factory/FilterCompoundFactory`), the per-predicate `$targetAlias` of
`FilterEffectBuilderInterface::addPredicate()` / `FormulaBuilderInterface` and `Proposition`'s target (the names it
used remain), the targeting stopgap in `FilterEffectBuilderFactory`, `DcaContext::getTargetTable()`, the
`targetAlias` field of `contao/dca/tl_flare_filter.php` (the column stays in the database until the deletes; its
`FilterModel` annotations go), `AddTargetAliasFieldCallback`, `FieldsOptionsCallbacks::getOptions_targetAlias()`,
`Integration/CodefogTags/FilterCallback/TargetAliasCallback`, the `targetAlias` labels in `contao/languages/*/`,
`FilterConditionsBuilder::alias()`, `FilterConditions::getTargetAlias()`, the `$alias` argument of
`FilterQueryBuilderFactory::create()` and `FilterModel::getFilterTargetAlias()` (used by
`Contao/Factory/FilterCompoundFactory`); `ListCompound::getAutoItemField()` and `ListModel::getAutoItemField()` (the
catalog carries the auto-item field, D56); tests follow (incl. `tests/Registry/FilterElementRegistryTest.php`,
`tests/Contao/Inspection/BuildsFilterInspectorTrait.php`). `src/Integration/Terminal42Languages/` still calls
`withTargetAlias()`; it stays untouched, unloaded and excluded from PHPStan (query design, non-goals).

Added: the schema changes — `elm_tagsColumn`, the stored column fields widened to `varchar(130)` (§3) — and the
qualifying migration in `src/Migration/` (§3).

Documentation: `AGENTS.md` (the filter subsystem: no target, names, declared names, the form check and the name
check, `abort()`, the column listing, the auto-item field in the catalog, the new migration, "Query safety"); the
docs worktree (`docs/`, branch `docs/main`, committed separately): `spec/filtering.md`, `dev/list-types/index.md`
(the auto-item field), `templating.mdx` (the mods section: `main.` names, a bare `operand1` still accepted),
`dev/engine-mods.md` (the `equation` mod, same), `removed-in-v0.2.md`, `migrating-from-v0.1.md` — describing the
step from v0.1 to the final v0.2. The migration notes cover: the accepted behavior changes of goal 8, the
qualification of stored names (deploy and migrate together: until `contao:migrate` ran, bare stored names fail
their filters closed and a generic list with a bare `fieldAutoItem` does not build — list view error response, reader
5xx; userland types qualify their stored names themselves, and those formerly registered with `isTargeted: true` lose
their target), and every name qualified in code (`$builder->column('main.title')`, `column('news_archive.title')`
instead of a target; the `equation` mod alone accepts a bare operand).

## Decisions

D1–D42, D57–D60 and D64–D66 are in the query design; the decisions that D43 and its successors superseded (D5, D6,
D17, D18, D22, D23, D27, D31–D33) are kept there, struck through.

| # | Decision | By |
|---|---|---|
| D43 | Column names instead of targets: `main.x` names a key of `main`'s column list, `alias.column` a column of any other catalog alias (single-valued or to-many) without an added key; no target alias, no `for:`, no per-predicate override; addressable is not projected; every name is qualified, `main.title` included — stored, offered and shown as written, a bare name is invalid | user (2026-12-08; addressable ≠ projected: Claude) |
| D44 | The list offers its columns to the backend (the column listing) with kind and cardinality; pickers narrow it instead of reading the DCA or the schema; kind from the DCA `sql`, else the schema, declared by expression definitions | user (2026-12-08; DCA before schema: Claude) |
| D45 | Names are checked after all effects ran; the backend listing is taken after invoking all filters with default values; an effect adds its keys whatever its value — a missing key is an `\Error`; `column()` defers the SQL until after the check | user (2026-12-08; deferral and building the listing in that shape now: Claude) |
| D46 | Elements declare the column names they will use (value-free: from their config, the list's config or their table's conventions); an unresolvable or malformed declared name fails the list closed (broken filter, no retry); any other is an `\Error`; the list's config keys are not declared by themselves | user (proposed by Claude; names instead of keys, list config: Claude after the reviews) |
| D47 | Column names come directly, without a finished targeting in between: the targeted elements are converted here; the other bundled elements keep `main` (as `main.` names) and are revised individually afterwards. Until 2026-12-09 this was folded into the query PR; since D64 it is the second stage | user (2026-12-08; own stage: 2026-12-09) |
| D48 | A qualifying migration prefixes every bare stored name — every mapped column on every row of a bundled type, the list's name columns and `sortSettings` — with the stored target only for the three generic columns of the five targeted types, else `main.`; fills `elm_tagsColumn`; one `UPDATE` per row with `targetAlias` cleared; pending = exactly what it rewrites, no marker; without the `targetAlias` column the targeted types are left to fail closed; it replaces the stale-target reset | Claude (revised after the reviews) |
| D49 | A proposition activates the joins of the names it used, also with empty SQL; a declared but unused name activates nothing | Claude |
| D50 | Every bundled element declares its names in this PR, only those that apply under the resolved config | Claude (applying names: after the builder check) |
| D51 | `abort()` no longer stops the invocation: every filter is invoked and checked, failures win over an abort | Claude (after the builder check) |
| D52 | `flare_search_keywords` rejects a mix of outer-joinable and to-many columns (broken filter) until the `exists()` helper allows "title or tag"; value-independent, as a declared group the framework checks after the effects | user (2026-12-08; check placement: Claude after the reviews) |
| D53 | The `equation` engine mod qualifies a bare `operand1` with `main.` — the only place that accepts a bare name | user (2026-12-08) |
| D54 | `column()` never throws; a malformed name is classified by the name check like an unresolvable one (a declared one already by the form check, D63) | Claude (after the reviews) |
| D55 | Declared names are evaluated before used ones; an effect adds its keys before it may abort, and the builder keeps them | Claude (after the reviews) |
| D56 | The driver declares the auto-item field in `buildTableCatalog()` (not offered to the catalog event); one function lists the auto-item candidates (`main`'s DCA fields, with or without `sql`, plus `main`'s added keys) for the picker, the save default, the framework default (`main.alias` if a candidate, else `main.id`) and the check after the catalog event, without a database read; a declared field that does not pass fails the list build closed; News and Events never read `fieldAutoItem`, assuming it was always `alias` there | user (2026-12-09; driver hook, then the catalog: user; check without database read, one candidate function without `sql` requirement: Claude after the third review) |
| D61 | Stored column fields widen to `varchar(130)`; the column listing catches `\Error` outside debug mode (its third part, the schema reader as a port, moved into D57 of the query design) | Claude (after the reviews of 2026-12-08) |
| D62 | One helper (`ColumnName`) and the shared `DcaHelper` functions convert names to fields and back; they take qualified names only and throw an `\Error` for a bare one; `getFieldOptions()` and `tryGetColumnName()` always qualify, `getField()` is the one way to a DCA field; the pickers reading the DCA themselves and the predicates' option defaults are converted too | user (2026-12-09, as proposed by Claude; pickers and defaults: third review) |
| D63 | Declared names are checked for form before anything consumes them (`buildEffect()`, choices, `buildDca()`, the backend callbacks): a malformed stored name makes the filter broken and counts as unset in the backend, never reaching a throwing helper; resolution stays after the effects; one validator for both parts of a name | Claude (after the third review, 2026-12-09; user: "write this in") |
| D67 | What this stage changes behind the seam (§4): the input of `column()`, a proposition's references (its names only), the name check before the substitution, the classification of the two-root rejection, the changed `abort()`, `autoItem()` on the catalog's builder and a kind on a column definition (both additive), a stored sort key without an alias skipped instead of defaulted to `main`, and the removal of the target consumers stage 1 re-pointed | Claude (2026-12-09) |

## Left to the builder

Final names (in the user's naming style), the shape of the name declaration (incl. the keyword search's no-mix
group), how the form check and the name check hook into stage 1's invocation and substitution, how the shielded
consumers see a malformed stored name as "unset", the cases of the column kind and whether `Util/SqlColumnKind`
becomes public or is replaced, how a definition declares its kind, the column listing's name and service and whether
it builds on or replaces `FilterListTableResolver`, how the picker gets the auto-item candidates while the stored
field is broken, how the backend reports a broken auto-item field on the list, how a picker disables mixing in the
keyword search, the pending query of the migration, the order of commits. Anything marked "builder's call" above.

## Testing

- **Before this stage**: the reference matrix and the executable SQLite tests of stage 1 (query design, Testing)
  are the baseline; with qualified fixtures they stay green, except the accepted changes of goal 8.
- Unit tests through public API for: column names (qualified names through `column()`, a bare name
  rejected as an undeclared `\Error` or a declared broken filter — never a `FilterException` the retry swallows —,
  `main.x` resolving to the row key `x`'s definition, a to-many name compiled into the `EXISTS`, a malformed name
  recorded by `column()` without a throw and sorted by the name check — declared: a broken filter even when the retry
  with `null` would succeed (a controlled `flare_bool` with a bare stored name and a submitted value); undeclared:
  an `\Error` —, the SQL substituted only after the check, outer join activation by the names a proposition used
  incl. empty-SQL propositions, a proposition that names no column activating no join, declared but
  unused names activating nothing, a predicate naming an outer-joinable and a to-many column compiled with its
  anchor, a proposition over two independent to-many roots: broken through declared names, an `\Error` otherwise),
  the name check (after all effects; a declared name of a filter that added nothing still checked; an unresolvable
  declared name of a filter → the list fails closed without retry, the inspector reports
  *broken*, also for an unpublished row; an undeclared one → `\Error`; `withFilter()`-added filters checked at
  query time; aborts from `buildEffect()` and from a predicate both recorded), the column listing (a filter
  throwing an `\Error` contributing nothing outside debug mode; main's keys incl. added ones and redefinitions with
  their declared kind, joined
  and to-many columns with kind and cardinality, hidden aliases left out, kinds from the DCA `sql` and from the
  schema for a column without DCA field, taken after invoking the filters with default values, a failing filter
  contributing nothing, a broken catalog not crashing the edit form), the pickers of the converted elements and the
  tags choice finding its tag manager by the
  picked alias, `flare_search_keywords` rejecting a mix of outer and to-many columns also without a value (no
  retry degrades it, the inspector reports it), declared names evaluated before used ones, an aborting filter
  followed by a broken one failing the list, every bundled element and the parent-table inference running on
  migrated (qualified) stored values, the form check (a bare declared name: broken before `buildEffect()`, no choices,
  the edit form still opens, the inspector reports *broken*; one validator for both parts of a name, a leading digit
  accepted; a schema column outside the set projected but not addressable), `flare_relation_belongsTo` declaring the
  ptable column also
  for `auto` on a `dynamicPtable` table, the auto-item field (declared by the generic driver from `fieldAutoItem`, the
  default `main.alias`/`main.id`, a News list ignoring a stale `fieldAutoItem`, an unresolvable declared field failing
  the build closed, a bare stored `fieldAutoItem` failing it closed without an `\Error`, the candidates feeding picker,
  save default, framework default and check alike — a DCA field without `sql` accepted, saving a list never moving
  its auto-item —, a second declaration → `\Error`, carried through `withFilter()`/`whole()`/`forOutput()`, reader
  URL and strict compare on the row key), the `equation` mod qualifying a bare
  operand, the helpers (`getField()`/`getColumn()` throwing on a bare name, `getFieldOptions()` and
  `tryGetColumnName()` always qualified), sort keys (a stored key without an alias skipped with a warning, one
  validator), the qualifying migration (targeted rows prefixed with
  their target, every mapped column of every bundled-type row and the list's names and `sortSettings` with `main.`,
  the keywords list rewritten, the tags column written — also on a database whose only pending rows are tags rows —,
  `targetAlias` cleared in the same statement, qualified names, unreadable blobs and userland types untouched and
  not pending, without the `targetAlias` column the targeted types left alone and not pending, bare names written by
  `CalendarColumnsMigration` qualified in the next round, quiet
  once no bare name is left, nothing done twice).
- The two data-provider tests of §3 ("Where names meet field names"): every bundled element on migrated stored
  values, and every bundled element on a bare stored name.
- Generated SQL for the bundled drivers stays what stage 1 asserts; only the fixtures' names change. A Codefog tags
  filter picked as `codefog_tags_news.id` compiles to the same `EXISTS` as the one targeted at `codefog_tags_news`.
- **The expressibility proof** of stage 1 runs with qualified names and a declared auto-item field: the reader
  finds an entry by its translated alias through `column('main.alias')`, round trip through `ReaderUrlGenerator`.
- **The SQLite pipeline** (`tests/Engine/EnginePipelineTrait.php`) runs the behavior checks of this stage, too: a
  broken declared name failing the list view while the reader's whole list still answers (an exclusive filter), an
  abort followed by a broken filter, the auto-item round trip, the migration on SQLite where its SQL allows (else
  against the manual matrix). The name check reads the schema of every table a filter names — `main` also for a
  build that only counts, a joined alias once a filter names it —, so the query counts asserted in
  `EntryLookupTest`, `ReaderResolverTest` and `BreadcrumbHookTest` shift again; the plan states the new counts.
- **Manual acceptance** (CI has no MySQL or MariaDB): the migration on a copy of a real v0.1 database on MySQL 8 and
  MariaDB — every bundled filter type, a tags filter with and without a target, bare `sortSettings`, a restored
  old version of a filter —, then the reference matrix of stage 1: same ids, counts and order as after stage 1
  (expected differences: goal 8). The deploy window: with the code deployed and the migration not run, lists fail
  closed, the backend opens, nothing throws an `\Error`. Deletes run before the migration: the five targeted types
  fail closed and are reported.
- Existing tests follow (`FilterCompoundTest`, `FormulaBuilderTest`, `FilterEffectFactoryTest`, `FilterInvokerTest`,
  `ListQueryDirectorTest`, `CodefogTagsChoiceFilterElementTest`, `FieldsOptionsCallbacksTest`, `ElementDcaHookTest`,
  `FilterElementRegistryTest`, `BuildsFilterInspectorTrait`, `ValidationLoaderTest`, `ReaderResolverTest`,
  `ReaderControllerTest`, the migration tests' conventions); `make test` and `make phpstan` green; Mago runs in CI
  only.
