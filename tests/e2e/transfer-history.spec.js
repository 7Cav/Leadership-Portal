import { expect, test } from '@playwright/test';

// Decided 2026-10-27: after a transfer the new leadership sees the trooper's history from before the move. Against
// TransferHistorySeeder: Okafor.B leads 1/1/E/1-7; Brandt.L signed and attended 2/1/E/1-7's practices two and three
// weeks ago and moved to Okafor's section last week.

test('a section leader sees a transferred trooper\'s weeks at the old section and the move, on the trooper page', async ({ page }) => {
    await page.goto('/__e2e/login/Okafor.B?to=/roster');
    await expect(page.getByRole('heading', { level: 1, name: /1st Section/ })).toBeVisible();
    await expect(page.getByTestId('scope-line')).toContainText('active troopers');

    await page.locator('tr[data-member]').filter({ hasText: 'Brandt.L' }).getByTestId('trooper-link').click();
    await expect(page).toHaveURL(/\/troopers\/\d+$/);

    // The move is an event in the service record (10.10).
    await expect(page.getByTestId('event-transfer')).toContainText(/Moved from 2\/1\/E\/1-7 to 1\/1\/E\/1-7, \d{2}[A-Z]{3}\d{2}/);
    const panel = page.getByTestId('attendance-panel');
    // Both weeks at the old section count: two of two practices attended.
    await expect(panel.getByTestId('attendance-kpis')).toContainText('2 of 2 attended');
    const oldWeeks = panel.getByTestId('attendance-week').filter({ has: page.getByTestId('attendance-section').getByText('2/1/E/1-7', { exact: true }) });
    await expect(oldWeeks.filter({ hasText: /Attended/ })).toHaveCount(2);
    await expect(oldWeeks.filter({ hasText: 'Will attend' })).toHaveCount(2);
});
