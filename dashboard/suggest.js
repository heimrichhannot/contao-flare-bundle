// The address field's suggestion logic, free of DOM so `node --test` can run it: the list pages of the lead's
// `/_sandbox/list-pages`, filtered by what is typed, and the keyboard highlight.

const isObject = (value) => null !== value && 'object' === typeof value && !Array.isArray(value);

/**
 * The `pages` of the endpoint's answer.
 *
 * @param {unknown} data the decoded JSON
 * @returns {{title: string, path: string, lists: {title: string, typeLabel: string, missing: boolean}[]}[]}
 * @throws {TypeError} for anything that is not the endpoint's shape
 */
export function parsePages(data) {
    if (!isObject(data) || !Array.isArray(data.pages)) {
        throw new TypeError('Expected {"pages": [...]}.');
    }

    for (const page of data.pages) {
        if (
            !isObject(page)
            || 'string' !== typeof page.title
            || 'string' !== typeof page.path
            || !Array.isArray(page.lists)
            || !page.lists.every(isObject)
        ) {
            throw new TypeError('Expected pages with a string title and path and a list of lists.');
        }
    }

    return data.pages;
}

const normalize = (text) => String(text ?? '').trim().toLowerCase();

/**
 * The type label adds something unless the list is missing, the label is empty or it repeats the title (trimmed,
 * case-insensitive); the same rule as the bundle's `ListRef::showsTypeLabel()`.
 */
export function showsTypeLabel(list) {
    const label = normalize(list.typeLabel);

    return !list.missing && '' !== label && label !== normalize(list.title);
}

/**
 * The pages whose title, path, or a list's title or type label contains the query (trimmed, case-insensitive), in
 * their order; all of them for an empty query.
 */
export function filterPages(pages, query) {
    const needle = normalize(query);

    if ('' === needle) {
        return pages;
    }

    const contains = (text) => normalize(text).includes(needle);

    return pages.filter(
        (page) => contains(page.title)
            || contains(page.path)
            || page.lists.some((list) => contains(list.title) || contains(list.typeLabel)),
    );
}

/**
 * The highlighted option after an arrow key: -1 is none (the field itself). Down from none goes to the first, up
 * from none to the last; past either end goes back to none.
 */
export function nextIndex(current, delta, count) {
    if (count <= 0) {
        return -1;
    }

    if (-1 === current) {
        return delta > 0 ? 0 : count - 1;
    }

    const next = current + delta;

    return next < 0 || next >= count ? -1 : next;
}
