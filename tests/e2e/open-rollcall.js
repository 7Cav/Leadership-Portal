import { expect } from '@playwright/test';

// Signs `leader` in and opens their own section's roll call. The bare /rollcall is the week list for everyone
// (Story 10.12), so this picks the row the leader leads (or the only one) and opens its bare URL, as the old landing
// redirect did: a row's link names the week while a report is still due, and these tests want the running week.
export async function openOwnRollcall(page, leader) {
    await page.goto(`/__e2e/login/${leader}?to=/rollcall`);
    const rows = page.getByTestId('week-list').locator('a[data-section]');
    await expect(rows.first()).toBeVisible();
    const own = rows.filter({ hasText: leader });
    const href = await ((await own.count()) ? own.first() : rows.first()).getAttribute('href');
    await page.goto(href.split('?')[0]);
}
