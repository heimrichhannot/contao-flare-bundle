/**
 * The backend frame's own history, for the dashboard's back button. The dashboard cannot read the history of a frame on
 * another origin, and history.back() would step through the whole tab's history, the previews' navigations included.
 * So the frame reports every page (bundle/public/backend-frame.js) and the dashboard keeps the list itself.
 */
export function createBackendHistory() {
    const pages = [];
    let goingBack = false;

    return {
        /** A page the frame reported. The page a back navigation lands on replaces the target (it may redirect). */
        onPage(path) {
            if (goingBack && pages.length > 0) {
                goingBack = false;
                pages[pages.length - 1] = path;
                return;
            }

            if (pages[pages.length - 1] !== path) {
                pages.push(path);
            }
        },

        /** The path to go back to, or null if there is none. */
        back() {
            if (pages.length < 2) {
                return null;
            }

            pages.pop();
            goingBack = true;

            return pages[pages.length - 1];
        },

        canGoBack() {
            return pages.length > 1;
        },
    };
}
