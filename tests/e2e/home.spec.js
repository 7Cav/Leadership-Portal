import { test, expect } from '@playwright/test';

// Stories 5.9 to 5.11, read as a briefing since Story 10.15: the Home dashboard, against the shared E2E seed
// (ReportRollupSeeder): A/1-7 with two platoons and eight sections, five sent this week, two drafts, one not started.
// Hale.S commands the company; Vasquez.R leads 2/1/A/1-7, one of the drafts. Read-only.

test('a company commander reads the briefing and drills into a report', async ({ page }) => {
    await page.goto('/__e2e/login/Hale.S?to=/home');

    await expect(page.getByRole('heading', { name: 'This week', level: 1 })).toBeVisible();
    await expect(page.getByTestId('home-week')).toHaveText(/^(Sun|Mon|Tue|Wed|Thu|Fri|Sat) \d{1,2} [A-Z][a-z]{2}( \d{4})? – Fri \d{1,2} [A-Z][a-z]{2} \d{4}$/);

    // One sentence on where the week stands, naming the company: three of the eight section reports still open, and how
    // far off the deadline is.
    await expect(page.getByTestId('home-status')).toContainText("Alpha Company's report is holding: 3 of 8 section reports are still open.");
    await expect(page.getByTestId('countdown')).toHaveText(/^in (\d+ days?|\d+ hours?|under an hour)$|^Deadline passed$/);

    // The figures band: the six canonical KPIs, with history from last week's sent snapshots.
    const tiles = page.getByTestId('kpi-tiles');
    await expect(tiles.locator('[data-kpi]')).toHaveCount(6);
    await expect(tiles.locator('[data-kpi="strength"] [data-slot="figure-value"]')).toHaveText('47');
    // The two numbers are labelled apart: the rollcall figure the rates are over, and the headcount with staff (#424),
    // which is read in the strength tooltip and by a screen reader, out of the band.
    await expect(tiles.locator('[data-kpi="strength"] dt')).toHaveText('Strength');
    await expect(tiles.getByTestId('headcount')).toHaveText(/Headcount \d+, with staff/);
    // The roster's source and freshness is read with the figure, and in its tooltip. The seed has no sync run, so the
    // tooltip says the roster has not synced yet; a synced one names its source ("Roster synced from milpac").
    await expect(page.getByTestId('roster-freshness')).toHaveCount(1);
    await tiles.getByTestId('kpi-note-strength').hover();
    await expect(page.getByTestId('kpi-hint-strength').first()).toContainText(/roster/i);

    // Needs you: the three sections still holding up the chain, numbered.
    const needs = page.getByTestId('needs-you');
    await expect(needs.locator('[data-item="holding"]')).toHaveCount(3);
    await expect(needs.locator('[data-item="holding"]').first()).toContainText('2nd Section report is a draft');
    await expect(needs.locator('[data-item="holding"]').first()).toContainText('Holding up 1st Platoon');

    // The units: both platoons, each holding on its sections.
    const units = page.getByTestId('subordinate-units');
    await expect(units.getByRole('heading', { name: 'Platoons' })).toBeVisible();
    await expect(units.locator('[data-unit]')).toHaveCount(2);
    await expect(units.locator('[data-unit]').filter({ hasText: '1/A/1-7' }).first().locator('[data-status]')).toHaveText('Holding');

    // The week step by step is folded above a section; opened, a row per section, each step a link.
    const toggle = page.getByTestId('week-steps-toggle');
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await expect(page.getByTestId('step-matrix')).toBeHidden();
    await toggle.click();
    await expect(page.getByTestId('step-matrix').locator('tbody tr')).toHaveCount(8);

    await units.getByRole('link', { name: '1st Platoon, 1/A/1-7' }).click();
    await expect(page).toHaveURL(/\/reports\/\d+\/\d{4}-\d{2}-\d{2}$/);
});

test('a section leader sees only their own section, with the week open', async ({ page }) => {
    await page.goto('/__e2e/login/Vasquez.R?to=/home');

    await expect(page.getByTestId('kpi-tiles').locator('[data-kpi="strength"] [data-slot="figure-value"]')).toHaveText('8');
    await expect(page.getByTestId('home-status')).toContainText('Your report is a draft.');
    await expect(page.getByTestId('subordinate-units').getByRole('heading', { name: 'Your section' })).toBeVisible();
    await expect(page.getByTestId('subordinate-units').locator('[data-unit]')).toHaveCount(1);
    await expect(page.getByTestId('week-steps-toggle')).toHaveAttribute('aria-expanded', 'true');
    await expect(page.getByTestId('step-matrix').locator('tbody tr')).toHaveCount(1);

    await page.getByTestId('step-matrix').locator('[data-step="posted"]').click();
    // The rollcall's review step for the week; the order of the query parameters does not matter.
    await expect(page).toHaveURL((url) => /^\/rollcall\/\d+$/.test(url.pathname)
        && /^\d{4}-\d{2}-\d{2}$/.test(url.searchParams.get('week') ?? '')
        && url.searchParams.get('step') === '3');
    await expect(page.getByRole('heading', { name: 'Review and post', level: 2 })).toBeVisible();
});
