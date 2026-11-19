# Built-in Predicates

Predicates (formerly called "filter types") are reusable query-fragment builders in the namespace
`HeimrichHannot\FlareBundle\Filter\Predicate\`. They are consumed by filter elements (via
`FilterEffectBuilderInterface::addPredicate()`) — including
[inline filters](../dev/filter-elements/index.md#9-programmatic-filters-without-a-backend-record) added
programmatically — see the [predicates guide](../dev/predicates.md).

Options are validated against each predicate's `configureOptions()` schema. Required options have no default.

| Class | Options | Purpose |
| :---- | :------ | :------ |
| `ArchivePredicate` | `field` (string, default `pid`), `parent_ids` (array, **required**) | Constrains records to a set of parent/archive IDs. |
| `BelongsToRelationPredicate` | `field_pid` (string, **required**), `field_dynamic_ptable` (?string, default `null`), `whitelist` (array, default `[]`), `parent_groups` (array, default `[]`), `submitted_data` (?array, default `null`) | Filters by a belongs-to (parent) relation, optionally with a dynamic `ptable`. |
| `BooleanPredicate` | `field` (string, **required**), `value` (bool, **required**) | Matches a boolean/checkbox column against an expected value. |
| `TimeWindowPredicate` | `start` (int, **required**), `stop` (int, **required**), `start_field` (string, **required**), `stop_field` (?string, default `null`), `overlap` (bool, default `false`), `recurring_field`, `recurrences_field`, `repeat_end_field` (?string, default `null`; `recurring_field` requires the other two, which are ignored without it), `cast_fields` (string[], default `[]`) | Constrains rows to a time window over the given Unix-timestamp columns (see [below](#timewindowpredicate)). |
| `DateRangePredicate` | `field` (string, **required**), `from` (?`\DateTimeInterface`, default `null`), `to` (?`\DateTimeInterface`, default `null`) | Matches a timestamp column against a date range. |
| `DcaSelectPredicate` | `field` (string, **required**), `selected` (array, **required**), `valid_options` (array, **required**), `is_serialized` (bool, default `false`) | Matches a DCA select field against chosen options, incl. serialized multi-value fields. |
| `FieldValueChoicePredicate` | `field` (string, **required**), `values` (array, **required**) | Matches a column against a set of concrete values. |
| `IntegerIdChoicePredicate` | `field` (string, default `id`), `ids` (array, **required**) | Matches an integer ID column against a set of IDs. |
| `PublishedPredicate` | `published_field` (?string, default `null`), `start_field` (?string, default `null`), `stop_field` (?string, default `null`), `invert_published` (bool, default `false`), `now` (int, **required**) | Standard Contao published/start/stop visibility check. |
| `SearchKeywordsPredicate` | `value` (string, **required**), `columns` (array, **required**) | Keyword search across one or more columns. |
| `SimpleEquationPredicate` | `operand_left` (string, **required**), `operator` (`SqlEquationOperator`\|string, **required**), `operand_right` (string\|int\|null, default `''`) | Generic `column <operator> value` equation (`=`, `!=`, `>`, `>=`, `<`, `<=`, `LIKE`, ...). |

### TimeWindowPredicate

`start` and `stop` are the period (Unix timestamps). A row matches when its `start_field` lies in the period, or, with
`overlap` and a `stop_field`, when its span overlaps the period. `recurring_field` switches recurrence on: the
predicate then also matches recurring rows (Contao's approximation) and requires `recurrences_field` and
`repeat_end_field`; without `recurring_field` those two are ignored. A row with an empty start never matches, an empty
end is no end, and with a `stop_field` a row whose end lies before its start never matches. Fields named in
`cast_fields` (any column that is not an integer type, such as a `varchar` of digits) are read through
`CAST(… AS SIGNED)`; the filter element sets it from the column types. The predicate filters the table of the target
alias it is added with (`addPredicate()`'s third argument; null: the filter's target alias where the element is
targeted, otherwise the main table); the bundled [time window](./filter-elements.md#time-window) element adds it for
the main table.

Before v0.2 the predicate read the columns of `tl_calendar_events` itself. Code that adds it directly now names them;
no migration updates such code:

```php
// before
['start' => $start, 'stop' => $stop, 'has_extended_events' => true]

// after
[
    'start' => $start,
    'stop' => $stop,
    'start_field' => 'startTime',
    'stop_field' => 'endTime',
    'overlap' => true,
    'recurring_field' => 'recurring',
    'recurrences_field' => 'recurrences',
    'repeat_end_field' => 'repeatEnd',
    'cast_fields' => [],
]
```

Code that adds the predicate itself lists non-integer (e.g. `varchar`) columns in `cast_fields`, so they compare as numbers.

To write your own, implement `PredicateInterface` (or extend `AbstractPredicate`) — registration is
automatic via the `flare.filter_predicate` service tag. See the
[predicates guide](../dev/predicates.md).
