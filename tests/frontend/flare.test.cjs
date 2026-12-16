const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { test } = require('node:test');
const vm = require('node:vm');

const script = readFileSync(require.resolve('../../public/frontend/flare.js'), 'utf8');

function navigate(event, pageParam, hiddenFields = {}) {
    const listeners = {};
    const form = {
        action: 'https://example.org/list?fl4_page=3&other_page=4&fl4%5Bq%5D=old&tag=a&tag=b',
        method: 'get',
        name: 'fl4',
        dataset: { flarePageParam: pageParam },
        querySelectorAll: () => [],
        addEventListener: (type, handler) => { listeners[type] = handler; },
    };
    const window = { location: {} };
    const document = {
        readyState: 'complete',
        querySelectorAll: selector => selector.includes('keep-query') ? [form] : [],
    };
    const FormData = class extends URLSearchParams {
        constructor() { super({ 'fl4[q]': 'new', ...hiddenFields }); }
    };

    vm.runInNewContext(script, { document, window, URL, FormData });
    listeners[event]({ preventDefault() {} });

    return new URL(window.location.href).searchParams;
}

test('hidden form fields cannot restore a stale page on submit', () => {
    assert.equal(navigate('submit', undefined, { fl4_page: '3' }).has('fl4_page'), false);
    assert.equal(navigate('submit', 'other_page', { other_page: '4' }).has('other_page'), false);
});

for (const event of ['submit', 'reset']) {
    test(event + ' goes to page one and preserves unrelated parameters', () => {
        const params = navigate(event);
        assert.equal(params.has('fl4_page'), false);
        assert.equal(params.get('other_page'), '4');
        assert.deepEqual(params.getAll('tag'), ['a', 'b']);
        assert.deepEqual(params.getAll('fl4[q]'), event === 'submit' ? ['new'] : []);
    });

    test(event + ' respects an explicit page parameter', () => {
        const params = navigate(event, 'other_page');
        assert.equal(params.has('other_page'), false);
        assert.equal(params.get('fl4_page'), '3');
    });
}
