# Built-in Filter Elements

All classes live in `HeimrichHannot\FlareBundle\Filter\Element\` unless noted otherwise and are named after
their type with a `FilterElement` suffix (e.g. `flare_bool` → `BooleanFilterElement`).
"Form controls" are the Symfony form fields of the [filter controls](../dev/filter-controls.md) an editor can choose for the element; elements without a value class (or with the control left blank) are applied without a user-facing form field (intrinsic filters).

| Type | Backend label | Form controls | Purpose |
|---|---|---|---|
| `flare_archive` | Archive | `ChoiceType` | Filter by parent archive (e.g. news archives). Without a control the value (any parent archive) is the restriction; with one, the parent whitelist provides the options. |
| `flare_bool` | Boolean property value | `CheckboxType` | Filter on a boolean column. |
| `flare_time_window` | Time window | 2× `DateType` (from/to) | Time-window filter on date columns the editor picks (calendar events by default), optionally recurring-aware; the configured period bounds the list, a value narrows within it (see [below](#time-window)). |
| `flare_dateRange` | Date range | 2× `DateType` (from/to) | Filter a date column by from/to values; either field can be disabled via the `from_enabled`/`to_enabled` config options. |
| `flare_dcaSelectField` | DCA field options selection | `ChoiceType` | Choices from a DCA select field's options. |
| `flare_equation_simple` | Simple equation | — | Intrinsic `column <operator> value` condition. |
| `flare_fieldValueChoice` | DCA field value selection (beta) | `ChoiceType` | Choices from the distinct values of a column. |
| `flare_published` | Published | — | Contao publish state incl. start/stop dates. |
| `flare_relation_belongsTo` | Relation: Belongs to | — | Filter by a belongs-to (pid) relation, dynamic-ptable-aware. |
| `flare_search_keywords` | Keyword search | `TextType` | Keyword search across configured columns. |

:::note Known limitation of `flare_archive`

Without a control, on a list whose data container has a dynamic parent table (e.g. `tl_content`), the backend value
field lists every record of every parent table.

:::

Each element translates its configuration into calls to reusable
[predicates](./predicates.md), which build the actual query fragments.

## Apply exclusively

Every filter, of any type, has under **Expert Settings** the checkbox **Apply exclusively** (`exclusive`, off by
default) and, once it is ticked, the **Outputs** (`outputs`) the filter applies to. Today there is one output, the **List
view**; a sitemap and an export may follow.

| Setting | The filter applies |
|---|---|
| not exclusive | everywhere: it bounds the **whole list** — the list view, the reader, the breadcrumb and the lookup (`flare_reader.lookup()`) |
| exclusive, outputs ticked | only in those outputs; the reader, the breadcrumb and the lookup ignore it |
| exclusive, nothing ticked | nowhere; the backend marks it as ineffective |

So a list view can show less than its reader finds: a list of events that shows only what is coming, while the
reader still finds a past event, is one calendar filter exclusive to the list view. The list view's count follows
the list view. Every output is a subset of the whole list, so "reader" is no option to tick. A stored output this
version does not know is ignored — a filter left without a known output applies nowhere, never everywhere. A list
with a filter that cannot be created (an unknown type, an element config failing its schema, an unreadable fixed
value, a duplicate alias) fails in every output, also when that filter is exclusive to another one. A failure the
element finds only when the filter runs stays where the filter runs: an output the filter does not apply to is
unaffected (see the time window's [Broken filters](#broken-filters)).

A filter type can hide the setting by replacing the palette suffix (`DcaBuilderInterface::suffix()`); a setting
stored before still applies.

## Time window

`flare_time_window` filters the entries of any list by a period. The editor picks the date columns of the list's
table; on `tl_calendar_events` they are the event columns, prefilled. It follows one rule, in every list it is part of:

- **The configured period is a bound.** A side applies when its mode (*Configure start date* / *Configure end
  date*) is set; a side without a mode, or with an empty date, is open. The modes: **Set custom date** (a date
  picker), **Date string (PHP)** (a `strtotime()` expression such as `last week thursday`) and the time spans
  (*Today*, *This week*, ...). Relative expressions are resolved each time the list is built.
- **A side is a point in time, not a day.** `today` is today 00:00: as the end it excludes an event that starts
  later today. Write `tomorrow` or `today 23:59` to include today.
- **The value narrows within the period.** A `from` before the start or a `to` after the end is ignored on that
  side; the date inputs of a control are limited to the configured period. Where the value and the period do not
  overlap, the filter matches nothing.
- **The value's role** is the same as for every filter: without a control it is a fixed narrowing, in the reader
  too (unless the filter is exclusive); with a control it is the preselection, which the visitor moves within the
  period and the reader never sees.
- **Unreadable text fails the list.** The backend rejects such text on save; a stored one makes the list fail and
  the filter is marked as broken.

### Columns

The columns are set in the filter's *Date fields* legend. A picker offers the columns of the list's table (every
DCA field with an `sql` definition) except those of an SQL date type, and stores the physical column name.

| Setting | Meaning |
|---|---|
| **Field for the start** (`elm_periodStartField`) | Required. When the entry starts. |
| **Field for the end** (`elm_periodStopField`) | Optional. When it ends. Without one, an entry is a point in time at its start. |
| **Overlap** (`elm_overlap`) | Shown once an end column is set. Off: an entry matches when it *starts* within the period. On: it matches when it overlaps the period, that is, it starts within it, ends within it or spans it. Called *Extend events* before v0.2. |
| **Consider recurrence** (`elm_useRecurrence`) | Off by default. On, the filter also matches recurring entries, and the three pickers below appear. |
| **Field for the recurrence**, **Field for the number of recurrences**, **Field for the repeat end** | Required with recurrence: the flag that an entry recurs, the number of recurrences (`0` = unlimited) and the end of the last recurrence. Their meaning is Contao's. |

A recurring entry matches when it starts no later than the end of the period and is unlimited or its repeat end is
not before the period's start. That is Contao's approximation: the filter does not compute whether an occurrence
actually falls into the period.

When a row becomes a calendar filter (its type is set or changed to it), the backend prefills the pickers with
`startTime`, `endTime`, `recurring`, `recurrences` and `repeatEnd` where the list's table has a column of that name,
turns *Consider recurrence* on when all three recurrence columns exist, and leaves *Overlap* off. It happens once:
a picker or *Consider recurrence* you clear stays cleared. A table without such columns gets empty pickers.

### Values

- **Unix timestamps only.** Contao stores every date as a timestamp; an `int` column or a `varchar` column of digits
  works. A column of the SQL types `DATE`, `DATETIME`, `TIMESTAMP`, `TIME` or `YEAR` is rejected.
- **An empty start never matches.** An entry whose start is `NULL`, `''` or `0` has no place in time.
- **An empty end is no end.** The entry is a point in time at its start.
- **An end before the start never matches**, with or without overlap and recurrence. Contao can write such an end:
  *Add time* with a one-day event from 18:00 to 10:00.
- **Recurrence.** An empty recurring flag is off, an empty number of recurrences is `0` (unlimited), the repeat end is
  read only for a limited series, and a negative number never matches by recurrence.

### Broken filters

The backend marks the filter as broken when:

- the *Field for the start* is empty,
- a picked column is not a column of the list's table, or the table has no columns (an empty or unresolvable table),
- a picked column is of an SQL date type,
- *Consider recurrence* is on and a recurrence picker is empty,
- the configured stop lies before the configured start. Only the configured period counts; a value that narrows the
  period to nothing still just matches nothing.

The element finds these when the filter runs, so the failure appears where the filter runs: the list view fails
(`list.failed`) and a reader answers 500. A filter that applies exclusively to an output does not affect the outputs
it does not apply to — a filter exclusive to the list view leaves the reader, the breadcrumb and the lookup working.
A list view whose form submission is invalid shows no entries before any filter runs, so it shows no failure either.
The backend inspector marks the filter in any case. Unreadable date text is different: the filter cannot be created,
which fails the list in every output (see [Apply exclusively](#apply-exclusively)).

The check reads the data container, not the database: after changing a DCA, run the schema update.

The two purposes of a period are two settings — where both are wanted with different periods, two filters:

| Wanted | Filters |
|---|---|
| a hard bound | one, not exclusive |
| the list view shows what is coming, the reader finds everything | one, exclusive to the list view |
| a hard bound and a narrower section in the list view | two: one not exclusive, one exclusive to the list view |
| a preselection the visitor can move | one with a control; its value is the preselection |

The v0.1 setting *Restricted selection* (`is_limited`) is gone: its behavior is now the rule. A filter that had
it off — the reader ignored it in v0.1 — is made exclusive to the list view by the migration. See
[Migrating from v0.1](../migrating-from-v0.1.md#the-calendar-filters-period).
The columns and the changed matching are described under
[The calendar filter's columns](../migrating-from-v0.1.md#the-calendar-filters-columns).

## Integration filter elements

Available when [`codefog/tags-bundle`](../integrations/index.md#codefog-tags) is installed
(classes in `HeimrichHannot\FlareBundle\Integration\CodefogTags\FilterElement\`):

| Type | Backend label | Form controls | Purpose |
|---|---|---|---|
| `cfg_tags_choice` | Tags [codefog/tags-bundle] | `ChoiceType` | Filter by tags of the source field. |
| `cfg_tags_search` | — | — | Keyword search across tag names — **currently disabled** (under development, hidden from the backend selection). |

To create your own filter element, see
[Developers / Custom Filter Elements](../dev/filter-elements/index.md).
