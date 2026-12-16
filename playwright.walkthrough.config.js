import { defineConfig } from '@playwright/test';
import base from './playwright.config.js';

// The video walkthrough on docs home (#890), filmed by tests/walkthrough. Not a test suite: one long recording on the
// browser tests' server and data, run by hand when a screen it shows changes. See tests/walkthrough/README.md.
const reuse = !!process.env.WALKTHROUGH_REUSE_SERVER;

export default defineConfig({
    ...base,
    testDir: './tests/walkthrough',
    testMatch: /\.walkthrough\.js$/,
    projects: undefined,
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 15 * 60_000,
    reporter: 'list',
    // WALKTHROUGH_REUSE_SERVER=1 films a browser-test server already running on :8010, seeded the same way.
    globalSetup: reuse ? undefined : './tests/walkthrough/global-setup.js',
    webServer: reuse ? undefined : base.webServer,
    use: {
        ...base.use,
        trace: 'off',
        // A browser of your own, when Playwright's is not installed: WALKTHROUGH_CHROMIUM=/path/to/chrome.
        launchOptions: process.env.WALKTHROUGH_CHROMIUM ? { executablePath: process.env.WALKTHROUGH_CHROMIUM } : {},
    },
});
