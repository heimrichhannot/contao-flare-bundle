import assert from 'node:assert/strict';
import { test } from 'node:test';
import { filterPages, nextIndex, parsePages, showsTypeLabel } from './suggest.js';

const ENDPOINT_JSON = '{"pages":[{"title":"News","path":"/news","lists":[{"title":"News","type":"flare_news",'
    + '"typeLabel":"News","table":"tl_news","missing":false}]}]}';

const PAGES = [
    { title: 'News', path: '/news', lists: [{ title: 'News', typeLabel: 'News', missing: false }] },
    { title: 'Calendar', path: '/events', lists: [{ title: 'Calendar', typeLabel: 'Events', missing: false }] },
    {
        title: 'Archive compare',
        path: '/archive-compare',
        lists: [
            { title: 'News 2025', typeLabel: 'News', missing: false },
            { title: 'Upcoming', typeLabel: 'Events', missing: false },
        ],
    },
];

const paths = (pages) => pages.map((page) => page.path);

test('testParsePagesAcceptsTheEndpointShape', () => {
    assert.deepEqual(parsePages(JSON.parse(ENDPOINT_JSON)), JSON.parse(ENDPOINT_JSON).pages);
});

test('testParsePagesRejectsAnythingElse', () => {
    for (const data of [
        null,
        [],
        {},
        { pages: 'x' },
        { pages: [{ title: 1, path: '/' }] },
        { pages: [{ title: 'a', path: '/' }] },
    ]) {
        assert.throws(() => parsePages(data), TypeError, JSON.stringify(data));
    }
});

test('testTheTypeLabelIsShownOnlyWhenItAddsSomething', () => {
    assert.equal(showsTypeLabel({ title: 'News', typeLabel: 'News', missing: false }), false);
    assert.equal(showsTypeLabel({ title: ' news ', typeLabel: 'News', missing: false }), false);
    assert.equal(showsTypeLabel({ title: 'Calendar', typeLabel: 'Events', missing: false }), true);
    assert.equal(showsTypeLabel({ title: '', typeLabel: '', missing: true }), false);
});

test('testAnEmptyQueryShowsAll', () => {
    assert.deepEqual(filterPages(PAGES, ''), PAGES);
    assert.deepEqual(filterPages(PAGES, '   '), PAGES);
});

test('testTheQueryMatchesTitlePathAndLists', () => {
    assert.deepEqual(paths(filterPages(PAGES, 'NEWS')), ['/news', '/archive-compare']);
    assert.deepEqual(paths(filterPages(PAGES, '/eve')), ['/events']);
    assert.deepEqual(paths(filterPages(PAGES, '2025')), ['/archive-compare']);
    assert.deepEqual(paths(filterPages(PAGES, 'events')), ['/events', '/archive-compare']);
});

test('testNothingMatches', () => {
    assert.deepEqual(filterPages(PAGES, '/zzz'), []);
});

test('testNextIndexWalksAndLeaves', () => {
    assert.equal(nextIndex(-1, 1, 3), 0);
    assert.equal(nextIndex(0, 1, 3), 1);
    assert.equal(nextIndex(2, 1, 3), -1);
    assert.equal(nextIndex(-1, -1, 3), 2);
    assert.equal(nextIndex(0, -1, 3), -1);
    assert.equal(nextIndex(-1, 1, 0), -1);
});
