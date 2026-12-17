import { createFrameHistory } from './frame-history.js';
import { displayPath, pathToNavigate } from './address.js';
import { createRelay } from './relay.js';
import { filterPages, nextIndex, parsePages, showsTypeLabel } from './suggest.js';

const STALE_RELOADS = 3;
const STALE_DELAY_MS = 1000;
// How long a frame has to answer the ping after its load event before it counts as a page without frame script.
const PING_TIMEOUT_MS = 1000;
const BADGES = {
    ok: 'ok',
    warnings: 'warnings',
    stale: 'stale',
    error: 'error',
    none: 'no report',
};

// The favicon is the header's logo, so there is one drawing of it.
const logo = document.querySelector('.logo').outerHTML;
document.getElementById('favicon').href = `data:image/svg+xml,${encodeURIComponent(logo)}`;

let config;
try {
    const response = await fetch('config.json', { cache: 'no-store' });
    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }
    config = await response.json();
    if (!Array.isArray(config.instances) || typeof config.lead !== 'string') {
        throw new Error('instances or lead missing');
    }
} catch (error) {
    const message = document.createElement('p');
    message.className = 'load-error';
    message.textContent = `The dashboard's config.json could not be loaded (${error.message}). `
        + 'Run make up or make reset to write it.';
    document.body.prepend(message);
    throw error;
}
const ids = config.instances.map((instance) => instance.id);
const relay = createRelay(ids);
const originOf = (id) => `${location.protocol}//${id}.${location.host}`;

const els = {
    views: document.getElementById('views'),
    backend: document.getElementById('backend'),
    previews: document.getElementById('previews'),
    address: document.getElementById('address'),
    addressForm: document.getElementById('address-form'),
    addressBox: document.querySelector('.address-box'),
    suggestions: document.getElementById('suggestions'),
    width: document.getElementById('width'),
    widthControl: document.getElementById('width-control'),
    backendNav: document.getElementById('backend-nav'),
    previewNav: document.getElementById('preview-nav'),
    navButtons: document.getElementById('nav-buttons'),
};

// Per instance: iframe, wrapper, badge; the path the frame last reported, how often a stale frame was reloaded.
const frames = {};
const lastPath = {};
const staleReloads = {};
const staleTimers = {};

function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) {
        node.className = className;
    }
    if (text !== undefined) {
        node.textContent = text;
    }

    return node;
}

/**
 * After every load event of a frame, pings the new document: one with a frame script answers (call the returned
 * function on its pong), one without does not, and `onSilent` runs. Load events and the frame's own messages arrive in
 * no fixed order, so asking is the only way to tell which document a report came from.
 */
function watchLoads(iframe, origin, onSilent) {
    let check = null;
    iframe.addEventListener('load', () => {
        if (check !== null) {
            clearTimeout(check.timer);
        }
        // The initial about:blank of a frame without src yet.
        if (!iframe.getAttribute('src')) {
            return;
        }

        const current = { answered: false };
        current.timer = setTimeout(() => {
            if (!current.answered) {
                onSilent();
            }
        }, PING_TIMEOUT_MS);
        check = current;
        iframe.contentWindow.postMessage({ type: 'flare-sandbox:ping' }, origin);
    });

    return () => {
        if (check !== null) {
            check.answered = true;
        }
    };
}

/** A reload button from the template, its icon turning once per click. */
function reloadButton(title, onClick) {
    const button = els.navButtons.content.querySelector('[data-action="reload"]').cloneNode(true);
    button.title = title;
    button.setAttribute('aria-label', title);
    button.addEventListener('click', () => {
        onClick();
        // Restarts the turn on every click.
        button.classList.remove('spin');
        void button.offsetWidth;
        button.classList.add('spin');
    });
    button.addEventListener('animationend', () => button.classList.remove('spin'));

    return button;
}

/**
 * Fills a button group from the template (back, forward, reload, home) and keeps its history: `onPage()` takes the
 * frame's reports, `go` is called with the path a back or forward step leads to.
 */
function navGroup(container, { go, reload, home, titles = {} }) {
    container.append(els.navButtons.content.cloneNode(true));
    const history = createFrameHistory();
    const button = (action) => container.querySelector(`[data-action="${action}"]`);
    for (const [action, title] of Object.entries(titles)) {
        button(action).title = title;
        button(action).setAttribute('aria-label', title);
    }

    const render = () => {
        button('back').disabled = !history.canGoBack();
        button('forward').disabled = !history.canGoForward();
    };
    const step = (path) => {
        if (path !== null) {
            go(path);
        }
        render();
    };

    button('back').addEventListener('click', () => step(history.back()));
    button('forward').addEventListener('click', () => step(history.forward()));
    button('home').addEventListener('click', home);
    button('reload').replaceWith(reloadButton(button('reload').title, () => reload(history.current())));

    return {
        onPage(path) {
            history.onPage(path);
            render();
        },
    };
}

// Backend view: one frame of the lead's backend, with its own history for the back and forward buttons.
const BACKEND_HOME = '/contao';
const backendFrame = element('iframe');
backendFrame.title = 'Backend';
backendFrame.src = originOf(config.lead) + BACKEND_HOME;
els.backend.append(backendFrame);
// Whether the frame's current document has the backend script (it reported; a silent document resets it).
let backendReported = false;
const backendPong = watchLoads(backendFrame, originOf(config.lead), () => {
    backendReported = false;
});

/** A frame that reported has the backend script and navigates itself (Turbo where there is); any other is reloaded. */
function navigateBackend(path, replace = false) {
    if (!backendReported) {
        backendFrame.src = originOf(config.lead) + path;
        return;
    }

    backendFrame.contentWindow.postMessage({ type: 'flare-sandbox:navigate', path, replace }, originOf(config.lead));
}

const backendNav = navGroup(els.backendNav, {
    go: (path) => navigateBackend(path, true),
    reload: (current) => {
        if (backendReported) {
            backendFrame.contentWindow.postMessage({ type: 'flare-sandbox:reload' }, originOf(config.lead));
        } else {
            backendFrame.src = originOf(config.lead) + (current ?? BACKEND_HOME);
        }
    },
    home: () => navigateBackend(BACKEND_HOME),
    titles: { home: 'Backend home' },
});

// Previews: one frame per instance.
for (const { id, label } of config.instances) {
    const preview = element('div', 'preview');
    const head = element('div', 'preview-head');
    const badge = element('span', 'badge none', BADGES.none);
    const code = element('span', 'code');
    code.hidden = true;
    // Status, HTTP code and reload in one pill, like the header's button groups.
    const controls = element('div', 'pill');
    controls.append(badge, code, reloadButton(`Reload ${label}`, () => reloadFrame(id, { manual: true })));
    head.append(element('strong', '', `${label}${id === config.lead ? ' (lead)' : ''}`), controls);

    const wrapper = element('div', 'preview-frame');
    const iframe = element('iframe');
    iframe.title = label;
    wrapper.append(iframe);
    preview.append(head, wrapper);
    els.previews.append(preview);

    // A page without frame script (Symfony's "No route found", thrown before Contao's routing; not HTML) does not
    // report: the frame shows "no report", not the last page's state, and the next navigation reloads it.
    const pong = watchLoads(iframe, originOf(id), () => {
        relay.reset(id);
        renderStatus();
    });
    frames[id] = { preview, iframe, wrapper, badge, code, pong };
    iframe.addEventListener('load', () => {
        if (relay.onLoad(id)) {
            renderStatus();
        }
    });
    lastPath[id] = null;
    staleReloads[id] = 0;
    staleTimers[id] = null;
}

/** "third": the previews share the width equally, none narrower than 390 px; otherwise a fixed width in px. */
function applyWidth() {
    const third = els.width.value === 'third';
    for (const { preview } of Object.values(frames)) {
        preview.classList.toggle('third', third);
        preview.style.width = third ? '' : `${els.width.value}px`;
    }
}

/** (Re)loads a preview at the shared path; until it reports, it has no status. */
function reloadFrame(id, { manual = false, path = null } = {}) {
    clearTimeout(staleTimers[id]);
    staleTimers[id] = null;
    if (manual) {
        staleReloads[id] = 0;
    }

    // The frame's current target: an explicit path, the navigation in flight, the shared path, its last report.
    const target = path ?? relay.pending(id) ?? relay.current() ?? lastPath[id] ?? '/';
    relay.reset(id);
    relay.expect(id, target);
    frames[id].wrapper.classList.remove('pending');
    frames[id].iframe.src = originOf(id) + target;
    renderStatus();
}

/**
 * A navigation or reload command: a frame that reported has the script and follows; any other is reloaded, and so is
 * one with a navigation in flight (its new document has no script yet, so a message to it would be lost).
 */
function goTo(id, path, reload = false) {
    if (reload || relay.info(id) === null) {
        reloadFrame(id, { path });
        return;
    }

    frames[id].iframe.contentWindow.postMessage({ type: 'flare-sandbox:navigate', path }, originOf(id));
}

/** Sends every preview to a path (the path field, home, back and forward of the previews). */
function navigatePreviews(path) {
    els.address.value = displayPath(path);
    for (const navigation of relay.navigateAll(path)) {
        goTo(navigation.instance, navigation.path, navigation.reload);
    }
}

// The previews' buttons work on all three at once; their history is the shared path's.
const previewNav = navGroup(els.previewNav, {
    go: navigatePreviews,
    reload: () => {
        for (const id of ids) {
            reloadFrame(id, { manual: true });
        }
    },
    home: () => navigatePreviews('/'),
    titles: { reload: 'Reload all', home: 'Home (/)' },
});

function renderStatus() {
    const info = relay.info(config.lead);
    const status = relay.status(typeof info?.generation === 'number' ? info.generation : null);

    for (const id of ids) {
        const { badge, wrapper, code } = frames[id];
        const state = status[id] ?? 'none';
        const detail = relay.info(id);
        badge.className = `badge ${state}`;
        badge.textContent = BADGES[state] + (state === 'warnings' ? ` (${detail.warnings})` : '');
        // Display only: an HTTP error page is not a fifth status.
        code.hidden = !(detail && detail.status >= 400);
        code.textContent = detail ? String(detail.status) : '';
        badge.title = state === 'error' ? detail.error : detail ? `generation ${detail.generation}` : '';

        // A frame that reported and is behind is reloaded (up to 3 times, 1 s apart) before it is shown.
        if (state === 'stale' && staleReloads[id] < STALE_RELOADS) {
            wrapper.classList.add('pending');
            if (staleTimers[id] === null) {
                staleTimers[id] = setTimeout(() => {
                    staleTimers[id] = null;
                    staleReloads[id] += 1;
                    reloadFrame(id);
                }, STALE_DELAY_MS);
            }
        } else {
            wrapper.classList.remove('pending');
            if (state !== 'stale' && state !== 'none') {
                staleReloads[id] = 0;
            }
        }
    }
}

/**
 * Puts the view switch's blob under the active option (its edges: --blob-l, --blob-r). Animated, its leading edge
 * moves first (the CSS delays the trailing one by direction); still, it jumps (first paint, a resize).
 */
function moveBlob(animate = true) {
    const active = els.views.querySelector('button[aria-pressed="true"]');
    const left = active.offsetLeft;
    const previous = Number.parseFloat(els.views.style.getPropertyValue('--blob-l'));
    els.views.classList.toggle('still', !animate);
    els.views.classList.toggle('to-right', animate && left > previous);
    els.views.classList.toggle('to-left', animate && left < previous);
    els.views.style.setProperty('--blob-l', `${left}px`);
    els.views.style.setProperty('--blob-r', `${els.views.clientWidth - left - active.offsetWidth}px`);
    els.views.classList.add('placed');
}

function showView(view) {
    for (const button of els.views.querySelectorAll('button')) {
        button.setAttribute('aria-pressed', String(button.dataset.view === view));
    }
    moveBlob();
    els.backend.hidden = view !== 'backend';
    els.previews.hidden = view !== 'previews';
    els.backendNav.hidden = view !== 'backend';
    els.addressForm.hidden = view !== 'previews';
    els.widthControl.hidden = view !== 'previews';

    if (view === 'previews') {
        // The backend may have changed the data: show all three fresh.
        for (const id of ids) {
            reloadFrame(id, { manual: true, path: relay.current() ?? '/' });
        }
    }
}

window.addEventListener('message', (event) => {
    const message = event.data;
    const id = message?.instance;

    // The backend frame, on the lead's origin.
    if (id === config.lead && event.origin === originOf(id) && event.source === backendFrame.contentWindow) {
        if (message.type === 'flare-sandbox:backend' && typeof message.path === 'string') {
            backendReported = true;
            backendNav.onPage(message.path);
        } else if (message.type === 'flare-sandbox:pong') {
            backendPong();
        }
        return;
    }

    // The sender must be the frame of that instance, on that instance's origin.
    if (!ids.includes(id) || event.origin !== originOf(id) || event.source !== frames[id].iframe.contentWindow) {
        return;
    }

    if (message.type === 'flare-sandbox:pong') {
        frames[id].pong();
    } else if (message.type === 'flare-sandbox:page') {
        lastPath[id] = message.path;
        const navigations = relay.onPage(id, message.path, {
            generation: message.generation,
            error: message.error,
            warnings: message.warnings,
            status: message.status,
        });
        for (const navigation of navigations) {
            goTo(navigation.instance, navigation.path, navigation.reload);
        }
        els.address.value = displayPath(relay.current() ?? message.path);
        if (relay.current() !== null) {
            previewNav.onPage(relay.current());
        }
        renderStatus();
    } else if (message.type === 'flare-sandbox:scroll' && typeof message.ratio === 'number') {
        for (const scroll of relay.onScroll(id, message.ratio)) {
            if (relay.info(scroll.instance) !== null) {
                frames[scroll.instance].iframe.contentWindow.postMessage(
                    { type: 'flare-sandbox:scroll', ratio: scroll.ratio },
                    originOf(scroll.instance),
                );
            }
        }
    }
});

els.views.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (button) {
        showView(button.dataset.view);
    }
});
els.width.addEventListener('change', applyWidth);
els.addressForm.addEventListener('submit', (event) => {
    event.preventDefault();
    closeSuggestions();
    const path = pathToNavigate(els.address.value.trim(), relay.current());
    if (path.startsWith('/')) {
        navigatePreviews(path);
    }
});

// The path field's suggestions: the lead's list pages (`/_sandbox/list-pages`), loaded at start and on every opening.
// Without them (the lead is down, or answers something else) the field works as a plain path field.
const suggest = {
    pages: [],
    shown: [],
    index: -1,
    // The path before the panel opened: Esc restores it. Whether the user typed since (opening shows all pages).
    before: '',
    typed: false,
    // Opened and not closed by the user since (a panel without matches is hidden, not closed).
    wanted: false,
    // The last loaded answer, to re-render an open panel only when it changed.
    loaded: '',
    // One warning per run of failed loads, not one per opening.
    failing: false,
    // A click that focuses the field selects its text (the click itself would place the caret).
    selectOnClick: false,
};

async function loadSuggestions() {
    try {
        const response = await fetch(originOf(config.lead) + '/_sandbox/list-pages', { cache: 'no-store' });
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }
        const text = await response.text();
        suggest.pages = parsePages(JSON.parse(text));
        suggest.failing = false;
        if (text !== suggest.loaded && suggest.wanted) {
            showSuggestions(suggest.typed ? els.address.value : '');
        }
        suggest.loaded = text;
    } catch (error) {
        if (!suggest.failing) {
            console.warn(`The list pages could not be loaded from the lead (${error.message}).`);
        }
        suggest.failing = true;
    }
}

const isOpen = () => !els.suggestions.hidden;

function suggestionRow(page, index) {
    const option = element('li', 'suggestion');
    option.id = `suggestion-${index}`;
    option.setAttribute('role', 'option');
    option.setAttribute('aria-selected', 'false');
    option.dataset.index = String(index);

    const main = element('span', 'main');
    main.append(element('span', 'title', page.title), element('span', 'dot', '·'), element('span', 'path', page.path));

    const lists = element('span', 'lists');
    page.lists.forEach((list, n) => {
        if (n > 0) {
            lists.append(', ');
        }
        if (list.missing) {
            lists.append(element('span', 'type', 'missing list'));
            return;
        }
        lists.append(String(list.title ?? ''));
        if (showsTypeLabel(list)) {
            lists.append(' ', element('span', 'type', list.typeLabel));
        }
    });

    option.append(main, lists);

    return option;
}

/** Shows the pages matching the query; closes the panel when none does. */
function showSuggestions(query) {
    suggest.shown = filterPages(suggest.pages, query);
    suggest.index = -1;
    els.address.removeAttribute('aria-activedescendant');

    if (suggest.shown.length === 0) {
        hidePanel();
        return;
    }

    els.suggestions.replaceChildren(...suggest.shown.map(suggestionRow));
    els.suggestions.hidden = false;
    els.addressBox.classList.add('open');
    els.address.setAttribute('aria-expanded', 'true');
}

function openSuggestions() {
    if (suggest.wanted) {
        return;
    }
    suggest.wanted = true;
    suggest.before = els.address.value;
    suggest.typed = false;
    showSuggestions('');
    loadSuggestions();
}

function closeSuggestions() {
    suggest.wanted = false;
    hidePanel();
}

function hidePanel() {
    els.suggestions.hidden = true;
    els.suggestions.replaceChildren();
    els.addressBox.classList.remove('open');
    els.address.setAttribute('aria-expanded', 'false');
    els.address.removeAttribute('aria-activedescendant');
    suggest.shown = [];
    suggest.index = -1;
}

function highlight(index) {
    suggest.index = index;
    for (const option of els.suggestions.children) {
        option.setAttribute('aria-selected', String(Number(option.dataset.index) === index));
    }
    if (index === -1) {
        els.address.removeAttribute('aria-activedescendant');
    } else {
        els.address.setAttribute('aria-activedescendant', `suggestion-${index}`);
        document.getElementById(`suggestion-${index}`).scrollIntoView({ block: 'nearest' });
    }
}

function chooseSuggestion(index) {
    const page = suggest.shown[index];
    closeSuggestions();
    if (page) {
        navigatePreviews(page.path);
    }
}

els.address.addEventListener('pointerdown', () => {
    suggest.selectOnClick = document.activeElement !== els.address;
});
els.address.addEventListener('focus', () => {
    openSuggestions();
    els.address.select();
});
els.address.addEventListener('click', () => {
    openSuggestions();
    if (suggest.selectOnClick) {
        els.address.select();
    }
    suggest.selectOnClick = false;
});
els.address.addEventListener('beforeinput', () => {
    if (!isOpen()) {
        suggest.before = els.address.value;
    }
});
els.address.addEventListener('input', () => {
    suggest.wanted = true;
    suggest.typed = true;
    showSuggestions(els.address.value);
});
els.address.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (!isOpen()) {
            // Hidden for want of matches: all pages again, the path before opening kept for Esc.
            if (suggest.wanted) {
                suggest.typed = false;
                showSuggestions('');
            } else {
                openSuggestions();
            }
            return;
        }
        highlight(nextIndex(suggest.index, event.key === 'ArrowDown' ? 1 : -1, suggest.shown.length));
    } else if (event.key === 'Enter' && isOpen() && suggest.index !== -1) {
        event.preventDefault();
        chooseSuggestion(suggest.index);
    } else if (event.key === 'Escape' && isOpen()) {
        event.preventDefault();
        els.address.value = suggest.before;
        closeSuggestions();
    }
});
// Keep the focus in the field while an option is pressed.
els.suggestions.addEventListener('pointerdown', (event) => event.preventDefault());
els.suggestions.addEventListener('pointermove', (event) => {
    const option = event.target.closest('[role="option"]');
    if (option && Number(option.dataset.index) !== suggest.index) {
        highlight(Number(option.dataset.index));
    }
});
els.suggestions.addEventListener('click', (event) => {
    const option = event.target.closest('[role="option"]');
    if (option) {
        chooseSuggestion(Number(option.dataset.index));
    }
});
els.addressBox.addEventListener('focusout', (event) => {
    if (!els.addressBox.contains(event.relatedTarget)) {
        closeSuggestions();
    }
});
loadSuggestions();

applyWidth();
renderStatus();
// The options' widths change once the font has loaded, and with the zoom.
new ResizeObserver(() => moveBlob(false)).observe(els.views);
moveBlob(false);
