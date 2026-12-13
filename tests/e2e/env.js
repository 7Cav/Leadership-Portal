import { fileURLToPath } from 'node:url';

// The environment the browser tests' Laravel server runs in (Story 5.8): APP_ENV=e2e, which is the
// only environment that registers the test sign-in route, against a throwaway SQLite file that
// global-setup migrates and seeds fresh on every run. Real env vars win over .env, so a developer's
// local MySQL is never touched.
export const E2E_DATABASE = fileURLToPath(new URL('../../database/e2e.sqlite', import.meta.url));

export const E2E_ENV = {
    APP_ENV: 'e2e',
    DB_CONNECTION: 'sqlite',
    // Blanked because config/database.php's sqlite connection reads `url` from DB_URL ahead of
    // `database`: a DB_URL in a developer's .env or shell would otherwise point global-setup's
    // `migrate:fresh --force` at that database and wipe it.
    DB_URL: '',
    DB_DATABASE: E2E_DATABASE,
    SESSION_DRIVER: 'file',
    CACHE_STORE: 'array',
    QUEUE_CONNECTION: 'sync',
    // Telemetry is set up but its server refuses connections at once, so a capture retry fails fast and
    // visibly (Story 7.9). The key is a placeholder, never a real credential.
    CRCON_BASE_URL: 'http://127.0.0.1:9',
    CRCON_API_KEY: 'e2e-placeholder',
    // The docs (#410) are on, and read from a fixed set of test guides so editing a real guide never breaks a spec.
    SIGN_IN_REQUIRES_ROLE: 'false',
    DOCS_ENABLED: 'true',
    // DCS and LOR filing (#381) is off in production until the regiment decides; the specs cover it switched on.
    COUNSELING_ENABLED: 'true',
    DOCS_PATH: fileURLToPath(new URL('../Fixtures/docs', import.meta.url)),
    // The content security policy is enforced, so a source it leaves out breaks the page here (#485).
    CSP_REPORT_ONLY: 'false',
};
