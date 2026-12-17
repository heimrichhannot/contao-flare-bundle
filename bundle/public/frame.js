// Loaded into every frontend page by FrameScriptListener. Does nothing outside the dashboard's frames: it reports the
// page and scroll position to the dashboard (parent window) and follows its navigate and scroll commands.
(() => {
    if (window.parent === window) {
        return;
    }

    const script = document.currentScript;
    const instance = script.dataset.instance;
    const origin = script.dataset.dashboardOrigin;
    const THROTTLE_MS = 100;
    const TOLERANCE = 0.005;

    const send = (message) => window.parent.postMessage({ ...message, instance }, origin);
    const ratio = () => {
        const range = document.documentElement.scrollHeight - window.innerHeight;

        return range > 0 ? window.scrollY / range : 0;
    };

    const reportPage = () => send({
        type: 'flare-sandbox:page',
        path: location.pathname + location.search + location.hash,
        generation: Number(script.dataset.generation),
        error: script.dataset.error,
        warnings: Number(script.dataset.warnings),
        status: Number(script.dataset.status),
        title: document.title,
    });

    reportPage();
    // A same-document hash navigation and a back/forward restore (bfcache) are navigations, too.
    window.addEventListener('hashchange', reportPage);
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            reportPage();
        }
    });

    // A scroll the dashboard asked for is not reported back (the dashboard guards against the echo, too).
    let applied = null;
    let last = 0;
    let timer = null;

    const report = () => {
        timer = null;
        last = Date.now();
        const value = ratio();

        if (applied !== null && Math.abs(applied - value) <= TOLERANCE) {
            applied = null;
            return;
        }

        applied = null;
        send({ type: 'flare-sandbox:scroll', ratio: value });
    };

    window.addEventListener('scroll', () => {
        if (timer !== null) {
            return;
        }

        timer = setTimeout(report, Math.max(0, THROTTLE_MS - (Date.now() - last)));
    }, { passive: true });

    window.addEventListener('message', (event) => {
        if (event.origin !== origin || event.source !== window.parent) {
            return;
        }

        const message = event.data;
        if (!message || typeof message !== 'object') {
            return;
        }

        if (message.type === 'flare-sandbox:ping') {
            // The dashboard asks after every load event: a page without this script stays silent ("no report").
            send({ type: 'flare-sandbox:pong' });
        } else if (message.type === 'flare-sandbox:navigate' && typeof message.path === 'string') {
            location.assign(message.path);
        } else if (message.type === 'flare-sandbox:scroll' && typeof message.ratio === 'number') {
            const range = document.documentElement.scrollHeight - window.innerHeight;
            applied = message.ratio;
            // Instant: a smooth-scrolling page would report (and relay) every intermediate position.
            window.scrollTo({ left: window.scrollX, top: message.ratio * Math.max(0, range), behavior: 'instant' });
        }
    });
})();
