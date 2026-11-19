---
title: Removed in v0.2
sidebar_position: 11
---

# Removed in v0.2

Exhaustive list of APIs deleted in v0.2. For how to replace them, see
[Migrating from v0.1](./migrating-from-v0.1.md).

## Attributes

- `#[AsFilterInvoker]` (was deprecated in v0.1)
- `#[AsFilterCallback]`
- `#[AsListCallback]`
- `#[AsFlareCallback]` (internal base attribute)
- `#[AsListType]` — renamed to `#[AsListDriver]` (see [behavioral notes](#behavioral-notes))
- Parameters removed from kept attributes: `#[AsFilterElement]` lost `palette`, `formType`, and `method`
  (it gained `value:`, the element's value class);
  `#[AsListType]` lost `palette` on its way to becoming `#[AsListDriver]`

## Classes

- `Engine\Context\*` — the engine contexts, their interfaces, factories and `ReaderUrlConfigCreatorTrait` are
  renamed to `Engine\Intent\*` (see [migrating](./migrating-from-v0.1.md#engine-contexts--intents))
- `Specification\FilterDefinition`
- `Specification\Factory\FilterDefinitionFactory`
- `Specification\DataSource\FilterDataSourceInterface`
- `Collection\FilterDefinitionCollection` and `Collection\AbstractCollection` (the whole `src/Collection/` namespace)
- `Filter\FilterInvocation`
- `Filter\FilterInvokerInterface`, `Filter\ServiceMethodFilterInvoker`
- `Filter\Resolver\FilterInvokerResolver`, `Filter\Resolver\FilterValueResolver`
- `Registry\FilterInvokerRegistry`
- `Manager\FlareCallbackManager`
- `Registry\FlareCallbackRegistry`, `Registry\Descriptor\FlareCallbackDescriptor`
- `DataContainer\FlareCallbackContainerInterface`
- `Contract\Config\PaletteConfig`, `Contract\Config\ListItemProviderConfig`
- `Util\MethodInjector`
- `Filter\FilterData` and `FilterCompound::$data` / `FilterCompound::withData()` — programmatic runtime values are `FilterCompound::$value`
- `Filter\FilterExecutor` and `Filter\FilterBuilder` — replaced by the `ListQueryDirector`,
  `FilterEffectBuilderInterface` and `FormulaBuilder`
- `Filter\FilterScope` — replaced by the role-typed `Filter\ElementContext` (element hooks and ports) and
  `Filter\ControlContext` (control hooks); `$context->get('key')` reads the calling component's own config, and
  `ControlContext::forElement()` hands element ports their context. `FilterScope::ATTR_SELF` became
  `Form\FilterFormBuilderInterface::ATTR_CONTEXT`, `FilterScope::ATTR_SINGLE_FIELD` became
  `Form\FilterMount::ATTR_SINGLE_FIELD`
- `FilterEffectBuilder::$context` and `FilterEffect::$context` — the element receives the context as a
  `buildEffect()` parameter; `FilterEffectBuilder::build()` is internal, elements see only
  `FilterEffectBuilderInterface`
- `FilterCompound::$type`, `FilterCompound::$config`, `FilterCompound::$controlConfig`,
  `FilterCompound::$controlType` — a filter now holds an
  `ElementBinding` and an optional `ControlBinding`, each with `component`, `type` and a `ComponentConfig`:

  | Removed | Replacement |
  |---|---|
  | `$filter->element` (the element) | `$filter->element->component` — in a control hook: `$context->element()`, or `$context->element(SomeContract::class)` for a port |
  | `$filter->type` | `$filter->element->type` |
  | `$filter->config['key']` | `$filter->element->config->get('key')` — in a hook: `$context->get('key')` |
  | `$filter->control` (the control) | `$filter->control?->component` |
  | `$filter->controlConfig['key']` | `$filter->control?->config->get('key')` — in a control hook: `$context->get('key')` |
  | `$filter->controlType` | `$filter->control?->type` |
  | `FilterCompound::withControl($control, $config, $type)` | `FilterCompound::withControl(?ControlBinding)` |

- `DcaContext::getFilterScope()` — replaced by `DcaContext::getElementContext()`
- `Util\Fingerprint` — value objects express their identity through `ValueInterface::fingerprint()`
- `Filter\Value\ParentRefValue` (use `ChoiceValue` of `ContaoModelChoice` references)
- `ChoicesBuilder::setLabelForModel()`, `::getChoice()`, `::addGroup()`, `::removeGroup()` and the `@api`
  string/model forms of `::add()` — `add()` takes a `ChoiceObjectInterface` (`ContaoModelChoice`, `ValueChoice`)
- The `flare.choices_builder` attribute on mounted filter form fields
- `BoolBinaryChoices::NULL_FALSE` — migrated to `TRUE_FALSE`
- `Engine\View\HandlesModelsTrait` and `Engine\View\LinksToReaderTrait` — the views hand out
  [entries](./templating.mdx#entries) (`List\Entry\Entry`), no Contao models:

  | Removed | Replacement |
  |---|---|
  | `InteractiveView::getModels()`, `InteractiveView::getModel($id)` | the entries of `InteractiveView::getEntries()`; a model only where a Contao API needs one, loaded by `meta.modelRef` through the table's finder: `Model::getClassFromTable($ref->table)::findById($ref->id)` (see [Enriching Entries](./dev/entries.md#8-contao-apis-that-need-a-model)) |
  | `ValidationView::getModel($id)`, `ValidationView::getEntry($id)` | `ValidationView::lookup($id)` (membership in the whole list, by the reader's rules) |
  | `ValidationView::getModelByAutoItem($autoItem)` | `ValidationView::getEntryByAutoItem($autoItem)`, which now returns an `Entry` |
  | `InteractiveView::to()`, `ValidationView::to()` | `Entry::to()` of an entry, or of a lookup's result |

- `Reader\ReaderRequestAttribute`, `Reader\Factory\ReaderRequestAttributeFactory` and
  `Reader\Resolver\ReaderRequestAttributeResolver` — the reader's state lives in the request-scoped
  `Contao\Reader\ReaderResolver`, shared by the reader and the breadcrumb
- `Util\EntryCache`
- `Contao\ListEntry\EntryModelFactory` (v0.2 development only) — no entry becomes a model: load the record
  by `meta.modelRef` through the table's finder (see
  [Enriching Entries](./dev/entries.md#8-contao-apis-that-need-a-model))
- `ValidationLoader::fetchEntryById()` (also on `ValidationLoaderInterface`) — `fetchEntriesByIds()` loads members
  by id
- `ElementContext::$intent` and `ControlContext::$intent` (v0.2 development only) — no element or control sees the
  intent; where the list view and the reader should differ, the filter
  [applies exclusively](./reference/filter-elements.md#apply-exclusively) to the list view
- `Engine\Intent\ConfigurationIntent` (v0.2 development only) — it existed only as the backend contexts' intent
- `ListCompound::hash()` (v0.1: `ListSpecification::hash()`) and `FilterCompound::fingerprint()` (v0.1:
  `FilterDefinition::hash()`) — no successor. Value objects keep `ValueInterface::fingerprint()`

## Contracts

- `Contract\PaletteContract`
- `Contract\FilterElement\FormDataContract`
- `Contract\FilterElement\FormTypeOptionsContract`
- `Contract\FilterElement\HydrateFormContract`
- `Contract\FilterElement\IntrinsicValueContract`
- `Contract\FilterElement\RuntimeValueContract`
- `Contract\FilterElement\IntrinsicContract` — an element without a value class is intrinsic; otherwise the
  filter record's `control` field is left blank
- `FilterElementInterface::buildForm()` and `::buildFilter()` — replaced by `buildEffect()` on the element and
  `buildForm()` / `decode()` / `hydrate()` on a [filter control](./dev/filter-controls.md)
- Old hook signatures: `buildEffect(FilterEffectBuilder, ?ValueInterface)` is now
  `buildEffect(FilterEffectBuilderInterface, ElementContext, ?ValueInterface)`; controls take a `ControlContext`
  in `decode(mixed, ControlContext)` and `hydrate(?ValueInterface, ControlContext)`; `buildForm()`,
  `ChoiceSourceContract::buildChoices()` and `DateBoundsContract::getDateBounds()` take the role-typed context

## Events

- `FilterElementInvokingEvent`
- `FilterElementInvokedEvent`
- `FilterElementFormTypeOptionsEvent`
- `FilterFormChildOptionsEvent`
- `PaletteEvent`
- `FilterDefinitionCreatedEvent`
- `FilterElementBuildingEvent` and `FilterElementBuiltEvent` (v0.2 development only) — and with them
  `FilterElementInvokingEvent` / `FilterElementInvokedEvent` have **no successor**: use `ListDriverBuildListEvent`
  (`flare.list_driver.{type}.build_list`), a programmatic `FilterCompound::$value`, or a custom filter element
- The `Model` properties of the reader events — `ReaderPageMetaEvent::$displayModel`,
  `ReaderRenderEvent::$displayModel`, `ReaderSchemaOrgEvent::$model` — and `ReaderUrlGeneratedEvent::$model`:
  each event carries the `Entry` as `$entry` (see [Events](./dev/events.md#5-reader-lifecycle))
- `ReaderRenderEvent::$pageMeta` — change the page metadata in `ReaderPageMetaEvent`, which is dispatched once, also
  for the breadcrumb

### Named event aliases

- `flare.filter_element.{type}.invoking`, `.invoked` (and the interim `.building`, `.built`) → removed without
  replacement
- `flare.filter_element.{alias}.palette` → `flare.filter_element.{type}.dca`; `flare.list.{type}.palette` →
  `flare.list_driver.{type}.dca`. A listener of `flare.filter_element.flare_calendar_current.palette` listens to
  `flare.filter_element.flare_time_window.dca` now.
- `flare.form.{parentFormName}.child.{formName}.options` → removed without a named replacement
  (use `flare.filter_control.{type}.build_form`)

## Database

- `tl_flare_filter` columns `intrinsic`, `boolMode`, `preselect`, `prefill` (field definitions removed; the
  columns and their data remain until deletes are run manually, as does the `legacyBackfilled` marker
  column) — replaced by `control` and `value`; see [Database & Backend](./migrating-from-v0.1.md#database--backend)
- All other `tl_flare_filter` columns keep their data under new names: `elm_*` / `ctl_*` prefixes and
  `formAlias` → `alias` (`contao:migrate`)
- `tl_flare_filter.elm_isLimited` (v0.1: `isLimited`), the calendar filter's *Restricted selection* (field
  definition removed; the column remains until deletes are run manually, as does the `calendarLimitRetired` marker
  column) — its behavior is now the calendar filter's only rule, and a filter that had it off is now exclusive to
  the list view; see
  [The calendar filter's period](./migrating-from-v0.1.md#the-calendar-filters-period)

## Twig

- `flare_enclosure_files()` — deprecated since v0.1, removed in v0.2; a replacement based on the virtual
  file system is planned for a future release
- Contao models in list and reader templates (see [Templating / Entries](./templating.mdx#entries)):

  | Removed | Replacement |
  |---|---|
  | `flare_list.to(id)` | `entry.to` |
  | `flare_list.models`, `flare_list.model(id)` | the entries of `flare_list.entries`; related records via `flare_related(entry, column)` |
  | `flare_reader.to(id)` | `flare_reader.lookup(id).to ?? null` — `lookup()` returns `null` for an id outside the list, and reading `.to` on `null` fails in debug mode (`strict_variables`) |
  | the reader template variable `model` | `entry` |

- `flare_content()`, `flare_enclosure()` and `flare_schema_org()` take an entry instead of a model
  (`flare_enclosure()` still accepts a row array)

## Translations

- The `flare_filter` domain (filter element labels) — renamed to `flare_filter_element`, next to the new
  `flare_filter_control` domain of the control labels
- The `flare_list` domain (list type labels) — renamed to `flare_list_driver`

## Behavioral notes

- Bool filters with a control no longer restrict reader pages: only fixed values and the elements' own config
  bound the whole list — of filters that are not
  [exclusive](./reference/filter-elements.md#apply-exclusively); an exclusive filter bounds only its outputs.
- The calendar filter (`flare_time_window`) is bounded by its configured period in every list it applies to;
  a value narrows within it instead of replacing it. A filter that had *Restricted selection* off is made
  exclusive to the list view by the migration, so the reader keeps ignoring it, as in v0.1 (see
  [The calendar filter's period](./migrating-from-v0.1.md#the-calendar-filters-period)).
- A list with a broken filter element (with or without a control), a broken fixed value, or two published
  filters sharing an alias now renders `list.failed` (HTTP 200) instead of an empty or unfiltered result; its
  reader answers 500.
- `ListCompound::withFilter()` and `ListCompoundBuilder::addFilter()` throw a `FlareException` on a duplicate alias
  (`addFilter()` also on a taken key) instead of replacing the filter.
- `flare_list.entries` (`InteractiveView::getEntries()`) is a collection of `Entry` objects instead of an array of
  rows; `ReaderUrlGeneratorInterface::generate()` takes an `Entry`. Reader URLs are percent-encoded by the router
  only, and `ReaderUrlGeneratedEvent::$autoItem` is the decoded URL text.
- Reader and breadcrumb no longer take a record from Contao's model registry: an entry outside the list's filters
  answers 404, even when the record was loaded earlier in the request.
- An archive filter (`flare_archive`) **without a control** is restricted by its `value` only. The element ignores
  `whitelist_parents`, `group_whitelist_parents` and `use_whitelist_for_options_only` then — also when they are
  passed to `FilterCompoundFactory::create()` — and without a value the filter restricts nothing. Code that built an
  intrinsic archive filter from a whitelist must pass the archives as its `value` (a `ChoiceValue`) instead.

- Filter element classes moved from `FilterElement\` to `Filter\Element\` and gained a `FilterElement`
  class-name suffix — a rename rather than a removal, but any `use` statement referencing the old FQCNs
  breaks. The backend `::TYPE` strings are unchanged, so **existing database records keep working** — with one
  exception: `flare_calendar_current` is now `flare_time_window`, and its class `FilterElement\CalendarCurrentElement` is now
  `Filter\Element\TimeWindowFilterElement`. `RenameTimeWindowTypeMigration` renames the stored rows (see [The time window's type key](./migrating-from-v0.1.md#the-time-windows-type-key)).
- List types are now implemented by **list drivers** — again a rename rather than a removal:
  `#[AsListType]` → `#[AsListDriver]`, `ListType\ListTypeInterface` → `List\Driver\ListDriverInterface`,
  `ListType\AbstractListType` → `List\Driver\AbstractListDriver`, `Contract\ListType\*` →
  `Contract\ListDriver\*`, and the built-in classes accordingly (e.g. `NewsListType` → `NewsListDriver`).
  The registered type aliases are unchanged, so **existing database records keep working**.
- `Contract\ListDriver\DataContainerContract::getDataContainerName()` was renamed to
  `resolveDataContainerTable()`; `getDataContainerName(array $config)` now lives on
  `ListDriverInterface` and resolves the list's runtime table from the canonical config.
- Palettes for `tl_flare_filter` / `tl_flare_list` are no longer declared statically or via callback
  attributes; they are assembled at runtime by each type's `buildDca()`
  (see [Backend DCA Building](./dev/dca-builder.md)).
