# Design: list page navigation — finder, endpoint, address bar suggestions, homepage element

Status: full design, approved by the user 2026-12-17. Decisions marked *(user)* were made in the brainstorming
conversation; the rest are marked *(my call)*. Branch: `sandbox/navigating-swiftly`.

## Intent

Testing FLARE in the sandbox means opening the pages that hold a FLARE list (a "List view" element). Today that means
knowing and typing their paths, in the dashboard's address field or in an instance opened on its own. As custom
fixtures add pages, that gets slower. The user wants every list page one or two clicks away: suggested in the
dashboard's address field, and linked from the demo homepage of every instance *(user)*.

## Goals, non-goals, anti-goals

- **Goals**
  - A PHP finder in the sandbox bundle that finds the pages with list view elements, with their lists *(user)*.
  - An HTTP endpoint under `/_sandbox/` that answers with the finder's result *(user: the existing `/_sandbox/`
    prefix, not a new one)*.
  - The dashboard's address field (Previews view) becomes a browser-style address bar: type a path as today, or pick
    a suggested list page from a dropdown *(user)*.
  - A "Sandbox navigation" content element on the demo homepage that links every list page *(user)*.
- **Non-goals**
  - Reader pages, or any page without a list view element (a reader needs an entry to link to).
  - Suggestions in the Backend view (it has no address field).
  - Changes to FLARE itself (`src/`, templates) or to `v0.2`.
- **Anti-goals**
  - Suggestions that link to pages a visitor gets a 404 on (unpublished page, article or element).
  - A broken address field when the lead does not answer: it must work as today, without suggestions.
  - Backend settings that must be synced and translated across versions just to drive a navigation aid.

## What counts as a list page *(user approved all of the following)*

- A page with at least one **published** `flare_listview` element in a **published** article. Published means for the
  page and the article: `published` set and inside `start`/`stop`; for the element: not `invisible` and inside
  `start`/`stop`. Frontend preview mode is not honoured: the rules are always the strict ones *(my call)*.
- **Nested elements count** (Contao 5 element groups and other containers: `tl_content.ptable = 'tl_content'`); every
  ancestor element must be published too, and the chain must end in a published article.
- **Hidden pages count** ("hide in navigation" says nothing about testing).
- **Only regular pages** (`type = 'regular'`): error pages, forwards and redirects are left out *(my call)*.
- **All website roots count**; each page's path is the one the frontend builds (language prefix, URL suffix).
- **A missing list** (the element's `flare_listId` points nowhere) still makes a list page: the list shows as
  "missing list", muted. An unpublished list shows under its title like any other *(my call)*.
- **Order:** the backend page tree (roots by `sorting`, then depth-first by `sorting`); within a page, lists in element
  order (article `sorting`, then element `sorting`, nested elements after their parent's position). A list that
  appears twice on a page shows twice *(my call)*.
- **Each instance finds its own pages.** The dashboard asks the lead (the followers hold the same pages anyway).

## Approaches

1. **Plain queries; the dashboard asks the lead directly** — *chosen (user)*. One finder service reads pages, articles,
   elements and lists with a few DBAL queries; the published rules are written once. Each instance serves
   `GET /_sandbox/list-pages`; the response allows the dashboard's origin (CORS), derived from the request host the
   way the frame scripts already derive it. The element calls the finder directly.
2. **Like 1, but through the dashboard's own host** (Traefik routes `flare-sandbox.localhost/_sandbox/list-pages` to
   the lead; no CORS). Rejected: the proxy config would have to know the lead, and the dashboard host would serve more
   than the dashboard.
3. **Like 1, but with Contao's model finders.** Rejected: Contao has no lookup for "elements of type X anywhere", so it
   walks every page's articles; nested elements differ between 4.13 and 5.x; many more queries on every opening of the
   address field.

## Design

### Finder (sandbox bundle)

- A service, e.g. `HeimrichHannot\FlareSandbox\Navigation\ListPageFinder`, with one method returning a list of
  `ListPage` value objects: page id, title (`tl_page.title`), path, and a list of `ListRef` (list id, title, type, type
  label, table (`dc`), `missing` flag).
- Discovery by DBAL (`tl_page`, `tl_article`, `tl_content`, `tl_flare_list`), version-neutral:
  - On 4.13, `tl_content.ptable` is `''` for article children; treat `''` like `'tl_article'`.
  - Boolean columns differ in storage between versions (`''`/`'1'` vs `0`/`1`); compare so that both read correctly.
  - `start`/`stop` are strings; empty means unbounded.
- **Path:** Contao builds it: `PageModel::findByPk($id)` → `loadDetails()` → `getAbsoluteUrl()` (exists on 4.13 and
  5.x; FLARE uses it the same way), then keep path and query only. The home page (alias `index`) is `/`.
- **Type label:** FLARE's translation of the type, domain `flare_list_driver` (`flare_news` → "News"), locale `en`
  *(my call: the dashboard and fixtures are English)*; a missing translation falls back to the raw type.
- No caching: it runs per request (a handful of queries).

### Endpoint

- `GET /_sandbox/list-pages` on every instance, no `_scope` (like `/_sandbox/apply`: no session, no request token).
  The frame script listener already skips `/_sandbox/*`.
- JSON:
  ```json
  {"pages": [{"title": "News", "path": "/news",
              "lists": [{"title": "News", "type": "flare_news", "typeLabel": "News", "table": "tl_news", "missing": false}]}]}
  ```
- Headers: `Access-Control-Allow-Origin: <dashboard origin>` (request scheme + host without its first label + port,
  the derivation `FrameScriptListener::dashboardOrigin()` uses; move it to a shared helper), `Vary: Origin`,
  `Cache-Control: no-store`. A finder failure answers 500 with `{"error": "..."}`; the dashboard then shows no
  suggestions.

### Dashboard: address bar suggestions *(look and behaviour approved by the user, mockup round 6)*

- **Look**
  - One line per list page: page title (bold) · path (in the accent orange `#ff8a5c`, monospace); the dot centred with
    equal space on both sides.
  - On the right: the lists, comma-separated; each list's title, then its type label in muted grey. The label is left
    out when it equals the title (compared case-insensitively, trimmed).
  - The input keeps its 36 px pill and its place. Open, a panel reaches 6 px around it (background of the dropdown,
    rounded to match), so the input reads as the first pill of the list; suggestions are 36 px pills of the same
    inset below it. The highlighted suggestion gets a neutral pill a little brighter than the panel. Chevron in the
    input, flipped when open. No type literal (`flare_news`), no badges.
- **Behaviour**
  - Focus or click opens the panel with all list pages, whatever path the field holds (the text is selected, as in a
    browser); only typing filters, by page title, path and list titles/labels *(my call)*.
  - ↑/↓ moves the highlight; Enter goes to the highlighted page, or with none highlighted, to the typed path (as
    today); Esc closes and restores the path.
  - Click on a suggestion sends all three previews there (the same as typing its path).
  - Closes on navigation, click outside, or focus leaving.
  - Data: fetched from the lead's `/_sandbox/list-pages` when the dashboard loads and again on every opening; on
    failure the field works as today, without suggestions.
- **Code** *(my call)*: the filter, the label rule and the keyboard state as a pure module (like `relay.js`), with node
  tests; DOM and fetching in `app.js`. ARIA combobox pattern (`role="combobox"`, `aria-expanded`, listbox with
  `aria-activedescendant`).

### Homepage element "Sandbox navigation" *(direction B of mockup round 2, user)*

- **Type** `flare_sandbox_navigation`, label "Sandbox navigation", category *miscellaneous*, registered with
  `#[AsContentElement]` on an `AbstractContentElementController` (works on 4.13 and 5.x; type the template parameter
  as `Contao\Template` the way FLARE's controllers do). Palette: type plus Contao's usual invisible/start/stop; no
  settings *(user: nothing to configure)*. It always lists every list page of its instance.
  Template as FLARE does it: `contao/templates/content_element/flare_sandbox_navigation.html.twig`, named in the
  attribute (FLARE's list view element works this way on 4.13 and 5.x).
- **Fixture:** added to `fixtures/default` on the home article, after the intro text. `tl_content` is synced, so the
  type must exist on all three versions; it has no file fields, so the lead's blocking keeps it.
- **Look:** heading "List pages" (fixed text *(my call)*), then one tile per list page:
  - a 44 px rounded icon square with a gradient, the page title (bold) with its lists below (title + muted type label,
    same equality rule as the dashboard), and a small round count of the page's lists on the right;
  - the whole tile is the link (to the page's path, on the instance's own host); the path itself is not shown, as in
    the mockup;
  - hover/focus: the tile's border turns into the gradient;
  - **gradient:** the FLARE flame (`#ff5f6d` → `#ffc371`) for a page with one list; purple to orange (`#8a7dff` →
    `#ff8a5c`) for every page with more than one list *(user)*;
  - **icon** by the table each list shows (`dc`) *(user approved the recommendation)*: `tl_news` newspaper,
    `tl_calendar_events` calendar, `tl_member` people, `tl_faq` speech bubble, `tl_page` page tree, `tl_files` folder,
    anything else a generic list icon. A page with several lists: their shared icon if they all map to the same one,
    otherwise a stacked-layers icon. Inline SVG in the Lucide style, bundled with the sandbox (no FLARE templates);
  - light and dark through `light-dark()` (the sandbox theme sets `color-scheme: dark light`).
- **Empty:** the heading, then "No pages with a list view yet."
- **Styles:** their own file `bundle/public/navigation.css`, linked from the element's template (the instances already
  serve `/bundles/flaresandbox/*` with `Cache-Control: no-cache`).

## Constraints

- Sandbox only: nothing in FLARE's `src/`, templates or `v0.2` changes.
- Runs unchanged on Contao 4.13 (PHP 8.2), 5.3 and 5.7.
- The bundle keeps its 120-character lines and `declare(strict_types=1)`.
- Tests: PHPUnit for the finder (published rules, nesting, 4.13's empty `ptable`, missing list, order, regular pages
  only, label rule) in the style of the existing tests (in-memory SQLite where the sync tests use it); node tests for
  the dashboard's pure module. README: the endpoint, the address bar and the element.

## Left to the builder

- Class and file names beyond those fixed above; how the path is extracted from the absolute URL.
- How the tree order is computed (one query of all pages, ordered in PHP, is enough).
- The exact icon SVGs and the spacing of the tile, within the mockup's look.
