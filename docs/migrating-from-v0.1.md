---
title: Migrating from v0.1
sidebar_position: 10
---

# Migrating from v0.1

v0.2 rebuilds the filter subsystem around three decoupled concerns: a **filter element** owns its config schema,
backend DCA and which rows match; a **[filter control](./dev/filter-controls.md)** owns how the user supplies the
value and turns it into a typed value object; and reusable **[predicates](./dev/predicates.md)** write the SQL.
The invoker and DCA-callback subsystems are gone.

**If you only configure lists and filters in the Contao backend, the content stays but the schema changes:**
`tl_flare_filter` columns are renamed and a few settings were reshaped (see
[Database & Backend](#database--backend) — run `contao:migrate` **without deletes** until the migrated site is
verified). Templates and the content elements are
unchanged apart from the failure state described there. This guide is for everyone who upgrades; the
developer sections cover PHP extensions.

For the exhaustive list of deleted APIs, see [Removed in v0.2](./removed-in-v0.2.md).

## Namespaces & Classes

| v0.1 | v0.2 |
|---|---|
| `HeimrichHannot\FlareBundle\FilterElement\FooElement` | `HeimrichHannot\FlareBundle\Filter\Element\FooFilterElement` — all elements moved and renamed with a `FilterElement` suffix; the `::TYPE` strings (e.g. `flare_bool`) are unchanged, except `flare_calendar_current`, which is now `flare_time_window` (its class too: `FilterElement\CalendarCurrentElement` → `Filter\Element\TimeWindowFilterElement`) |
| `Specification\FilterDefinition`, `Collection\FilterDefinitionCollection` | `Filter\FilterCompound` — a single immutable value object; see [Filter Pipeline](./spec/filtering.md) |
| `FilterCollector\*` | `Filter\Collector\*`; `collect()` now returns `array<string\|int, FilterCompound>\|null` |
| `Form\Type\DateRangeFilterType` (Symfony form type) | `Form\Type\DateRangeFormType` — renamed; the query-side `Filter\Type\*FilterType` classes are now `Filter\Predicate\*Predicate` |
| `ListType\ListTypeInterface`, `ListType\AbstractListType` | `List\Driver\ListDriverInterface`, `List\Driver\AbstractListDriver` — "list types" are implemented by **list drivers**; the registered type aliases (e.g. `flare_news`) are unchanged |
| `ListType\NewsListType`, `ListType\GenericDataContainerListType`, ... | `List\Driver\NewsListDriver`, `List\Driver\GenericDataContainerListDriver`, ... — built-in drivers renamed accordingly (see [built-in list types](./reference/list-types.md)) |
| `Contract\ListType\*` | `Contract\ListDriver\*`; `DataContainerContract::getDataContainerName()` is now `resolveDataContainerTable()` — the old name lives on `ListDriverInterface` and resolves the runtime table from canonical config |

## Attributes

| v0.1 | v0.2 |
|---|---|
| `#[AsFilterElement(type:, formType:, palette:, method:, isTargeted:)]` | `#[AsFilterElement(type:, isTargeted:, value:)]` — palette moves into `buildDca()`, the form type into a [filter control](./dev/filter-controls.md), the invoked method is always `buildEffect()`; `value:` names the value class the element consumes (none = always intrinsic) |
| — | `#[AsFilterControl(type:)]` — registers a [filter control](./dev/filter-controls.md); new in v0.2 |
| `#[AsListType(type:, dataContainer:, palette:)]` | `#[AsListDriver(type:, dataContainer:)]` — renamed; palette moves into `buildDca()`; `dataContainer` is only a backend default for new records |
| `#[AsFilterInvoker]` | Removed — an element builds the same conditions whatever the list is rendered for; its context has no intent. Where the list view and the reader should differ, the filter [applies exclusively](./reference/filter-elements.md#apply-exclusively) to the list view (an expert setting on the filter, or `outputs:` / `withOutputs()` in code) |
| `#[AsFilterCallback]`, `#[AsListCallback]`, `#[AsFlareCallback]` | Removed — use [`buildDca()` / the DCA events](./dev/dca-builder.md) |

## Translations

The translation domains of the type labels are renamed after the components they label:

- filter elements: `flare_filter` → **`flare_filter_element`**
- list types: `flare_list` → **`flare_list_driver`**
- filter controls: the new **`flare_filter_control`**

If your extension labels its own elements or list types, rename its translation files accordingly (e.g.
`translations/flare_filter.de.php` → `flare_filter_element.de.php`).

## Filter Element API

The `__invoke(FilterInvocation $invocation, FilterQueryBuilder $qb)` entry point is replaced by a single
lifecycle method on the element, plus a separate control (see the
[custom filter elements guide](./dev/filter-elements/index.md) and the
[custom filter controls guide](./dev/filter-controls.md)):

| v0.1 | v0.2 |
|---|---|
| `formType:` attribute parameter | A [`FilterControlInterface`](./dev/filter-controls.md): `buildForm(FilterFormBuilderInterface $builder, ControlContext $context)`, `decode()`, `hydrate()` — registered with `#[AsFilterControl]` and chosen per filter record in the `control` field |
| `__invoke(FilterInvocation, FilterQueryBuilder)` | `buildEffect(FilterEffectBuilderInterface $builder, ElementContext $context, ?ValueInterface $value): void` — emit predicate calls instead of writing SQL |
| SQL written directly in the element | A [`PredicateInterface`](./dev/predicates.md) service; the element calls `$builder->addPredicate(MyPredicate::class, [...])` |
| `FilterInvocation->getValue()` | `$value` — a typed value object (`BoolValue`, `ChoiceValue`, `DateRangeValue`, `KeywordsValue`) — and `$context->get('key')` (resolved config) |
| `FilterQueryBuilder::abort()` in the element | `$builder->abort()` on the `FilterEffectBuilderInterface` (predicates may still use `FilterConditionsBuilder::abort()`) |
| `$filter->data` / `FilterData` | Removed. Programmatic runtime data is `FilterCompound::$value` — a fixed value without a control, an initial value with one |
| `IntrinsicContract` / `intrinsic` config option | Removed. An element without a value class is intrinsic; otherwise the editor leaves `control` blank (the `value` is then a fixed value) |
| `ChoicesBuilder::add(string\|int $key, Model\|... $value)` | `ChoicesBuilder::add(ChoiceObjectInterface $choice)` — pass a `ContaoModelChoice` or `ValueChoice`; `setLabelForModel()`, `getChoice()`, `addGroup()` and `removeGroup()` are gone |

## Contracts

| v0.1 contract | v0.2 equivalent |
|---|---|
| `FormDataContract::extractFormData()` | The control's `decode()` — returns a value object |
| `RuntimeValueContract::processRuntimeValue()` | Normalize values in the control's `decode()` or the element's `buildEffect()` |
| `IntrinsicValueContract::getIntrinsicValue()` | `$value` of a filter without a control — the fixed value |
| `HydrateFormContract::hydrateForm()` | The control's `hydrate()` |
| `FormTypeOptionsContract::handleFormTypeOptions()` | Build options directly in the control's `buildForm()`; third parties use `FilterControlBuildFormEvent` |
| `PaletteContract::getPalette()` | [`DcaContract::buildDca()`](./dev/contracts/dca-contract.md) |

New interfaces: `FilterElementInterface` (required, one method), `FilterControlInterface`,
`ValueProviderInterface`, the capability ports `ChoiceSourceContract` / `DateBoundsContract`,
`OptionsContract` (config schema), `TransformerContract` (source-to-config translation) and `DcaContract`
(backend DCA). `AbstractFilterElement` / `AbstractFilterControl` implement the optional ones.

## Events

| v0.1 | v0.2 |
|---|---|
| `FilterElementInvokingEvent` (`flare.filter_element.{type}.invoking`) | **No successor.** Add or remove filters in a `ListDriverBuildListEvent` (`flare.list_driver.{type}.build_list`), set `FilterCompound::$value` programmatically, or write a custom filter element |
| `FilterElementInvokedEvent` (`flare.filter_element.{type}.invoked`) | **No successor** — same alternatives |
| `FilterFormChildOptionsEvent` (`flare.form.{parent}.child.{name}.options`) | Removed — customize in the control's `buildForm()`, or listen to `FilterControlBuildFormEvent` (`flare.filter_control.{type}.build_form`) |
| `FilterElementFormTypeOptionsEvent` | Removed — same replacement as above |
| `PaletteEvent` (`flare.filter_element.{alias}.palette`, `flare.list.{type}.palette`) | `FilterElementBuildDcaEvent` (`flare.filter_element.{type}.dca`; for the calendar filter, `flare.filter_element.flare_calendar_current.palette` → `flare.filter_element.flare_time_window.dca`), `ListDriverBuildDcaEvent` (`flare.list_driver.{type}.dca`); controls have `FilterControlBuildDcaEvent` (`flare.filter_control.{type}.dca`) |
| `FilterDefinitionCreatedEvent` | `FilterCollectedEvent` — dispatched per filter collected from the database; `$event->filter` is replaceable |

`flare.form.{formName}.build` is now fired with a `FormHarnessBuildEvent` (formerly `FilterFormBuildEvent`); the
alias is unchanged. The `flare.filter_element.{type}.building` / `.built` events that existed during v0.2
development are gone as well.

The form attribute `flare.choices_builder`, which exposed a filter's `ChoicesBuilder` on the mounted field, was
removed: a control keeps its choices to itself and a value is read back through the choice objects' keys.

## Database & Backend

v0.2 renames the `tl_flare_filter` columns and replaces several settings. **Run `contao:migrate`** after
updating; the migrations below ship with the bundle.

:::warning Run the migrations without deletes

Run `contao:migrate` **without** `--with-deletes` and keep it that way until you have verified that the migrated
site works: lists, filters, filter forms and reader pages. The legacy columns are the only copy of the old
settings; the backfill reads them, and you need them to compare or to repeat a migration. Only then run the
proposed DROPs (see below).

:::

The migrations:

- `RenameFilterColumnsMigration` renames the columns (`ALTER TABLE ... CHANGE`, compatible with MySQL 5.7/8 and
  MariaDB): element columns get the prefix **`elm_`** (`fieldGeneric` → `elm_fieldGeneric`, ...), control columns
  **`ctl_`** (`label` → `ctl_label`, `isMultiple` → `ctl_isMultiple`, ...), and `formAlias` becomes **`alias`**.
  `RenameContentListColumnMigration` renames `tl_content.flare_list` to `flare_listId`.
- `BackfillFilterValuesMigration` fills the new framework columns from the legacy settings, **once per row**
  (tracked in the migration-managed marker column `legacyBackfilled`):
  - `control`: filters with `intrinsic` become a blank control; the others get the control matching their
    element — `flare_choice` (archive, field value, DCA select, Codefog tags), `flare_date_range`
    (date range, calendar current), `flare_keywords`, and for bools `flare_checkbox` (`boolMode` = binary) or
    `flare_choice_bool` (ternary).
  - `value`: from `preselect` / `prefill`, only where the old code actually read it, so no leftover becomes a
    restriction. An **intrinsic archive filter** gets its parent whitelist as its value instead (`{table}.{id}`
    keys), since without a control the value is now its restriction; bare preselect ids of controlled archive
    filters are qualified with the list's parent table.
  - `ctl_boolBinaryChoices`: `null_false` → `true_false` (the `NULL_FALSE` enum case is removed).
  - `ctl_hasEmptyOption` / `ctl_formatEmptyOption(Custom)` / `ctl_placeholder`: derived so choice widgets look
    the same as before (single-selects get an empty option unless expanded and mandatory; an old placeholder
    becomes the custom empty-option label).
- `RenameTimeWindowTypeMigration` renames the calendar filter's type key `flare_calendar_current` to
  `flare_time_window` in `tl_flare_filter`. See [The time window's type key](#the-time-windows-type-key).
- `RetireCalendarLimitMigration` retires the calendar filter's v0.1 setting *Restricted selection*
  (`elm_isLimited`; „Eingeschränkte Auswahl“ in German), found in v0.1 under the "Form Settings"
  („Formular-Einstellungen“) legend, **once per row** (tracked in the migration-managed marker column
  `calendarLimitRetired`). It waits until the columns are renamed, the backfill has run and the schema update has
  added `exclusive` and `outputs`, and runs only while
  `elm_isLimited` exists. Its changes, for the calendar filters only:
  - A filter that had *Restricted selection* **off** becomes **exclusive to the list view** (`exclusive` on,
    `outputs` = list view), so the reader, the breadcrumb and the lookup keep ignoring it, as in v0.1. Every
    intrinsic calendar filter of v0.1 is among them: its palette never showed the checkbox.
  - A side of the period whose mode is blank but whose date text v0.1 applied — a non-numeric text plain
    `strtotime()` reads — is switched on as *Date string (PHP)*, so the backend shows the bound that applies. An
    unreadable, a numeric and a time-span leftover (e.g. `this_week`, which v0.1 could not read) stay switched off.

  It changes no control and no value. Its result message counts the filters to check: "… N calendar filters with a
  control or a fixed value now stay within their period: check them". See
  [The calendar filter's period](#the-calendar-filters-period).

- `CalendarColumnsMigration` fills the calendar filters' new column pickers, **once per row** (tracked in the
  migration-managed marker column `calendarColumnsFilled`). It waits until the columns are renamed and the schema
  update has added the new fields, and runs only while `elm_hasExtendedEvents` exists. Every calendar filter gets
  `startTime`, `endTime`, *Consider recurrence* on with `recurring`, `recurrences` and `repeatEnd` — the columns v0.1
  hard-coded — and *Overlap* set to what *Extend events* (`elm_hasExtendedEvents`) was. A filter whose start picker
  is already set is only marked. See [The calendar filter's columns](#the-calendar-filters-columns).

**Migrations never delete.** `contao:migrate` is run **without** deletes (`--with-deletes` off, the default).
The legacy columns **`intrinsic`**, **`boolMode`**, **`preselect`** and **`prefill`**, and the
**`legacyBackfilled`** marker, remain in the table until you run the proposed DROPs manually
(`contao:migrate --with-deletes`) — do that only after you tested the migrated site, never before the backfill
has run, because the deletes destroy its source data. Drop `legacyBackfilled` together with the other legacy
columns, never on its own: the backfill uses it to remember that it has run. The same holds for
**`elm_isLimited`** and the **`calendarLimitRetired`** marker: drop them together, after the migrations have run.
And for **`elm_hasExtendedEvents`** and the **`calendarColumnsFilled`** marker: drop them together, and only after all
migrations and the schema update have run (a second `contao:migrate` without deletes is quiet); the migration reads
the old setting and its marker is what keeps it from running again.
On **MariaDB** the old index names may remain as duplicates of the renamed ones until the deletes have been run;
this is harmless.

Backend changes in the filter form:

- The `intrinsic` checkbox is replaced by the **Control** (`control`) field. Leave it blank for a filter that
  applies a fixed value (the new `value` field); choose a control for a filter the user can operate (then
  `value` is the initial value).
- `boolMode` and the `preselect` / `prefill` fields are gone; a bool filter offers both bool controls and swaps
  the palette on change.
- The calendar filter's *Restricted selection* (`is_limited`) is gone (see
  [The calendar filter's period](#the-calendar-filters-period)).
- The calendar filter has field pickers (*Field for the start*, *Field for the end*, *Consider recurrence* with its
  three fields) and *Overlap*, which replaces *Extend events* (see
  [The calendar filter's columns](#the-calendar-filters-columns)).
- **Check the per-field permissions of your non-admin user groups after the update.** Contao grants a new backend
  field to no group: the new fields, such as the calendar column pickers, *Overlap* and *Apply exclusively*, are
  hidden from editors until an admin ticks them in the group's *Field permissions* (`tl_flare_filter`).
- Every filter has the new expert setting [**Apply exclusively**](./reference/filter-elements.md#apply-exclusively)
  with its **Outputs** (today: *List view*). Off by default; the migration switches it on, with *List view*, for
  the calendar filters that had *Restricted selection* off (see
  [The calendar filter's period](#the-calendar-filters-period)).

## Behaviour Changes

- **Reader pages.** Only fixed values and the elements' own config bound the *whole list* — of filters that are
  not [exclusive](./reference/filter-elements.md#apply-exclusively); a filter exclusive to the list view does not
  bound the reader. A bool (or any) filter *with* a control no longer restricts reader pages — before, a bool
  `preselect` also acted as a fallback in validation.
- **Failed lists.** A broken filter element (with or without a control, including a missing required setting such
  as the target field), a stored control that no longer exists (e.g. of an uninstalled bundle) or whose config is
  broken, a broken fixed value, or two published filters sharing an alias make the list *fail* instead of silently
  dropping or replacing the filter: the list view renders the `list.failed` message (HTTP 200), and a reader of such
  a list answers 500. A control that cannot build its form field — its `buildForm()` throws, or a
  `FilterControlBuildFormEvent` listener throws a `FlareException` — fails the list view the same way, but not the
  reader, which builds no form. **Rename v0.1 aliases (`formAlias`) of filters with a control that contain a dot or
  start with a hyphen:** an alias names the filter's form field and must be a valid form name (letters a–z, digits,
  `_`, `-` and `:`, not starting with `-` or `:`); such a filter now fails its list — the list view and its reader,
  which answers 500 —, and the backend no longer saves such an alias. A controlled filter that fails with a value is retried once without it: if that works only the value is dropped (warning logged); if it fails too, the element config is broken and the list fails closed like a fixed filter. Custom
  list templates that replace `flare_listview` should check `flare_list.failed`. An unreadable initial value
  only drops the value; the control stays. The backend marks each filter issue on the filter's row, edit form
  and above the filter list: programming error (bug), duplicate alias (copy-x), broken (bone-fracture),
  ineffective (engine) and warning (badge-exclamation-point, or the icon its listener names) — a hint that never
  fails the list, e.g. for a publication filter that applies exclusively, so the reader shows unpublished entries.

### The calendar filter's period

In v0.1 the calendar filter (`flare_calendar_current`, now `flare_time_window`) mixed two purposes behind
*Restricted selection* (`is_limited`): a hard bound the entries must lie in, and a preselection the visitor could leave. Its period always
bounded the list view, but the reader only with `is_limited` on: with it off, the filter skipped itself in the
reader, so the reader and the breadcrumb ignored it. Intrinsic calendar filters never showed the checkbox, so they
all had it off.

v0.2 has one rule, v0.1's behavior with `is_limited` on: the configured period bounds every list the filter applies
to, and a value only narrows within it (see
[Time window](./reference/filter-elements.md#time-window)). To keep v0.1's reader, the migration
makes every calendar filter that had `is_limited` off
[exclusive to the list view](./reference/filter-elements.md#apply-exclusively): after the update its edit form shows
**Apply exclusively** ticked, with **List view** under *Outputs*, in the expert settings. The reader, the breadcrumb
and the lookup ignore such a filter, as in v0.1; the list view follows the one rule. A filter that had `is_limited` on
stays not exclusive and keeps bounding the list view and the reader.

No list view becomes wider than in v0.1 and no reader narrower, except as listed under the other changes below.
Where `is_limited` was off, the list view can become **narrower**:

- **`is_limited` off, with a control:** in the list view the period becomes a bound the visitor cannot leave, and it
  limits the control's date inputs. What the list view shows before the visitor changes anything stays the same.
- **`is_limited` off, no control, with a stored value:** in the list view the value narrows within the period
  instead of replacing it. The list view can become narrower, or empty where value and period do not overlap.

The migration's result message counts exactly these filters — the calendar filters that had `is_limited` off and
have a control, or a stored value with at least one side set: "… N calendar filters with a control or a fixed value
now stay within their period: check them". Check them after the update.

The other changes:

- **A side in the mode *Set custom date*** (an absolute date) applies as configured, in the list view, where the
  filter is exclusive by the migration. v0.1 ignored the date, or misread the stored timestamp as a time in the
  year 2000 on the current day. A side v0.1 ignored narrows the list, whether it is a start or an end; one misread
  as a start in 2000 narrows it too; where it was misread as an end in 2000 and emptied the list, the list shows
  entries again.
- **A numeric leftover of a switched-off side** stops applying: where it emptied the list as a misread end, the list
  shows entries again; where `strtotime()` read it as a working date or time (`20260101`, `0900`), that bound goes
  and the list can become wider.
- **A configured side with unreadable text** fails the list instead of being ignored; the backend marks such filters
  as broken and rejects unreadable text on save.
- **`is_limited` on, with a control:** a side the migration switches on now also limits the control's date inputs;
  it already bounded the entries, so only the form changes.

For a filter that had `is_limited` off, the migration has already done the reader's half: the filter is exclusive
to the list view, so the reader is as in v0.1. To get the old list-view behavior of a narrowed filter back too,
configure it:

- **The period as a preselection the visitor can leave:** keep the filter with its control and exclusive to the list
  view, switch both sides of its period off and store the period as its value (the control's initial value; relative
  expressions such as `today` are allowed).
- **A fixed value that replaces the period:** switch off each side of the period the stored value sets, so the value
  alone bounds that side of the list view.

Where the reader should be bounded too, untick **Apply exclusively**, or add a second calendar filter that is not
exclusive with the wider bound.

### The time window's type key

The calendar filter's type is `flare_time_window` (*Time window* / *Zeitfenster*); its v0.1 key was
`flare_calendar_current`, and its element class `CalendarCurrentElement` is now `TimeWindowFilterElement`.
`RenameTimeWindowTypeMigration` renames the stored filters when you run `contao:migrate`. Code that names the type
or the service id uses the new key: `huh.flare.filter_element.flare_calendar_current` →
`flare.filter_element.flare_time_window`. A v0.1 listener of the element's named events needs the
[event table](#events) as well (`flare.filter_element.flare_calendar_current.palette` →
`flare.filter_element.flare_time_window.dca`).

Do not restore a version or an undo record from before the upgrade: it brings the old key back. If it happened,
`contao:migrate` renames it again, but the v0.1 settings of that row are not recovered.

A backend filter panel that has the old type selected (the selection is kept in the user session) shows no
filters: clear it and select **Type** again.

### The calendar filter's columns

In v0.1 the calendar filter worked only on `tl_calendar_events`: its columns were fixed and its type was offered in
every list, which then failed when its query ran. v0.2 lets the editor pick the columns (see
[Columns](./reference/filter-elements.md#columns)), so it works on any table with Unix-timestamp date columns.

The migration `CalendarColumnsMigration` sets every existing calendar filter to the columns v0.1 read, with
recurrence on, and turns *Extend events* into *Overlap*. The filters then match what they matched before, on
`tl_calendar_events` and on every other table, apart from the changes below. Run the migrations before you edit such a
filter: the migration treats each filter once and never touches one an editor changed afterwards. Run
`contao:migrate --with-deletes` only after all migrations and the schema update have run, as the upgrade note above
says; the deletes drop `elm_hasExtendedEvents` together with the marker.

Matching changes where an entry has an empty or inconsistent date:

- **An end before the start never matches.** v0.1 matched it by its start, or by its end with *Extend events*.
  Contao can write such an end: *Add time* with a one-day event from 18:00 to 10:00.
- **An entry without a start never matches.** v0.1 could match it by its end with *Extend events*. Contao never
  writes an empty start.
- **A configured stop before the configured start breaks the filter** (list fails, backend marks it) instead of
  matching nothing.

On custom tables, which v0.1 read through the same fixed columns:

- **An end of `0` is no end.** A row with start 300, end `0` and a period 0–200 matched before; now it is a point at
  300 and does not.
- **A recurring row with an empty number of recurrences and an empty repeat end** now counts as unlimited.
- **A table without `endTime` breaks the filter.** v0.1 read the end only with *Extend events*, so with it off a
  calendar filter worked on a custom table that has `startTime` and the recurrence columns but no `endTime`. The
  migration sets *Field for the end* to `endTime` on every calendar filter, so such a filter is broken after the
  upgrade: the list fails where the filter applies, and the backend marks the filter. Clear *Field for the end* on
  such filters.

Code that adds `TimeWindowPredicate` itself must name the columns; see
[Predicates](./reference/predicates.md#timewindowpredicate).

## Engine Contexts → Intents

The engine's contexts are renamed to **intents**: an intent says what a list is rendered for — an interactive
page, a reader validation, a count — and its type selects the projector. Behavior is unchanged.

| v0.1 | v0.2 |
|---|---|
| `Engine\Context\ContextInterface` | `Engine\Intent\IntentInterface` |
| `Engine\Context\InteractiveContext`, `ValidationContext`, `AggregationContext` | `Engine\Intent\InteractiveIntent`, `ValidationIntent`, `AggregationIntent` |
| `Engine\Context\Interface\FormContextInterface`, `PaginatedContextInterface`, `SortableContextInterface` | `Engine\Intent\FormIntentInterface`, `PaginatedIntentInterface`, `SortableIntentInterface` |
| `Engine\Context\Factory\InteractiveContextFactory`, `ValidationContextFactory`, `AggregationContextFactory` | `Engine\Intent\Factory\InteractiveIntentFactory`, `ValidationIntentFactory`, `AggregationIntentFactory` |
| `Engine\Context\ReaderUrlConfigCreatorTrait` | `Engine\Intent\ReaderUrlConfigCreatorTrait` |
| `ContextInterface::getContextType()` | `IntentInterface::getIntentType()` (same return values, e.g. `interactive`) |
| `Engine::getContext()`, `Engine::with(context: …)` | `Engine::getIntent()`, `Engine::with(intent: …)` |
| `EngineFactory::createEngine(context: …)` | `EngineFactory::createEngine(intent: …)` |
| `AggregationContextFactory::createFromConfig()` | `AggregationIntentFactory::createFromIntent()` |
| `ListQueryConfig::$context` (e.g. `$event->config->context` in a `ModifyListQueryStructEvent` listener), the loader configs' `$context` | `$intent` — an un-migrated `$event->config->context instanceof …` check silently fails |
| `ProjectorInterface::supports()`/`priority()`/`project()` with a `ContextInterface $context` | the same methods with an `IntentInterface $intent` |
| `ReaderRenderEvent::getContext()`, `getListSpecification()` | the public readonly properties `$event->intent`, `$event->list` |
| `flare_project(spec, config)` (Twig) | `flare_project(list, intent)` — only the named-argument names changed |

## ListSpecification → ListCompound

`ListSpecification` is replaced by the immutable `List\ListCompound`, built by the `List\ListCompoundBuilder`
(see [List & Filter Compounds](./spec/compounds.md)); programmatic construction goes through the
`ListCompoundFactory` service, which accepts a driver instance or a registered type alias and resolves the
list's data container definitively. The list carries the driver instance as `$list->driver`; the main
table is `$list->dc`. Filters are a keyed `array<string, FilterCompound>`
instead of a `FilterDefinitionCollection`. While a list is being built (a driver's `buildList()` hook
or a `ListDriverBuildListEvent` listener), use the mutable builder; on a finished list, use the withers:

| v0.1 | v0.2 |
|---|---|
| `$spec->getFilters()->add($definition)` | `$builder->addFilter($filter)` while building; `$list = $list->withFilter($filter)` afterwards |
| `$spec->getFilters()->set('name', $definition)` | `$builder->addFilter($filter, 'name')` while building; on a finished list `$list->withFilter($filter)`, keyed by the filter's alias. Neither replaces: **a taken key or a duplicate alias throws a `FlareException`** (remove the filter first with `removeFilter()` / `withoutFilter()`) |
| `$spec->getFilters()->hasType('flare_bool')` | `hasFilterInstance(BooleanFilterElement::class)` on builder or list |
| — | `$builder->getFilter('name')`, `$builder->removeFilter('name')`, `$list->withoutFilter('name')` |
| `$definition->forceTargetAlias('alias')` | `$filter->withTargetAlias('alias')` — **returns a new instance** (`FilterCompound` is immutable) |

Element `define()` factories (e.g. `PublishedFilterElement::define()`,
`SimpleEquationFilterElement::define(...)`) were removed: construct a
[`FilterCompound`](./dev/filter-elements/index.md#9-programmatic-filters-without-a-backend-record) directly with the element's
type alias and canonical config, e.g.
`FilterCompoundFactory::create(element: PublishedFilterElement::TYPE, config: [...])`.

## Before / After

A minimal v0.1 element and its v0.2 equivalent:

```php
// v0.1
#[AsFilterElement(type: 'app_city', formType: TextType::class, palette: '{filter_legend},fieldGeneric')]
class CityElement extends AbstractFilterElement
{
    public function __invoke(FilterInvocation $invocation, FilterQueryBuilder $qb): void
    {
        if (!$value = $invocation->getValue()) {
            return;
        }

        $qb->where($qb->column('city') . ' = :city', ['city' => $value]);
    }
}
```

```php
// v0.2 — the element
#[AsFilterElement(type: 'app_city', isTargeted: true, value: KeywordsValue::class)]
class CityFilterElement extends AbstractFilterElement
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->define('field')->default('city')->allowedTypes('string');
    }

    protected function transformFilterModel(ConfigBuilder $config, FilterModel $model): void
    {
        $config->set('field', $model->elm_fieldGeneric ?: 'city');
    }

    public function buildDca(DcaBuilderInterface $builder, DcaContext $context): void
    {
        $builder->palette('{filter_legend},elm_fieldGeneric');
    }

    public function buildEffect(
        FilterEffectBuilderInterface $builder,
        ElementContext               $context,
        ?ValueInterface              $value,
    ): void {
        if (!$value = $this->expectValue($value, KeywordsValue::class)) {
            return;
        }

        $builder->addPredicate(SimpleEquationPredicate::class, [
            'operand_left' => $context->get('field'),
            'operator' => SqlEquationOperator::EQUALS,
            'operand_right' => $value->keywords,
        ]);
    }
}
```

The text input is no longer part of the element: the built-in `flare_keywords` control (also a `KeywordsValue`
producer) is selectable for this element in the backend. A custom input would be a
[filter control](./dev/filter-controls.md).
