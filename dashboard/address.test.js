import assert from 'node:assert/strict';
import { test } from 'node:test';
import { displayPath, pathToNavigate } from './address.js';

test('testFilterBracketsAreShownDecoded', () => {
    assert.equal(displayPath('/news?fl1%5Barchive%5D=1&fl1%5Bq%5D=two'), '/news?fl1[archive]=1&fl1[q]=two');
});

test('testNonAsciiIsShownDecoded', () => {
    assert.equal(displayPath('/news?q=gr%C3%BC%C3%9Fe'), '/news?q=grüße');
});

test('testEscapesThatCarryMeaningStay', () => {
    assert.equal(
        displayPath('/a%2Fb?q=x%26y%3Dz%2B1%23%3F%25&r=a%20b'),
        '/a%2Fb?q=x%26y%3Dz%2B1%23%3F%25&r=a%20b',
    );
});

test('testLowercaseAndMixedEscapes', () => {
    assert.equal(displayPath('/x?a%5bb%5d=%26'), '/x?a[b]=%26');
});

test('testBrokenEscapesStayAsTheyAre', () => {
    assert.equal(displayPath('/x?q=%E2%82&r=100%'), '/x?q=%E2%82&r=100%');
});

test('testAnUnchangedFieldNavigatesToTheReportedPath', () => {
    const current = '/news?fl1%5Bq%5D=two';

    assert.equal(pathToNavigate('/news?fl1[q]=two', current), current);
    assert.equal(pathToNavigate('/news?fl1[q]=three', current), '/news?fl1[q]=three');
    assert.equal(pathToNavigate('/news', null), '/news');
});
