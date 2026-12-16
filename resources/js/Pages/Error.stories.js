import ErrorPage from './Error.vue';

// The portal's own error page (13DEC26), on the sign-in page's ground: what a page opened directly shows when it ends in
// an error.
export default {
    title: 'Pages/Error',
    component: ErrorPage,
    parameters: { layout: 'fullscreen' },
};

export const NotFound = { name: '404 · not found', args: { status: 404 } };
export const Forbidden = { name: '403 · no access', args: { status: 403 } };
export const Expired = { name: '419 · session expired', args: { status: 419 } };
export const ServerError = { name: '500 · server error', args: { status: 500, reference: 'K7Q2M9XA' } };
export const Maintenance = { name: '503 · being updated', args: { status: 503 } };
