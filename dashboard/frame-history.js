/**
 * A history of paths for the dashboard's back and forward buttons: one for the backend frame, one for the previews'
 * shared path. The dashboard cannot read the history of a frame on another origin, and history.back() would step
 * through the whole tab's history, every frame's navigations mixed. So the frames report every page
 * (bundle/public/backend-frame.js, frame.js) and the dashboard keeps the lists itself.
 */
export function createFrameHistory() {
    const pages = [];
    let index = -1;
    let stepping = false;

    return {
        /**
         * A page the frame reported. The page a back or forward step lands on replaces its target (it may redirect);
         * any other new page drops the pages ahead, as in a browser.
         */
        onPage(path) {
            if (stepping && index >= 0) {
                stepping = false;
                pages[index] = path;
                return;
            }

            if (pages[index] === path) {
                return;
            }

            pages.splice(index + 1);
            pages.push(path);
            index = pages.length - 1;
        },

        /** The path to go back to, or null if there is none. */
        back() {
            if (index < 1) {
                return null;
            }

            index -= 1;
            stepping = true;

            return pages[index];
        },

        /** The path to go forward to, or null if there is none. */
        forward() {
            if (index >= pages.length - 1) {
                return null;
            }

            index += 1;
            stepping = true;

            return pages[index];
        },

        canGoBack() {
            return index > 0;
        },

        canGoForward() {
            return index < pages.length - 1;
        },

        /** The page the frame is on, or null before its first report. */
        current() {
            return pages[index] ?? null;
        },
    };
}
