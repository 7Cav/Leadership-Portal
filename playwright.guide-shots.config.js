import { defineConfig } from '@playwright/test';
import base from './playwright.config.js';

// The screenshots in the guides (resources/docs), taken by tests/guide-shots on the browser tests' server and made-up
// data. Not a test suite: run by hand when a screen a guide shows changes. See tests/guide-shots/README.md.
const reuse = !!process.env.GUIDE_SHOTS_REUSE_SERVER;

export default defineConfig({
    ...base,
    testDir: './tests/guide-shots',
    testMatch: /\.shots\.js$/,
    projects: undefined,
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 10 * 60_000,
    reporter: 'list',
    // GUIDE_SHOTS_REUSE_SERVER=1 uses a browser-test server already running on :8010, seeded the same way.
    globalSetup: reuse ? undefined : './tests/walkthrough/global-setup.js',
    webServer: reuse ? undefined : base.webServer,
    use: {
        ...base.use,
        trace: 'off',
        actionTimeout: 20_000,
        navigationTimeout: 30_000,
        // A browser of your own, when Playwright's is not installed: GUIDE_SHOTS_CHROMIUM=/path/to/chrome.
        launchOptions: process.env.GUIDE_SHOTS_CHROMIUM ? { executablePath: process.env.GUIDE_SHOTS_CHROMIUM } : {},
    },
});
