// The path field shows paths decoded (`/news?fl1[q]=two`, not `/news?fl1%5Bq%5D=two`), free of DOM so `node --test`
// can run it. Escapes whose character would change the URL's meaning stay: `%26` (&), `%3D` (=), `%2B` (+), `%23` (#),
// `%3F` (?), `%2F` (/), `%25` (%), and spaces or control characters. Broken escapes stay as they are.

const KEEP_ESCAPED = new Set(['&', '=', '+', '#', '?', '/', '%']);

const keepsEscape = (char) => KEEP_ESCAPED.has(char) || char.charCodeAt(0) <= 0x20 || char.charCodeAt(0) === 0x7f;

/** The path as the field shows it. */
export function displayPath(path) {
    return path.replace(/(?:%[0-9A-Fa-f]{2})+/g, (run) => {
        let decoded;
        try {
            decoded = decodeURIComponent(run);
        } catch {
            return run;
        }

        return Array.from(decoded, (char) => (keepsEscape(char) ? encodeURIComponent(char) : char)).join('');
    });
}

/**
 * The path to navigate to for what the field holds: the frames' own (encoded) path when the field still shows it,
 * else the typed text (the browser encodes it when navigating).
 *
 * @param {string} typed the field's trimmed value
 * @param {string|null} current the path the previews show, as they reported it
 */
export function pathToNavigate(typed, current) {
    return current !== null && typed === displayPath(current) ? current : typed;
}
