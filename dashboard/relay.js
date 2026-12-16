// The dashboard's navigation and status logic, free of DOM and messaging so `node --test` can run it.
//
// Frames report their page and scroll; the relay decides who is told to follow. The rule against echo loops: the
// relay holds `current`, the path every preview should show. A report that equals `current`, or the navigation last
// sent to that frame, is the answer to our own command and produces nothing. A report from a frame that was sent a
// navigation but shows another path is a redirect result: the frame's expectation is updated, the others stay. Any
// other report is the user navigating in a frame: it becomes `current` and the frames that differ are told.

const SCROLL_TOLERANCE = 0.005;
// A navigation that got no answer for this long (the page never reported) no longer swallows the frame's next report.
const PENDING_TTL_MS = 5000;

/**
 * @param {string[]} instances the instance ids, e.g. ['contao413', 'contao53', 'contao57']
 * @param {{now?: () => number, pendingTtl?: number}} [options]
 */
export function createRelay(instances, { now = Date.now, pendingTtl = PENDING_TTL_MS } = {}) {
    let current = null;
    // Per instance: the last reported path, the navigation sent and not yet answered, the path this frame's redirect
    // of `current` ended at, the scroll ratio sent and not yet answered, the last page report's details.
    const reported = {};
    const sent = {};
    const sentAt = {};
    const redirected = {};
    const scrollSent = {};
    const details = {};

    for (const id of instances) {
        reported[id] = null;
        sent[id] = null;
        sentAt[id] = 0;
        redirected[id] = null;
        scrollSent[id] = null;
        details[id] = null;
    }

    /** The navigation sent to a frame and not answered yet; null when none or when it went unanswered too long. */
    function pending(id) {
        if (sent[id] !== null && now() - sentAt[id] > pendingTtl) {
            sent[id] = null;
        }

        return sent[id];
    }

    function expect(id, path) {
        sent[id] = path;
        sentAt[id] = now();
    }

    function drive(path, except) {
        current = path;
        for (const id of instances) {
            redirected[id] = null;
        }

        const navigations = [];
        for (const id of instances) {
            // Where the frame is or is going: an unanswered navigation counts as already there.
            if (id !== except && (pending(id) ?? reported[id]) !== path) {
                // A frame with a navigation in flight has no script yet to receive a message: reload it instead.
                const reload = pending(id) !== null;
                expect(id, path);
                navigations.push(reload ? { instance: id, path, reload } : { instance: id, path });
            }
        }

        return navigations;
    }

    return {
        /** The path every preview should show, null before the first report. */
        current: () => current,

        /**
         * A frame reported its page.
         * @param {{generation?: number|null, error?: string, warnings?: number, status?: number}} [info]
         * @returns {{instance: string, path: string}[]} the navigations to send
         */
        onPage(instance, path, info = {}) {
            reported[instance] = path;
            details[instance] = {
                generation: info.generation ?? null,
                error: info.error ?? '',
                warnings: info.warnings ?? 0,
                status: info.status ?? 0,
            };

            if (current === null) {
                // The first report: the frames were all loaded at the same address, there is nothing to correct.
                current = path;
                sent[instance] = null;
                return [];
            }

            if (path === current) {
                sent[instance] = null;
                return [];
            }

            if (pending(instance) !== null) {
                // The answer to a navigation we sent: the path we asked for, or where the instance redirected it.
                if (path !== sent[instance]) {
                    redirected[instance] = path;
                }
                sent[instance] = null;
                return [];
            }

            if (path === redirected[instance]) {
                return [];
            }

            return drive(path, instance);
        },

        /** The address field: every frame is told, `current` changes. */
        navigateAll(path) {
            return drive(path, null);
        },

        /** The dashboard loads a frame at this path itself (not by a message): its next report answers that. */
        expect,

        /** The navigation sent to a frame and not answered yet, null when none. */
        pending,

        /** A frame was (re)loaded: it has not reported yet. Its redirect knowledge stays valid. */
        reset(instance) {
            reported[instance] = null;
            sent[instance] = null;
            scrollSent[instance] = null;
            details[instance] = null;
        },

        /** @returns {{instance: string, ratio: number}[]} */
        onScroll(instance, ratio) {
            const applied = scrollSent[instance];
            scrollSent[instance] = null;
            if (applied !== null && Math.abs(applied - ratio) <= SCROLL_TOLERANCE) {
                return [];
            }

            const scrolls = [];
            for (const id of instances) {
                if (id !== instance) {
                    scrollSent[id] = ratio;
                    scrolls.push({ instance: id, ratio });
                }
            }

            return scrolls;
        },

        /** The last page report's details of a frame, null when it has not reported since it was loaded. */
        info: (instance) => details[instance],

        /** The highest generation any frame reported, null when none did. */
        highestGeneration() {
            const generations = instances
                .map((id) => details[id]?.generation)
                .filter((generation) => typeof generation === 'number');

            return generations.length > 0 ? Math.max(...generations) : null;
        },

        /**
         * The status of every frame that reported, by precedence error, stale, warnings, ok. A frame that has not
         * reported is not in the map. Without a lead generation the highest reported one counts.
         * @returns {Object<string, 'ok'|'warnings'|'stale'|'error'>}
         */
        status(leadGeneration = null) {
            const target = leadGeneration ?? this.highestGeneration();
            const result = {};

            for (const id of instances) {
                const detail = details[id];
                if (detail === null) {
                    continue;
                }

                if (detail.error !== '') {
                    result[id] = 'error';
                } else if (target !== null && (detail.generation === null || detail.generation < target)) {
                    result[id] = 'stale';
                } else if (detail.warnings > 0) {
                    result[id] = 'warnings';
                } else {
                    result[id] = 'ok';
                }
            }

            return result;
        },
    };
}
