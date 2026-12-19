import { test, expect } from '@playwright/test';
import { openOwnRollcall } from './open-rollcall.js';

// "Mark all attended" and "Mark the rest not attended" hold their saves for the Undo window. Leaving the step or the page
// sends them at once instead of dropping them with the hold's timer, and a page left for waits for that save. Against RollcallHeldMarksSeeder: each leader's
// section has three troopers nobody has marked this week, and every test has its own section, since a saved practice
// mark cannot be cleared again.

const practiceStep = (page) => page.getByRole('button', { name: /^Step 2, Section practice/ });
const isSave = (request) => request.method() === 'POST' && /\/rollcall\/\d+$/.test(request.url());
// The next save's answer. A hold lasts 6 s, so a save that arrives within 3 s was sent by leaving, not by the timer.
const nextSave = (page, timeout = 15_000) => page.waitForResponse((response) => isSave(response.request()), { timeout });
// The Saturday that opens the running Cav week (UTC), the week the roll call above opens on.
const runningWeek = () => {
    const day = new Date();
    day.setUTCHours(0, 0, 0, 0);
    day.setUTCDate(day.getUTCDate() - ((day.getUTCDay() + 1) % 7));
    return day.toISOString().slice(0, 10);
};

async function openPractice(page, leader) {
    await openOwnRollcall(page, leader);
    await expect(page).toHaveURL(/\/rollcall\/\d+$/);
    await practiceStep(page).click();
    await expect(page).toHaveURL(/step=2/);
    await expect(practiceStep(page)).toHaveAttribute('aria-label', /3 left to mark/);
}

async function expectAllMarkedAfterReload(page) {
    await page.reload();
    await expect(practiceStep(page)).toHaveAttribute('aria-label', /All marked/);
}

test('moving to the next step saves the held marks at once and closes their Undo', async ({ page }) => {
    await openPractice(page, 'Novak.B');

    await page.getByTestId('mark-rest-missed').click();
    await expect(page.getByText('Marked 3 as not attended')).toBeVisible();
    const save = nextSave(page, 3_000);
    await page.getByRole('button', { name: /^Step 3,/ }).click();

    const response = await save;
    expect(response.status()).toBe(200);
    expect(response.request().postDataJSON().marks).toHaveLength(3);
    await expect(page.getByText('Marked 3 as not attended')).toBeHidden();
    await expectAllMarkedAfterReload(page);
});

test('held marks survive the next step and then browser Back', async ({ page }) => {
    const saves = [];
    page.on('request', (request) => isSave(request) && saves.push(request));
    await openPractice(page, 'Quinn.A');

    await page.getByTestId('mark-all-present').click();
    const save = nextSave(page);
    await page.getByRole('button', { name: /^Step 3,/ }).click();
    await expect(page).toHaveURL(/step=3/);
    await page.goBack();
    await expect(page).toHaveURL(/step=2/);

    expect((await save).status()).toBe(200);
    // The step rebuilt from history reads the marks again instead of showing them as never made.
    await expect(practiceStep(page)).toHaveAttribute('aria-label', /All marked/);
    await expect(page.getByTestId('mark-all-present')).toHaveCount(0);
    // Nothing is left to send once the hold would have run out.
    await page.waitForTimeout(7_000);
    expect(saves).toHaveLength(1);
    await expectAllMarkedAfterReload(page);
});

test('leaving for another week saves the held marks once the leader agrees to leave', async ({ page }) => {
    await openPractice(page, 'Ortiz.C');

    await page.getByTestId('mark-all-present').click();
    const asked = page.waitForEvent('dialog');
    const save = nextSave(page);
    page.once('dialog', (dialog) => dialog.accept());
    // The week arrows sit in the head's More menu (Story 10.12 story match).
    await page.getByTestId('rollcall-more').click();
    await page.getByTestId('previous-week').click();

    expect((await asked).message()).toBe('Some roll call changes are not saved yet. Leave anyway?');
    expect((await save).status()).toBe(200);
    await expect(page).toHaveURL(/week=/);
    await page.goto(new URL(page.url()).pathname + '?step=2');
    await expect(practiceStep(page)).toHaveAttribute('aria-label', /All marked/);
});

test('leaving for Reports during the Undo window shows the marks on the report', async ({ page }) => {
    await openPractice(page, 'Rossi.E');

    await page.getByTestId('mark-all-present').click();
    // The report is not asked for until the held marks are saved, so it never reads them as unmarked.
    const order = [];
    page.on('response', (response) => isSave(response.request()) && order.push('saved'));
    page.on('request', (request) => request.method() === 'GET' && new URL(request.url()).pathname === '/reports' && order.push('report'));
    const save = nextSave(page);
    page.once('dialog', (dialog) => dialog.accept());
    await page.getByRole('link', { name: 'Reports', exact: true }).first().click();

    const saved = await save;
    expect(saved.status()).toBe(200);
    expect(saved.request().postDataJSON().marks).toHaveLength(3);
    await expect(page).toHaveURL(/\/reports\/\d+\/\d{4}-\d{2}-\d{2}$/);
    // On a Saturday, until 2359Z, Reports opens last week's report, which is still due; the marks are on this week's.
    if (!page.url().endsWith(runningWeek())) {
        await page.goto(page.url().replace(/\d{4}-\d{2}-\d{2}$/, runningWeek()));
    }
    const practice = page.getByTestId('checklist').locator('[data-check="practice"]');
    await expect(practice).toHaveAttribute('data-done', '');
    await expect(practice).toContainText('3/3');
    await expect(page.getByTestId('no-attendance')).toHaveCount(0);
    expect(order.slice(0, 2)).toEqual(['saved', 'report']);
});

test('closing the tab right after "Mark all attended" still saves the marks', async ({ context }) => {
    const page = await context.newPage();
    await openPractice(page, 'Patel.D');
    const url = new URL(page.url()).pathname;

    await page.getByTestId('mark-all-present').click();
    page.on('dialog', (dialog) => dialog.accept());
    await page.close({ runBeforeUnload: true });
    await expect.poll(() => page.isClosed()).toBe(true);

    const again = await context.newPage();
    await expect(async () => {
        await again.goto(`${url}?step=2`);
        await expect(practiceStep(again)).toHaveAttribute('aria-label', /All marked/, { timeout: 1_000 });
    }).toPass({ timeout: 15_000 });
});
