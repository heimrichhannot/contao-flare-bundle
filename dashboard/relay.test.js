import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createRelay } from './relay.js';

const IDS = ['contao413', 'contao53', 'contao57'];

/** All three frames reported the start page. */
function settled() {
    const relay = createRelay(IDS);
    for (const id of IDS) {
        relay.onPage(id, '/', { generation: 3 });
    }

    return relay;
}

test('testAPageReportNavigatesTheOthers', () => {
    const relay = settled();

    assert.deepEqual(relay.onPage('contao413', '/news/sandbox-news-one', { generation: 3 }), [
        { instance: 'contao53', path: '/news/sandbox-news-one' },
        { instance: 'contao57', path: '/news/sandbox-news-one' },
    ]);
    assert.equal(relay.current(), '/news/sandbox-news-one');
});

test('testTheFirstReportCorrectsNobody', () => {
    const relay = createRelay(IDS);

    assert.deepEqual(relay.onPage('contao53', '/'), []);
    assert.equal(relay.current(), '/');
});

test('testARelayedNavigationDoesNotEcho', () => {
    const relay = settled();
    relay.onPage('contao413', '/news/a');

    assert.deepEqual(relay.onPage('contao53', '/news/a'), []);
    assert.deepEqual(relay.onPage('contao57', '/news/a'), []);
    // Reloading a frame reports the same page again.
    assert.deepEqual(relay.onPage('contao57', '/news/a'), []);

    // The same path is a real navigation again once the user left it.
    assert.equal(relay.onPage('contao57', '/events').length, 2);
    assert.equal(relay.onPage('contao57', '/news/a').length, 2);
});

test('testARedirectedFrameDoesNotDriveTheOthers', () => {
    const relay = settled();
    relay.onPage('contao413', '/news/a');

    // contao53 redirects to a trailing slash: it learns nothing new for the others.
    assert.deepEqual(relay.onPage('contao53', '/news/a/'), []);
    assert.equal(relay.current(), '/news/a');
    assert.deepEqual(relay.onPage('contao57', '/news/a'), []);
    // Its reload reports the redirect again.
    assert.deepEqual(relay.onPage('contao53', '/news/a/'), []);

    // A navigation from the redirected frame is still the user's.
    assert.deepEqual(relay.onPage('contao53', '/events'), [
        { instance: 'contao413', path: '/events' },
        { instance: 'contao57', path: '/events' },
    ]);
});

test('testScrollIsRelayedButNotEchoed', () => {
    const relay = settled();

    assert.deepEqual(relay.onScroll('contao413', 0.5), [
        { instance: 'contao53', ratio: 0.5 },
        { instance: 'contao57', ratio: 0.5 },
    ]);
    assert.deepEqual(relay.onScroll('contao53', 0.5), []);
    assert.deepEqual(relay.onScroll('contao57', 0.5), []);
    assert.equal(relay.onScroll('contao57', 0.9).length, 2);
});

test('testAStaleGenerationIsFlagged', () => {
    const relay = createRelay(IDS);
    relay.onPage('contao413', '/', { generation: 4 });
    relay.onPage('contao53', '/', { generation: 3 });
    relay.onPage('contao57', '/', { generation: 4 });

    assert.deepEqual(relay.status(4), { contao413: 'ok', contao53: 'stale', contao57: 'ok' });
    // Without the lead's generation the highest reported one counts.
    assert.deepEqual(relay.status(), { contao413: 'ok', contao53: 'stale', contao57: 'ok' });
});

test('testAnErrorIsFlagged', () => {
    const relay = createRelay(IDS);
    relay.onPage('contao413', '/', { generation: 4, warnings: 2 });
    relay.onPage('contao53', '/', { generation: 3, error: 'unconvertible value in tl_news.id=2' });
    relay.onPage('contao57', '/', { generation: 4 });

    // The error wins over the stale generation it causes.
    assert.deepEqual(relay.status(4), { contao413: 'warnings', contao53: 'error', contao57: 'ok' });
});

test('testWarningsAreShown', () => {
    const relay = createRelay(IDS);
    relay.onPage('contao413', '/', { generation: 4, warnings: 2, status: 200 });

    assert.deepEqual(relay.status(4), { contao413: 'warnings' });
    assert.deepEqual(relay.info('contao413'), { generation: 4, error: '', warnings: 2, status: 200 });
});

test('testAFrameWithoutAReportHasNoStatus', () => {
    const relay = createRelay(IDS);
    relay.onPage('contao413', '/', { generation: 4 });
    relay.onPage('contao53', '/', { generation: 4 });
    relay.reset('contao53');

    assert.deepEqual(relay.status(4), { contao413: 'ok' });
    assert.equal(relay.info('contao53'), null);
});

test('testTheAddressFieldNavigatesEveryFrame', () => {
    const relay = settled();

    assert.equal(relay.navigateAll('/events').length, 3);
    assert.equal(relay.current(), '/events');
    for (const id of IDS) {
        assert.deepEqual(relay.onPage(id, '/events'), []);
    }
});

test('testAReloadedFrameIsExpectedAtItsPathAndItsRedirectDrivesNobody', () => {
    const relay = settled();
    relay.onPage('contao413', '/news/a');
    relay.onPage('contao53', '/news/a');
    relay.onPage('contao57', '/news/a');

    relay.reset('contao53');
    relay.expect('contao53', '/news/a');

    assert.deepEqual(relay.onPage('contao53', '/news/a/'), []);
    assert.equal(relay.current(), '/news/a');
});

test('testTheFirstReportAfterAnExpectationSetsCurrent', () => {
    const relay = createRelay(IDS);
    for (const id of IDS) {
        relay.reset(id);
        relay.expect(id, '/');
    }
    for (const id of IDS) {
        assert.deepEqual(relay.onPage(id, '/'), []);
    }

    assert.equal(relay.onPage('contao413', '/news').length, 2);
});

test('testAnUnansweredNavigationDoesNotSwallowTheNextOwnReport', () => {
    let time = 0;
    const relay = createRelay(IDS, { now: () => time, pendingTtl: 5000 });
    for (const id of IDS) {
        relay.onPage(id, '/');
    }
    relay.onPage('contao413', '/news/a');
    // contao53 never answers (a page without the script, or a lost message).
    relay.onPage('contao57', '/news/a');

    time = 6000;
    assert.equal(relay.pending('contao53'), null);
    assert.deepEqual(relay.onPage('contao53', '/events'), [
        { instance: 'contao413', path: '/events' },
        { instance: 'contao57', path: '/events' },
    ]);
});

test('testTheStatusCodeIsKeptInTheInfo', () => {
    const relay = createRelay(IDS);
    relay.onPage('contao413', '/news', { generation: 1, status: 500 });

    assert.equal(relay.info('contao413').status, 500);
    assert.deepEqual(relay.status(1), { contao413: 'ok' });
});

test('testAFrameWithANavigationInFlightIsReloadedNotMessaged', () => {
    const relay = settled();
    relay.onPage('contao413', '/news/a');
    relay.onPage('contao57', '/news/a');
    // contao53 has not answered yet when the user goes on in contao57.

    assert.deepEqual(relay.onPage('contao57', '/events'), [
        { instance: 'contao413', path: '/events' },
        { instance: 'contao53', path: '/events', reload: true },
    ]);
});
