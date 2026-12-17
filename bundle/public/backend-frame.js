// Loaded into every backend page by FrameScriptListener. Does nothing outside the dashboard's backend frame: it reports
// each page to the dashboard (which keeps the frame's history for its back and forward buttons, see
// dashboard/frame-history.js), follows the dashboard's commands (navigate: back, forward, home; reload) and answers
// its ping after every load event.
//
// The 5.x backend navigates with Turbo Drive, which runs the scripts of every new page again in the same document:
// only the first run installs the listeners.
(() => {
    if (window.parent === window || window.flareSandboxBackend) {
        return;
    }

    // The dashboard is on another origin. A same-origin parent is the backend itself (a modal's frame): stay out.
    try {
        void window.parent.location.href;
        return;
    } catch {
        // Cross-origin: the dashboard.
    }

    window.flareSandboxBackend = true;

    const script = document.currentScript;
    const instance = script.dataset.instance;
    const origin = script.dataset.dashboardOrigin;

    const report = () => window.parent.postMessage({
        type: 'flare-sandbox:backend',
        instance,
        path: location.pathname + location.search + location.hash,
    }, origin);

    report();
    // Turbo Drive visits (and the initial load, again: the dashboard ignores a repeated path).
    document.addEventListener('turbo:load', report);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            report();
        }
    });

    window.addEventListener('message', (event) => {
        if (event.origin !== origin || event.source !== window.parent) {
            return;
        }

        const message = event.data;
        if (message?.type === 'flare-sandbox:ping') {
            // The dashboard asks after every load event: a page without this script stays silent.
            window.parent.postMessage({ type: 'flare-sandbox:pong', instance }, origin);
            return;
        }

        if (message?.type === 'flare-sandbox:reload') {
            location.reload();
            return;
        }

        if (message?.type !== 'flare-sandbox:navigate' || typeof message.path !== 'string'
            || !message.path.startsWith('/')) {
            return;
        }

        if (typeof window.Turbo?.visit === 'function') {
            window.Turbo.visit(message.path, { action: message.replace ? 'replace' : 'advance' });
        } else if (message.replace) {
            location.replace(message.path);
        } else {
            location.assign(message.path);
        }
    });
})();
