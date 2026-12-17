import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createBackendHistory } from './backend-history.js';

test('testANewHistoryCannotGoBack', () => {
    const history = createBackendHistory();
    history.onPage('/contao');

    assert.equal(history.canGoBack(), false);
    assert.equal(history.back(), null);
});

test('testBackReturnsThePreviousPagesInTurn', () => {
    const history = createBackendHistory();
    for (const path of ['/contao', '/contao?do=news', '/contao?do=news&table=tl_news&id=1']) {
        history.onPage(path);
    }

    assert.equal(history.back(), '/contao?do=news');
    history.onPage('/contao?do=news');
    assert.equal(history.back(), '/contao');
    history.onPage('/contao');
    assert.equal(history.canGoBack(), false);
});

test('testARepeatedReportIsOnePage', () => {
    const history = createBackendHistory();
    history.onPage('/contao');
    history.onPage('/contao');
    history.onPage('/contao?do=news');
    history.onPage('/contao?do=news');

    assert.equal(history.back(), '/contao');
    history.onPage('/contao');
    assert.equal(history.canGoBack(), false);
});

test('testABackTargetThatRedirectsIsReplacedNotAdded', () => {
    const history = createBackendHistory();
    for (const path of ['/contao', '/contao?do=news&act=edit&id=1', '/contao?do=flare']) {
        history.onPage(path);
    }

    assert.equal(history.back(), '/contao?do=news&act=edit&id=1');
    history.onPage('/contao?do=news');

    assert.equal(history.back(), '/contao');
});

test('testHomeIsANewPageThatBackLeaves', () => {
    const history = createBackendHistory();
    history.onPage('/contao?do=news');
    history.onPage('/contao');

    assert.equal(history.back(), '/contao?do=news');
});

test('testForwardReturnsThePagesLeftByBack', () => {
    const history = createBackendHistory();
    for (const path of ['/contao', '/contao?do=news', '/contao?do=flare']) {
        history.onPage(path);
    }
    assert.equal(history.canGoForward(), false);

    history.back();
    history.onPage('/contao?do=news');
    history.back();
    history.onPage('/contao');

    assert.equal(history.forward(), '/contao?do=news');
    history.onPage('/contao?do=news');
    assert.equal(history.forward(), '/contao?do=flare');
    history.onPage('/contao?do=flare');
    assert.equal(history.canGoForward(), false);
    assert.equal(history.forward(), null);
});

test('testANewPageDropsThePagesAhead', () => {
    const history = createBackendHistory();
    for (const path of ['/contao', '/contao?do=news', '/contao?do=flare']) {
        history.onPage(path);
    }

    history.back();
    history.onPage('/contao?do=news');
    history.onPage('/contao?do=calendar');

    assert.equal(history.canGoForward(), false);
    assert.equal(history.back(), '/contao?do=news');
});

test('testCurrentIsThePageTheFrameIsOn', () => {
    const history = createBackendHistory();
    assert.equal(history.current(), null);

    history.onPage('/contao');
    history.onPage('/contao?do=news');
    assert.equal(history.current(), '/contao?do=news');

    history.back();
    history.onPage('/contao');
    assert.equal(history.current(), '/contao');
});
