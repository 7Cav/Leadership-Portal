// A browser always says which page opened a WebSocket (#834): only the portal's own pages may open the console's, so
// another site cannot open one with a visitor's cookies. The single-use token is the main lock; this is a second one.
export function originCheck(appUrl) {
    const allowed = new URL(appUrl).origin;

    return ({ origin }) => typeof origin === 'string' && origin === allowed;
}
