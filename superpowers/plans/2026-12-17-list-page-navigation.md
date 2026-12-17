# List Page Navigation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to
> implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every page with a FLARE list view is suggested in the dashboard's address field and linked from a "Sandbox
navigation" element on each instance's demo homepage.

**Architecture:** A finder in the sandbox bundle reads `tl_page`, `tl_article`, `tl_content` and `tl_flare_list` with
four plain SELECTs and applies the published rules in PHP (version-neutral); Contao builds each page's path. An
endpoint `GET /_sandbox/list-pages` serves the result as JSON with a CORS header for the dashboard; the dashboard's
address field turns into a combobox fed by the lead's endpoint; a content element renders the same result as tiles.

**Tech Stack:** PHP 8.2, Doctrine DBAL, Symfony HttpFoundation/Translation contracts, Contao 4.13/5.3/5.7 (element,
DCA, Twig), plain ES modules + `node --test` for the dashboard, PHPUnit 9 with in-memory SQLite.

**Spec:** `superpowers/specs/2026-12-17-list-page-navigation-design.md` (read it with this plan).

All paths below are relative to `dev/sandbox/` (the `sandbox/navigating-swiftly` worktree). Run tests with `make test`
from there (PHPUnit in the tools container, then node).

## Global Constraints

- Sandbox only: nothing in FLARE's `src/`, its templates or the `v0.2` branch changes.
- Runs unchanged on Contao 4.13 (PHP 8.2), 5.3 and 5.7.
- `declare(strict_types=1);` in every PHP file; lines at most 120 characters.
- Endpoint path `/_sandbox/list-pages` (the existing `/_sandbox/` prefix); element type `flare_sandbox_navigation`,
  label "Sandbox navigation", category `miscellaneous`; heading "List pages"; empty text "No pages with a list view
  yet."; missing list text "missing list".
- Colours: path in the dashboard accent `#ff8a5c`; flame gradient `#ff5f6d` → `#ffc371`; multi-list gradient
  `#8a7dff` → `#ff8a5c`.
- Type labels: FLARE's translation domain `flare_list_driver`, locale `en`; raw type when untranslated.
- Label rule (PHP and JS alike): the type label is shown unless the list is missing, the label is empty, or it equals
  the list title compared trimmed and case-insensitively.
- Commits: no `Co-Authored-By` trailer; do not push unless the user asks.
- Never run `make sandbox reset` / `bin/reset` without asking the user: it wipes the instances' content.

## Review Focus

1. **The lead does not answer, answers 500, or answers something that is not the expected JSON** → the address field
   works exactly as today, with no panel and no console error loop. Pinned by `testParsePagesRejectsAnythingElse`
   (Task 4) and the failure step in Task 5.
2. **A typed path that matches no list page** → the panel closes instead of showing an empty box; Enter navigates to
   the typed path. Pinned by `testNothingMatches` (Task 4) and Task 5's manual check.
3. **Titles with markup or entities (`<b>`, `&`, quotes)** → shown literally everywhere: JSON carries them raw, the
   dashboard writes `textContent`, Twig autoescapes. Pinned by `testTitlesStayRaw` (Task 2) and Task 3's template rule.
4. **A broken element tree (a nested element whose parent chain loops or ends nowhere)** → the finder terminates and
   leaves the element out. Pinned by `testAParentLoopIsIgnored` (Task 1).
5. **Paths with a language prefix, URL suffix or query** → kept as Contao builds them. Pinned by `UrlPathTest`
   (Task 2).

---

### Task 1: The finder

**Files:**
- Create: `bundle/src/Navigation/ListPage.php`, `bundle/src/Navigation/ListRef.php`,
  `bundle/src/Navigation/PagePaths.php`, `bundle/src/Navigation/ListPageFinder.php`
- Modify: `bundle/composer.json` (require `"symfony/translation-contracts": "^2.5 || ^3.0"`)
- Test: `bundle/tests/Navigation/NavigationDatabase.php`, `bundle/tests/Navigation/ListPageFinderTest.php`,
  `bundle/tests/Navigation/ListRefTest.php`

**Interfaces:**
- Produces:
  - `final readonly class ListRef implements \JsonSerializable` —
    `__construct(?int $id, string $title, string $type, string $typeLabel, string $table, bool $missing)`;
    `static missing(): self` (`null, '', '', '', '', true`); `showsTypeLabel(): bool`;
    `jsonSerialize()` → `['title', 'type', 'typeLabel', 'table', 'missing']` in this key order.
  - `final readonly class ListPage implements \JsonSerializable` —
    `__construct(int $id, string $title, string $path, array $lists)` (`list<ListRef>`);
    `jsonSerialize()` → `['title', 'path', 'lists']`.
  - `interface PagePaths { public function path(int $pageId): string; }` — the frontend path (`/news`, `/` for the
    home page).
  - `final class ListPageFinder` — `__construct(Connection $connection, PagePaths $paths,
    TranslatorInterface $translator)` (`Symfony\Contracts\Translation\TranslatorInterface`);
    `find(?int $now = null): list<ListPage>` (`$now` defaults to `time()`).
  - Test helper `NavigationDatabase::create(): Connection` (SQLite) with minimal `tl_page` (id, pid, sorting, type,
    title, published, start, stop), `tl_article` (id, pid, sorting, published, start, stop), `tl_content` (id, pid,
    ptable, sorting, type, invisible, start, stop, flare_listId), `tl_flare_list` (id, title, type, dc); text columns
    default `''`, so tests can insert 4.13-style (`'1'`/`''`) and 5.x-style (`1`/`0`) flags.

- [ ] **Step 1: Write the failing tests**

`ListRefTest::testTheTypeLabelIsShownOnlyWhenItAddsSomething`:
```php
self::assertFalse((new ListRef(1, 'News', 'flare_news', 'News', 'tl_news', false))->showsTypeLabel());
self::assertFalse((new ListRef(1, ' news ', 'flare_news', 'News', 'tl_news', false))->showsTypeLabel());
self::assertTrue((new ListRef(2, 'Calendar', 'flare_events', 'Events', 'tl_calendar_events', false))->showsTypeLabel());
self::assertFalse(ListRef::missing()->showsTypeLabel());
```

`ListPageFinderTest` (fixture per test: root page 1 published, regular page 2 `News` under it, article 10 on page 2,
element 100 `flare_listview` with `flare_listId` 1, list 1 `News`/`flare_news`/`tl_news`; `PagePaths` stub returns
`'/p' . $id`, translator stub maps `flare_news` → `News`, `flare_events` → `Events`, anything else to itself;
`find(1_000_000)`):

- `testAPublishedListViewMakesAListPage` → one `ListPage(2, 'News', '/p2', [new ListRef(1, 'News', 'flare_news',
  'News', 'tl_news', false)])` (`assertEquals`).
- `testUnpublishedOrOutOfTimeIsLeftOut` (data provider, one change each → `[]`): page `published` `''`; article
  `published` `''`; element `invisible` `'1'`; page `start` `'2000000'`; article `stop` `'999999'`; element `start`
  `'2000000'`; root `published` `''`.
- `testFiveStyleFlagsCount`: page/article `published` `1`, element `invisible` `0` (integers) → found.
- `testAnEmptyPtableMeansTheArticle`: element `ptable` `''` → found; `ptable` `'tl_news'` → `[]`.
- `testNestedElementsCountWhenEveryAncestorIsPublished`: element 100 becomes `element_group` (`ptable` `tl_article`),
  element 101 `flare_listview` `ptable` `tl_content` `pid` 100 → found; with 100 `invisible` `'1'` → `[]`.
- `testAParentLoopIsIgnored`: elements 101 (`ptable` `tl_content`, pid 102) and 102 (`ptable` `tl_content`, pid 101),
  both `flare_listview` → `[]`, and the call returns.
- `testOnlyRegularPagesCount`: page 2 `type` `error_404` → `[]`.
- `testAMissingListIsKeptAndMarked`: `flare_listId` 99 → lists `[ListRef::missing()]`.
- `testPagesFollowTheTreeAndListsTheElementOrder`: roots 1 (sorting 128) and 5 (sorting 64); page 2 under 1, page 6
  under 5, page 3 under 2 (each with a list view) → page ids `[6, 2, 3]`. On page 2: article 11 (sorting 64) with list
  2, article 10 (sorting 128) with an element group at sorting 64 holding list 1, then list 2 again at sorting 128 →
  list ids `[2, 1, 2]`.
- `testTheTypeLabelComesFromTheTranslator`: list type `flare_custom` → `typeLabel` `'flare_custom'`.

- [ ] **Step 2: Run them to see them fail**

Run: `make test`
Expected: PHPUnit errors, `Class "HeimrichHannot\FlareSandbox\Navigation\ListRef" not found`.

- [ ] **Step 3: Implement `ListRef`, `ListPage`, `PagePaths` and `ListPageFinder::find()`**

Four `SELECT *` queries (one per table), everything else in PHP: a flag is set when `(string) $value === '1'`; a time
bound is open when empty, else `start <= now` and `stop > now`. An element is on a page when its ancestor chain
(`ptable` `''`/`tl_article` → article; `tl_content` → parent element, every one visible) ends in a published article
on a published regular page whose root (walk `pid` to `0`) is published; track visited ids to stop loops. Pages come in
tree order (roots by `sorting`, depth-first by `sorting`); per page, walk articles by `sorting` and each article's
elements depth-first by `sorting`, collecting `flare_listview` elements. Pages without such elements are dropped.
Paths only for the pages kept.

- [ ] **Step 4: Run the tests to see them pass**

Run: `make test`
Expected: `OK` for PHPUnit (the previous 103 tests plus the new ones), node `# fail 0`.

- [ ] **Step 5: Commit**

```bash
git add bundle/composer.json bundle/src/Navigation bundle/tests/Navigation
git commit -m "Sandbox bundle: list page finder (published rules, nested elements, tree order)"
```

### Task 2: The endpoint

**Files:**
- Create: `bundle/src/Navigation/UrlPath.php`, `bundle/src/Navigation/ContaoPagePaths.php`,
  `bundle/src/Frame/DashboardOrigin.php`, `bundle/src/Controller/ListPagesController.php`
- Modify: `bundle/src/Frame/FrameScriptListener.php` (use `DashboardOrigin`), `bundle/config/routes.yaml`,
  `bundle/config/services.yaml`, `bin/reset` (Flare page checks), `README.md`
- Test: `bundle/tests/Navigation/UrlPathTest.php`, `bundle/tests/Frame/DashboardOriginTest.php`,
  `bundle/tests/Controller/ListPagesControllerTest.php`

**Interfaces:**
- Consumes: `ListPageFinder::find()`, `PagePaths`, `ListPage`/`ListRef` JSON (Task 1).
- Produces:
  - `final class UrlPath { public static function of(string $url): string; }` — path plus `?query`, `/` when empty.
  - `final class DashboardOrigin { public static function of(Request $request): string; }` — scheme, host without its
    first label, port (the logic now private in `FrameScriptListener::dashboardOrigin()`, moved).
  - `final class ContaoPagePaths implements PagePaths` — `__construct(ContaoFramework $framework)`; initializes the
    framework, loads `PageModel::findByPk()`, throws `\RuntimeException` for an unknown id, returns
    `UrlPath::of($page->getAbsoluteUrl())`. Not unit-tested (needs Contao); covered by the smoke checks.
  - `final class ListPagesController` — `__construct(ListPageFinder $finder)`; `__invoke(Request $request):
    JsonResponse`. Body `{"pages": [...]}`, or status 500 with `{"error": <message>}` when `find()` throws an
    `\Exception`; JSON with `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE`; headers on both:
    `Access-Control-Allow-Origin: DashboardOrigin::of($request)`, `Vary: Origin`, `Cache-Control: no-store`.
  - Route `flare_sandbox_list_pages`: `GET /_sandbox/list-pages`, no `_scope` (comment as for the apply route).

- [ ] **Step 1: Write the failing tests**

- `UrlPathTest::testItKeepsPathAndQuery`: `'http://h:8090/en/news.html?x=1#top'` → `'/en/news.html?x=1'`;
  `'http://h/'` → `'/'`; `'http://h'` → `'/'`.
- `DashboardOriginTest::testItDropsTheInstanceLabel`: request `http://contao57.flare-sandbox.localhost:8090/x` →
  `'http://flare-sandbox.localhost:8090'`; `http://localhost/x` → `'http://localhost'`.
- `ListPagesControllerTest` (finder over `NavigationDatabase` from Task 1 with the Task 1 fixture and a `PagePaths`
  stub returning `/news`):
  - `testItAnswersTheListPagesAsJson`: status 200; content exactly
    `{"pages":[{"title":"News","path":"/news","lists":[{"title":"News","type":"flare_news","typeLabel":"News","table":"tl_news","missing":false}]}]}`;
    `Access-Control-Allow-Origin` `http://flare-sandbox.localhost:8090` for a request to
    `http://contao57.flare-sandbox.localhost:8090/_sandbox/list-pages`; `Vary` contains `Origin`; `Cache-Control`
    contains `no-store`.
  - `testTitlesStayRaw`: page title `A & <b>B</b>` → the decoded JSON has exactly that title.
  - `testAFailureAnswers500`: `PagePaths` stub throws `new \RuntimeException('boom')` → status 500, content
    `{"error":"boom"}`, CORS header present.
- The existing `FrameScriptListenerTest` stays green unchanged (it covers the listener's use of the origin).

- [ ] **Step 2: Run them to see them fail**

Run: `make test` — Expected: errors for the missing classes.

- [ ] **Step 3: Implement the four classes, the route and the services**

Services: `ListPageFinder` (`$translator: '@translator'`), `PagePaths: '@...\ContaoPagePaths'`, `ContaoPagePaths`,
`ListPagesController` (`public: true`, tag `controller.service_arguments`).

- [ ] **Step 4: Add the smoke check to `bin/reset`'s Flare page checks**

After the `/events` check: `flare_check "$instance" /_sandbox/list-pages '"path":"/news"' '"path":"/events"'`.

- [ ] **Step 5: Run the tests to see them pass**

Run: `make test` — Expected: PHPUnit `OK`, node `# fail 0`.

- [ ] **Step 6: Verify on the running instances**

Run: `docker compose exec -T contao57 php vendor/bin/contao-console cache:clear` (and for `contao413`, `contao53`),
then `bin/smoke --contains '"path":"/news"' --contains '"path":"/events"' contao413 /_sandbox/list-pages` and the
same for `contao53` and `contao57`.
Expected: each prints a 200 and no `missing:` line. Then
`curl -si http://contao57.flare-sandbox.localhost:8090/_sandbox/list-pages | grep -i '^access-control'` →
`Access-Control-Allow-Origin: http://flare-sandbox.localhost:8090`.

- [ ] **Step 7: README** — in the dashboard section, one paragraph: `GET /_sandbox/list-pages` on every instance, what
it returns, what counts as a list page (the spec's rules in a sentence each).

- [ ] **Step 8: Commit**

```bash
git add bundle bin/reset README.md
git commit -m "Sandbox bundle: GET /_sandbox/list-pages, the list pages as JSON for the dashboard"
```

### Task 3: The homepage element

**Files:**
- Create: `bundle/src/Navigation/NavigationTiles.php`, `bundle/src/Controller/NavigationElementController.php`,
  `bundle/contao/dca/tl_content.php`, `bundle/contao/languages/en/default.php`,
  `bundle/contao/templates/content_element/flare_sandbox_navigation.html.twig`,
  `bundle/templates/_navigation_icons.html.twig`, `bundle/public/navigation.css`
- Modify: `bundle/config/services.yaml`, `fixtures/default/pages.yaml`, `bin/reset`, `README.md`
- Test: `bundle/tests/Navigation/NavigationTilesTest.php`

**Interfaces:**
- Consumes: `ListPageFinder::find()`, `ListPage`, `ListRef::showsTypeLabel()` (Task 1).
- Produces:
  - `final class NavigationTiles` — `public const TABLE_ICONS = ['tl_news' => 'newspaper', 'tl_calendar_events' =>
    'calendar', 'tl_member' => 'users', 'tl_faq' => 'message-circle', 'tl_page' => 'network', 'tl_files' =>
    'folder']`; fallback `'list'`, mixed `'layers'`; `static of(array $pages): array` (`list<ListPage>` →
    `list<array{title: string, path: string, icon: string, multi: bool, count: int, lists: list<array{title: string,
    typeLabel: string, showLabel: bool, missing: bool}>}>`).
  - `NavigationElementController` — `#[AsContentElement(self::TYPE, category: 'miscellaneous', template:
    'content_element/flare_sandbox_navigation')]`, `TYPE = 'flare_sandbox_navigation'`, extends
    `AbstractContentElementController`, `getResponse(Template $template, ContentModel $model, Request $request):
    Response` (types as in FLARE's `ListViewController`): data `tiles` = `NavigationTiles::of($finder->find())`,
    `stylesheet` = `/bundles/flaresandbox/navigation.css`; `setData()` then `getResponse()`.

- [ ] **Step 1: Write the failing tests** (`NavigationTilesTest`)

- `testTheIconFollowsTheTable`: one page per table → icons `newspaper`, `calendar`, `users`, `message-circle`,
  `network`, `folder`; `tl_product` → `list`; a missing list → `list`.
- `testOneListIsAFlameTile`: `multi` `false`, `count` 1.
- `testSeveralListsAreMulti`: two `tl_news` lists → `multi` `true`, `count` 2, icon `newspaper`; `tl_news` +
  `tl_calendar_events` → icon `layers`.
- `testTheLabelRuleIsPassedOn`: lists `('News', label 'News')` and `('Calendar', label 'Events')` → `showLabel`
  `false`, `true`.

- [ ] **Step 2: Run them to see them fail** — `make test`, errors for `NavigationTiles`.

- [ ] **Step 3: Implement `NavigationTiles::of()`** — Run `make test`, expected `OK`.

- [ ] **Step 4: Implement the element**

- Controller as above; service entry (autoconfigured, so the attribute registers it).
- DCA: `$GLOBALS['TL_DCA']['tl_content']['palettes']['flare_sandbox_navigation'] =
  '{type_legend},type;{invisible_legend:hide},invisible,start,stop';`
- Language: `$GLOBALS['TL_LANG']['CTE']['flare_sandbox_navigation'] = ['Sandbox navigation', 'Links every page that
  shows a FLARE list view.'];`
- Template: `<link rel="stylesheet" href="{{ stylesheet }}">`, wrapper `div.content-flare-sandbox-navigation`,
  `<h2>List pages</h2>`, then a `ul` of tiles or `<p>No pages with a list view yet.</p>`. Tile = `a` around: icon
  square (class `multi` when `tile.multi`), page title, the lists (`title`, a muted `typeLabel` span when
  `showLabel`, "missing list" muted when `missing`, comma-separated), the count. Autoescaping only (no `|raw` on
  titles). Icons from the macro file `@FlareSandbox/_navigation_icons.html.twig`: one inline Lucide-style SVG per
  icon name of `NavigationTiles` (24×24 viewBox, `stroke="currentColor"`, `fill="none"`, `aria-hidden="true"`).
- `navigation.css`: mockup B of the design (44 px rounded icon square with the flame gradient, `.multi` with the
  multi-list gradient; tile border becomes the gradient on `:hover`/`:focus-visible`; count bubble; colours with
  `light-dark()`), every selector under `.content-flare-sandbox-navigation`.

- [ ] **Step 5: Fixture and smoke check**

`fixtures/default/pages.yaml`, `tl_content`:
```yaml
  home-navigation:
    pid: '@article:home'
    type: flare_sandbox_navigation
    sorting: 256
```
`bin/reset`: change the `/` check to `flare_check "$instance" / "List pages" "News" "Events"`.

- [ ] **Step 6: Verify on the running instances (no reset)**

Clear the three caches; add the element on the lead only, the sync brings it to the followers:
`INSERT INTO tl_content (pid, ptable, sorting, tstamp, type) SELECT id, 'tl_article', 256, UNIX_TIMESTAMP(),
'flare_sandbox_navigation' FROM tl_article WHERE alias = 'home'` in `contao57`'s database, then
`docker compose exec -T contao57 php vendor/bin/contao-console sandbox:sync --force`.
Run `bin/smoke --contains 'List pages' --contains 'News' --contains 'Events' contao413 /` (and `contao53`,
`contao57`). Expected: 200 on all three. Open the homepage in the dashboard (Previews) in light and dark and compare
with mockup B; open the lead's backend and check the element type "Sandbox navigation" is offered.

- [ ] **Step 7: README** — a sentence on the element (fixture, type, what it shows) next to the fixtures section.

- [ ] **Step 8: Commit**

```bash
git add bundle fixtures/default/pages.yaml bin/reset README.md
git commit -m "Sandbox bundle: Sandbox navigation element, the list pages as tiles on the demo homepage"
```

### Task 4: Dashboard suggestion logic

**Files:**
- Create: `dashboard/suggest.js`, `dashboard/suggest.test.js`

**Interfaces:**
- Produces (named exports, no DOM):
  - `parsePages(data)` → `pages` array (each `{title, path, lists: [{title, typeLabel, missing}]}`); throws
    `TypeError` when `data` is not an object with a `pages` array of objects with string `title` and `path` and a
    `lists` array.
  - `showsTypeLabel(list)` → boolean (the Global Constraints rule).
  - `filterPages(pages, query)` → the matching pages in order; `query` trimmed and lowercased; empty → all; a page
    matches when the query is a substring of its title, path, or any list's title or type label.
  - `nextIndex(current, delta, count)` → highlight index, `-1` = none: `count` 0 → `-1`; from `-1`, `+1` → `0`, `-1`
    → `count - 1`; otherwise `current + delta`, and past either end → `-1`.

- [ ] **Step 1: Write the failing tests** (`node:test`, `assert/strict`, names as in `relay.test.js`)

- `testParsePagesAcceptsTheEndpointShape` (the JSON from Task 2's controller test → its `pages`).
- `testParsePagesRejectsAnythingElse`: `null`, `[]`, `{}`, `{pages: 'x'}`, `{pages: [{title: 1, path: '/'}]}`,
  `{pages: [{title: 'a', path: '/'}]}` (no `lists`) → each throws `TypeError`.
- `testTheTypeLabelIsShownOnlyWhenItAddsSomething`: the four cases of `ListRefTest` (Task 1).
- `testAnEmptyQueryShowsAll`, `testTheQueryMatchesTitlePathAndLists` (`'NEWS'` finds by title, `'/eve'` by path,
  `'2025'` by a list title, `'events'` by a type label), `testNothingMatches` (`'/zzz'` → `[]`).
- `testNextIndexWalksAndLeaves`: `nextIndex(-1, 1, 3)` 0; `nextIndex(2, 1, 3)` -1; `nextIndex(-1, -1, 3)` 2;
  `nextIndex(0, -1, 3)` -1; `nextIndex(-1, 1, 0)` -1.

- [ ] **Step 2: Run them to see them fail** — `make test`, node reports the missing module.

- [ ] **Step 3: Implement `suggest.js`** — then `make test`, expected PHPUnit `OK`, node `# fail 0`.

- [ ] **Step 4: Commit**

```bash
git add dashboard/suggest.js dashboard/suggest.test.js
git commit -m "Sandbox dashboard: suggestion logic for the address field (filter, label rule, keyboard)"
```

### Task 5: Dashboard address bar

**Files:**
- Modify: `dashboard/index.html`, `dashboard/app.js`, `dashboard/style.css`, `README.md`

**Interfaces:**
- Consumes: `parsePages`, `showsTypeLabel`, `filterPages`, `nextIndex` (Task 4); `navigatePreviews(path)` and
  `originOf(id)`, `config.lead` (existing in `app.js`).

- [ ] **Step 1: Markup** — wrap `#address` in `div.address-box`; the input gets `role="combobox"`,
  `aria-autocomplete="list"`, `aria-controls="suggestions"`, `aria-expanded="false"`; add a chevron element and
  `ul#suggestions` (`role="listbox"`, `hidden`) inside the box; options `li` with `role="option"`, ids
  `suggestion-<n>`, `aria-activedescendant` on the input for the highlight.

- [ ] **Step 2: Behaviour in `app.js`** (all text through `textContent`)

- Load: fetch `originOf(config.lead) + '/_sandbox/list-pages'` (`cache: 'no-store'`) on start and on every opening;
  `parsePages()` the JSON; on any failure keep the last good pages (none at first) and stay silent (one
  `console.warn` per failure at most).
- Open on focus and click with all pages (select the text); typing filters with `filterPages()`; an empty result
  closes the panel.
- ↑/↓ via `nextIndex()`; Enter: highlighted → `navigatePreviews(page.path)`, else the existing submit; Esc: close and
  restore the path from before opening.
- Click on an option → `navigatePreviews(path)`; close on navigation, outside click and `focusout` leaving the box.
- Row: title, centred `·`, path (`.path`), then on the right the lists comma-separated, each title plus a muted label
  span when `showsTypeLabel()`; a missing list reads "missing list", muted.

- [ ] **Step 3: Styles in `style.css`** (design: Dashboard look)

Input stays the 36 px pill in place; `.address-box.open` draws a panel 6 px around it (`inset: -6px -6px auto`,
background of the dropdown `var(--raised)`, `border-radius: 24px`, shadow) with the listbox below; options 36 px
pills with the input's horizontal padding; highlight `background: #2a3040`, `border-radius: 999px`; path
`color: var(--accent)`, monospace; dot with equal `margin-inline`; label muted; chevron rotates when open; the list
scrolls past `max-height: min(60vh, 420px)`. The header height (52 px) must not change when the panel opens.

- [ ] **Step 4: Verify in the browser**

`make test` (PHPUnit `OK`, node `# fail 0`), then in the dashboard (Previews view, preview tools): focus shows News
and Events; typing `eve` leaves Events; ↓ Enter sends all three previews to `/events`; Esc restores; `/zzz` closes the
panel and Enter navigates to `/zzz`; with the endpoint unreachable (stop `contao57` briefly, or block the URL) the
field still navigates and the console shows at most one warning; the header stays 52 px open and closed.

- [ ] **Step 5: README** — the address field paragraph: suggestions, keys, data from the lead.

- [ ] **Step 6: Commit**

```bash
git add dashboard README.md
git commit -m "Sandbox dashboard: address bar suggests the list pages (combobox, one panel around the input)"
```
