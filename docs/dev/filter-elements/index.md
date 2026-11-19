# Custom Filter Elements

A filter element owns **what rows match**. It owns:

- its **config schema** — `configureOptions()` + `configureTransformers()`
- its **backend DCA** representation — `buildDca()`
- the **translation** of its config and the filter's value into query fragments — `buildEffect()`

How the user *supplies* the value (checkbox, select, date inputs, ...) is not the element's concern: that is the
job of a [filter control](../filter-controls.md), which the editor picks per filter record. The two meet in a
typed **value object** (`BoolValue`, `ChoiceValue`, `DateRangeValue`, `KeywordsValue`).

Elements never write SQL themselves — that is the job of reusable [predicates](../predicates.md), which
elements add from `buildEffect()`. For the filter elements that ship with FLARE, see the
[built-in filter elements reference](../../reference/filter-elements.md).

```
FilterControl   how the user supplies the value; turns submitted form data into a value object
Value object    what the user said, typed
FilterElement   what rows match: applies its config and the value object, emits predicates
Predicate       turns bound arguments into SQL conditions
```

## 1. Registration (`#[AsFilterElement]`)

Annotate your class with `#[AsFilterElement]` and extend `AbstractFilterElement`:

```php
use HeimrichHannot\FlareBundle\DependencyInjection\Attribute\AsFilterElement;
use HeimrichHannot\FlareBundle\Filter\Element\AbstractFilterElement;
use HeimrichHannot\FlareBundle\Filter\Value\KeywordsValue;

#[AsFilterElement(type: 'app_city', isTargeted: true, value: KeywordsValue::class)]
class CityFilterElement extends AbstractFilterElement
{
    // ...
}
```

### Attribute Parameters:
- **`type`**: Unique identifier of the element — the value stored in `tl_flare_filter.type`.
  The backend labels an element with the translation of its type in the `flare_filter_element` domain (e.g.
  `translations/flare_filter_element.en.php` returning `['app_city' => 'City']`); without one, it shows the type
  itself.
- **`isTargeted`**: (Optional) Boolean. If true, the filter respects the table alias configured on the
  filter record (see [target aliases](../../spec/filtering.md#5-target-aliases)).
- **`value`**: (Optional) The **value class** the element consumes in `buildEffect()`. The editor can choose
  among all [controls](../filter-controls.md) that produce this class, and the backend shows the matching
  `value` field. Without it the element has no runtime value and is always intrinsic (e.g. `flare_published`,
  `flare_simpleEquation`). An element declaring a value class for which no
  [value provider](../filter-controls.md#4-value-providers) exists fails the container build.

:::info[Changed in v0.2]

`palette`, `formType` and `method` were removed: the palette is built in [`buildDca()`](#4-backend-dca-builddca),
and the query translation always happens in [`buildEffect()`](#5-query-translation-buildeffect). There is no
`buildForm()` on elements any more, and no `IntrinsicContract`: an element without a value class is
intrinsic, and for every other element the editor leaves the *control* blank to apply it with a fixed value.

:::

## 2. The Interfaces

Every element implements `FilterElementInterface`, which has a single method — the builder (the output channel)
comes first, then the context, then the value:

```php
public function buildEffect(
    FilterEffectBuilderInterface $builder,
    ElementContext               $context,
    ?ValueInterface              $value,
): void;
```

Elements with configuration additionally implement [`OptionsContract`](../contracts/index.mdx) and
[`TransformerContract`](../contracts/index.mdx):

```php
public function configureOptions(OptionsResolver $resolver): void;

public function configureTransformers(TransformerMap $transformers): void;
```

`AbstractFilterElement` implements all of the above, plus
[`IsSupportedContract`](../contracts/is-supported-contract.md) (returns `true`) and
[`DcaContract`](../contracts/dca-contract.md) (no-op). Only `configureOptions()` and the protected
`transformFilterModel()` hook are abstract; `buildDca()` and `buildEffect()` default to no-ops. It also
provides `expectValue()` (see [below](#5-query-translation-buildeffect)).

### The `ElementContext` and the `FilterEffect`

A filter is applied in two stages:

1. **`ElementContext`** (`HeimrichHannot\FlareBundle\Filter\ElementContext`, final readonly) is *value-free*: the
   situation an element hook runs in. Everything that happens before a value exists receives a context —
   [capability ports](../filter-controls.md#3-capability-ports) get an `ElementContext`, controls a
   [`ControlContext`](../filter-controls.md#2-the-interface) — and so does `buildEffect()`.

   | Member | Description |
   |---|---|
   | `$context->get('key')` | The element's **own** resolved config value (validated against `configureOptions()`). A key the schema does not define throws `UndefinedConfigKeyError`; an option defined without default and not set reads as `null` |
   | `$context->has('key')` | Whether the element's own config holds a value for the key |
   | `$context->list` | The [`ListCompound`](../../spec/compounds.md) the filter belongs to, e.g. `$context->list->dc` |
   | `$context->filter` | The [`FilterCompound` value object](../../spec/filtering.md#1-the-filtercompound-value-object), e.g. `$context->filter->control?->config->get('label')` to read the control's config |

   The context has no intent: an element produces the same conditions whatever the list is rendered for. Where the
   list view and the reader differ, the editor configures it on the filter — it
   [applies exclusively](../../reference/filter-elements.md#apply-exclusively) to the list view —, not the element.

2. **`FilterEffect`** is the element's *product* for one invocation: the formula of predicates the element
   produced for a given value. Elements contribute to it through the `FilterEffectBuilderInterface` in
   `buildEffect()`; only the query director builds one.

:::warning A misspelled key is a programming error

`UndefinedConfigKeyError` extends `\Error`, not `\Exception`, so no filter failure handling catches it: the filter
is not retried without its value, not skipped, and the list does not degrade to its "could not be created" state —
the request fails (FLARE catches `\Exception`, never `\Throwable`, so the error reaches you unwrapped), and the typo
surfaces during development instead of silently widening the list. Only the backend's filter inspection catches it,
outside debug mode, to mark the filter with a bug icon instead of failing the filter overview.

:::

## 3. Config Schema (`configureOptions` + `configureTransformers`)

`configureOptions()` declares the element's canonical config with Symfony's `OptionsResolver`.
`configureTransformers()` declares how stored sources translate onto that schema: it registers one
transformer per source class on a `TransformerMap`. Everything downstream — `buildDca()`,
`buildEffect()` — works with the resolved config, never with raw DCA rows, which is what makes filters
equally usable from the database, PHP, and Twig.

Both methods are declarative, memoizable setup: they are run once per element class, not per filter.

If either fails — a config that violates the schema, or a transformer that throws, e.g. a `ValueError` while
parsing an enum from a broken record — FLARE wraps the error in a `FilterException` that names the element and
the record (`tl_flare_filter.42`). For an element this fails the list closed; for a control it drops the
control (see [failure handling](../../spec/filtering.md#6-failure-handling)).

`AbstractFilterElement` already registers a transformer for `FilterModel` (a stored `tl_flare_filter`
record) that delegates to the abstract `transformFilterModel()` hook — for most elements, that hook is
all you implement. All deserialization, casting, and enum parsing belongs there. **Element columns carry the
`elm_` prefix** — a column belongs to the element if its value changes *which rows match*; columns that only
change what the user sees or can submit belong to the control (`ctl_`):

```php
use HeimrichHannot\FlareBundle\Config\ConfigBuilder;
use HeimrichHannot\FlareBundle\Model\FilterModel;

public function configureOptions(OptionsResolver $resolver): void
{
    $resolver->define('field')->default('city')->allowedTypes('string');
}

protected function transformFilterModel(ConfigBuilder $config, FilterModel $model): void
{
    $config->set('field', $model->elm_fieldGeneric ?: 'city');
}
```

Third parties can register transformers for additional source classes — or replace the `FilterModel`
one — by listening to the [`FilterElementConfigureTransformersEvent`](../events.md#filterelementconfiguretransformersevent)
(`flare.filter_element.{type}.transformers`).

## 4. Backend DCA (`buildDca`)

Declare the element's palette and field tweaks for `tl_flare_filter`. The element contributes the
`filter_legend` segment; the chosen control appends its own `control_legend` segment after it:

```php
public function buildDca(DcaBuilderInterface $builder, DcaContext $context): void
{
    $builder->palette('{filter_legend},elm_fieldGeneric');
}
```

See the [Backend DCA Building guide](../dca-builder.md) for the full API, including per-field option
callbacks and reacting to the record's state.

## 5. Query Translation (`buildEffect`)

`buildEffect()` turns config and the filter's value into one or more **predicate calls** — it does not
write SQL:

- `$context->get('key')` reads the resolved element config.
- `$value` is a value object of the element's declared value class — or `null` if the filter has no value
  (nothing submitted, empty selection, no fixed value). Narrowing the parameter type is not possible in PHP;
  check it with `$this->expectValue($value, KeywordsValue::class)`, which passes `null` through and throws a
  `FilterException` for a value of another class.
- `$builder->addPredicate(SomePredicate::class, $options, ?$targetAlias)` records a call; the options are
  validated against the predicate's own schema.
- `$builder->abort()` stops filtering entirely and yields an empty result set (e.g. an empty selection that
  must not widen the list).

```php
public function buildEffect(
    FilterEffectBuilderInterface $builder,
    ElementContext               $context,
    ?ValueInterface              $value,
): void {
    if (!$value = $this->expectValue($value, KeywordsValue::class)) {
        return; // no value — this filter adds no conditions
    }

    $builder->addPredicate(SimpleEquationPredicate::class, [
        'operand_left' => $context->get('field'),
        'operator' => SqlEquationOperator::EQUALS,
        'operand_right' => $value->keywords,
    ]);
}
```

**Where the value comes from.** A filter *with* a control receives what the control decoded from the
submitted form (or, before submission, the initial value). A filter *without* a control receives its fixed
`FilterCompound::$value` for every intent. See [Intrinsic Filters](#8-intrinsic-and-initial-values).

## 6. Complete Example

```php
use HeimrichHannot\FlareBundle\Config\ConfigBuilder;
use HeimrichHannot\FlareBundle\Contao\DataContainer\Builder\DcaBuilderInterface;
use HeimrichHannot\FlareBundle\Contao\DcaContext;
use HeimrichHannot\FlareBundle\DependencyInjection\Attribute\AsFilterElement;
use HeimrichHannot\FlareBundle\Enum\SqlEquationOperator;
use HeimrichHannot\FlareBundle\Filter\Element\AbstractFilterElement;
use HeimrichHannot\FlareBundle\Filter\ElementContext;
use HeimrichHannot\FlareBundle\Filter\FilterEffectBuilderInterface;
use HeimrichHannot\FlareBundle\Filter\Predicate\SimpleEquationPredicate;
use HeimrichHannot\FlareBundle\Filter\Value\KeywordsValue;
use HeimrichHannot\FlareBundle\Filter\Value\ValueInterface;
use HeimrichHannot\FlareBundle\Model\FilterModel;
use Symfony\Component\OptionsResolver\OptionsResolver;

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

The editor can now pick the built-in `flare_keywords` control for this element (both produce a
`KeywordsValue`) — no element code for the input. Because `elm_fieldGeneric` is an existing column, no
schema change is needed; a new column needs an `elm_`-prefixed `sql` entry in `tl_flare_filter`.

## 7. Choice and Date Elements: Capability Ports

Elements whose value is picked from a server-side option set implement `ChoiceSourceContract`
(`buildChoices(ChoicesBuilder, ElementContext)`, which fills a builder the caller provides, and
`choiceFromKey(string)`); date-range elements may implement `DateBoundsContract` (`getDateBounds(ElementContext)` returns a
`DateBounds`). The generic controls and the value providers use these ports instead of reaching into
the element. See [Capability Ports](../filter-controls.md#3-capability-ports).

An element that can be configured into restricting nothing implements `IneffectiveFilterContract`
(`getIneffectiveReason(Filter): ?TranslatableInterface`). It returns why the filter has no effect, or `null`; the
backend then marks the filter with an engine icon in the filter list, counts the published ones in a message above
that list, and shows the reason on the filter's edit form. The runtime behavior is unchanged. `ArchiveFilterElement` uses it
for a filter with neither a control nor a value.

A filter that is guaranteed to break its list — it cannot be created, or its `buildEffect()` or a predicate throws
with its default value (the fixed value without a control, `null` with one) — is marked with a bone-fracture icon in
the filter list and an error on its edit form, and the published ones are counted above the list. The message an
editor sees is the exception's: translate the message of a `FilterException` your element throws
(`$this->trans()`); an `abort()` is no failure. An `\Error` thrown by your element is a programming error: in the
backend, outside debug mode, the filter is marked with a bug icon and the error is logged as critical, so editors can
still reach the filter; the frontend request fails as before.

A filter that is exclusive to no output is marked as ineffective by the framework itself. A row keeps every issue
found, each with its own icon.

**Warnings.** Some setups are valid and meant, but worth a hint. After its own checks the inspector dispatches a
`FilterInspectionEvent` (`HeimrichHannot\FlareBundle\Event\`) once per saved filter row of the list, published or
not, in sorting order — also for a row whose filter could not be built. It carries the row (`$model`), the list as
the runtime builds it (`$list`, `null` if it cannot be built), the row's filter (`$filter`: the one in the list if
the list has it, so a `ListDriverBuildListEvent` listener's replacement is what you see; else the one built for the
row alone; `null` if it could not be built) and the issues found so far (`$issues`, a list of `FilterIssue`).
`addWarning(string $message, ?string $icon = null)` adds a warning: the message is shown as is (translate it
yourself), the icon a lucide icon name (`a-z`, `0-9`, `-`) with a partial `backend/filter_icon/<name>.html.twig`
in the `@HeimrichHannotFlare` namespace — the bundle ships `bug`, `copy-x`, `bone-fracture`, `engine`,
`badge-exclamation-point` and `opacity`; add another as
`templates/bundles/HeimrichHannotFlareBundle/backend/filter_icon/<name>.html.twig` (it gets `title`). `null` or a
name without a partial shows the warning's default (`badge-exclamation-point`). A warning never fails a list; the filter row shows it, the edit form shows it as a
hint and the list's filter overview counts it. Filters without a row (added by a driver or a listener) get no event.
An `\Exception` thrown by a listener is reported as a programming error on the row.

```php
use HeimrichHannot\FlareBundle\Event\FilterInspectionEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class FixedBoolFilterListener
{
    public function __invoke(FilterInspectionEvent $event): void
    {
        if ($event->filter?->element->type === 'flare_bool' && $event->filter->control === null) {
            $event->addWarning('This filter has a fixed value: visitors cannot change it.');
        }
    }
}
```

The bundle ships one warning: a `flare_published` filter exclusive to an output while the list has no publication
filter that is not exclusive — the reader and the lookup then show unpublished entries (see
[the default published filter](../list-types/index.md#4-build-lifecycle-buildlist)). `FilterIssue` and
`FilterIssueKind` (`HeimrichHannot\FlareBundle\Contao\Inspection\`) are public API.

## 8. Intrinsic and Initial Values

There is no `intrinsic` checkbox any more. The **`control`** field of a filter record decides:

| `control` | `value` is | Initial display of the list | Whole list (readers, validation) |
|---|---|---|---|
| blank (**intrinsic**) | the **fixed value** | restricted | restricted |
| a control | the **initial value** | pre-filtered, the user can change it | **not applied** |

The table is for a filter that is not exclusive. A filter that
[applies exclusively](../../reference/filter-elements.md#apply-exclusively) bounds only its outputs — today the list
view —, its element config and fixed value included; the whole list ignores it.

Elements without a value class (`value: null`), e.g. `flare_published`, `flare_belongsToRelation`,
`flare_simpleEquation`, are always intrinsic: they never have a control and `buildEffect()` receives `null`.

Only fixed values and the elements' own config (e.g. a whitelist) bound the **whole list** — everything the
user can reach through controls —, and only those of filters that are not exclusive. A bool filter with a control
therefore no longer restricts reader pages.

`flare_archive` shows the difference most clearly. **Without a control** its `value` is the restriction: the
editor picks it from **all** parent records (every record of the static ptable, or of every table the dynamic
`ptable` column holds), and the filter applies `pid IN (value)`; without a value it restricts nothing. The parent
whitelist and "whitelist for options only" belong to the control: **with a control** the whitelist provides the
options and bounds the value (`value ∩ whitelist`), and "options only" decides whether no selection means the whole
whitelist or no restriction. Without a control the element ignores the whitelist settings, whatever their source —
a transformer, `FilterCompoundFactory::create()` or a listener.

## 9. Programmatic Filters Without a Backend Record

`FilterCompound` (`HeimrichHannot\FlareBundle\Filter\FilterCompound`) is an immutable value object holding a filter element
instance with its canonical config, an optional control with its config, and an optional value. For one-off
filters that reuse a registered element, create one through the `FilterCompoundFactory` service
(`HeimrichHannot\FlareBundle\Filter\Factory\FilterCompoundFactory`) — it resolves registered type aliases and control
names to their services and records the alias as the filter's `type` (what the
`flare.filter_element.{type}.*` named events key on):

```php
use HeimrichHannot\FlareBundle\Filter\Element\BooleanFilterElement;
use HeimrichHannot\FlareBundle\Filter\Value\BoolValue;

// Without a control the value is fixed: only featured entries.
$filter = $this->filterCompoundFactory->create(
    element: BooleanFilterElement::TYPE,
    config: ['field' => 'featured'],
    value: new BoolValue(true),
);
```

```php
// With a control the value is only the initial value of the user-changeable input.
$filter = $this->filterCompoundFactory->create(
    element: ArchiveFilterElement::TYPE,
    alias: 'archive',
    config: [/* ... */],
    control: 'flare_choice',
    value: new ChoiceValue([ContaoModelChoice::ref('tl_news_archive', 5)]),
);
```

A filter with a control **needs an `alias`**: it names the form field, which must stay the same across requests,
so `create()` throws a `FlareException` without one. A filter without a control may omit it; `create()` then
generates `_.{type}_{random}`, which is never mounted as a form field. `create()` also throws a `FlareException`
if the control is not registered for the element's value class, or the value is not of its class. It also accepts a `FilterElementInterface` instance — as does `new FilterCompound(element: ..., type:
..., alias: ...)` directly — for elements that are not registered as a service at all (see the anonymous-class
example under [Consuming Predicates](../predicates.md#4-consuming-predicates)). Such filters fire no named
events.

The `config` array must satisfy the element's `configureOptions()` schema — no DCA row or transformer is
involved. Use the `with*()` methods (`withValue()`, `withControl()`, `withTargetAlias()`, `withOutputs()`) to derive
variants — `FilterCompound` is immutable, so they return new instances.

A programmatic filter is not exclusive unless you say so: pass `outputs: [Output::ListView]`
(`HeimrichHannot\FlareBundle\List\Output`) to `create()`, or call `withOutputs([Output::ListView])`; `null` makes
it not exclusive again, `[]` exclusive to no output (it applies nowhere). See
[Apply exclusively](../../reference/filter-elements.md#apply-exclusively).

Add programmatic filters to a list while it is being built — from a list driver's `buildList()` hook or a
[`ListDriverBuildListEvent`](../events.md) listener via `ListCompoundBuilder::addFilter()` — or derive a new list from an
existing one via `ListCompound::withFilter()`. Both **throw a `FlareException` on a duplicate alias** (and
`addFilter()` also on a taken key); a filter is never silently replaced — remove it first with
`removeFilter()` / `withoutFilter()`. See [Custom List Drivers](../list-types/index.md) for the build lifecycle.

A filter that cannot be created — an unknown type, an element config failing its schema (with or without a
control), an unreadable fixed value, a duplicate alias — fails the list, in every output (also when the filter is
exclusive to another one): the list view renders the translated `list.failed` message with HTTP 200 and the reader
answers 500. A failure the element finds only when the filter runs (in `buildEffect()`) stays where the filter runs:
an output the filter does not apply to is unaffected. A filter *with* a
control that fails at query time with a value is retried once without it: if that succeeds only the value is
dropped (warning logged); if the retry fails too, the element config is broken and the list fails closed. See
[failure handling](../../spec/filtering.md#6-failure-handling).
