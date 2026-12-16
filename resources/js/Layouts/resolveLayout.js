import AppLayout from './AppLayout.vue';

// The default layout for an Inertia page name (Story 1.15). Every authenticated page renders
// inside the persistent app shell; Auth/ pages (the login screen) are the only ones outside it,
// because there is no session to show a shell for. The error page (App\Http\ErrorPage) stands outside it too: a 404 for an
// unknown address never reaches the session.
export function resolveLayout(name) {
    return name.startsWith('Auth/') || name === 'Error' ? null : AppLayout;
}
