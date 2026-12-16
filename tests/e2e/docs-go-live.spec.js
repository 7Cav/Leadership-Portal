import { test, expect } from '@playwright/test';

// #419: before the docs open to the regiment, docs home, a guide and the search load with no console error, in the light
// and the dark theme, on a desktop and on a phone. Mercer.J leads a section (ReportScreenSeeder), so the leader guides
// are there. The browser suite reads the fixture guides in tests/Fixtures/docs (env.js).
const SIZES = {
    desktop: { viewport: { width: 1280, height: 800 } },
    phone: { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true },
};

for (const [size, use] of Object.entries(SIZES)) {
    for (const theme of ['light', 'dark']) {
        test.describe(`on a ${size}, ${theme} theme`, () => {
            test.use(use);

            test('docs home, a guide and the search load with no console error', async ({ page }) => {
                const errors = [];
                page.on('console', (message) => message.type() === 'error' && errors.push(message.text()));
                page.on('pageerror', (error) => errors.push(error.message));
                // The theme the shell reads before it paints (app.blade.php), as a saved choice.
                await page.addInitScript((saved) => window.localStorage.setItem('portal-theme', saved), theme);

                await page.goto('/__e2e/login/Mercer.J?to=/docs');
                await expect(page.getByTestId('docs-home')).toBeVisible();
                expect(await page.evaluate(() => document.documentElement.classList.contains('dark'))).toBe(theme === 'dark');

                await page.goto('/docs/weekly-rollcall/run-rollcall');
                await expect(page.getByTestId('guide-body')).toContainText('Why this matters.');

                // The search box tops the contents, which a phone keeps behind the Contents button.
                if (size === 'phone') await page.getByTestId('docs-contents-toggle').click();
                await page.getByTestId('docs-search-trigger').click();
                await page.getByTestId('docs-search-input').fill('rollcall');
                await expect(page.getByTestId('docs-search-results')).toContainText("Run this week's rollcall");

                expect(errors).toEqual([]);
            });
        });
    }
}
