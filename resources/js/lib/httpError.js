// A request the server refused or could not finish (an HTTP exception: 403, 419, 429, 5xx), as against a
// validation error, which lands on the form's own fields. `failed` names what did not happen ("The template was
// not saved"); the sentence after it says what to do.
export function httpErrorMessage(response, failed) {
    const status = response?.status;

    if (status === 403) return `${failed}. You are not allowed to do that; reload the page, or exit view as first.`;
    if (status === 419) return `${failed}. Your session expired; reload the page and try again.`;
    if (status === 429) return `${failed}. Too many requests; wait a minute and try again.`;

    return `${failed} (error ${status ?? 'unknown'}). Try again.`;
}

// The `onHttpException` option for a form submit or visit: it hands the message to `show` and returns false, so
// Inertia does not put its raw error dialog over the page.
export function onHttpException(failed, show) {
    return (response) => {
        show(httpErrorMessage(response, failed));

        return false;
    };
}

// The `onHttpException` option for starting or stopping view as or act as. The switch itself succeeded when the page it
// lands on comes back as the blocked page (the previewed or acted-as identity may not open that page, so the server
// refuses its data and sends the shell only): that page is rendered and the visit counts as done. Any other refusal is
// a failure, as with `onHttpException`.
export function onPreviewHttpException(failed, show) {
    const fail = onHttpException(failed, show);

    return (response) => (response?.data?.component === 'Blocked' ? true : fail(response));
}

// The app-wide fallback for a refused request that no form handled. A page of this app (an Inertia response) is left
// alone to render; anything else (Laravel's HTML error page) is shown as one short message instead of Inertia's
// full-screen dialog. Returns false to stop that dialog. The 403 a view-as preview gets says so plainly.
export function quietHttpException(response, show) {
    const headers = response?.headers ?? {};
    if (headers['x-inertia'] || headers['X-Inertia']) return undefined;

    show(response?.status === 403 && isPreviewRefusal(response) ? 'Read-only while viewing as someone. Exit view to make changes.' : httpErrorMessage(response, 'That did not go through'));

    return false;
}

function isPreviewRefusal(response) {
    return typeof response?.data === 'string' && response.data.includes('read-only preview');
}
