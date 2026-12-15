import { expect, test } from '@playwright/test';
import { freshSection } from './fresh-section.js';
import { openOwnRollcall } from './open-rollcall.js';

// The B/2-7 and C/ACD test feedback (06DEC26): next week's roll call posted early, the {{nickname}} and {{milpac_url}}
// template codes, a forum [XTABLE] pasted into a template, and long typed text that wraps instead of running off the page.
// Against the shared seed (Database\Seeders\ReportRollupSeeder): Vasquez.R leads 2/1/A/1-7 and Pike.S is an Admin. Only
// reads, or edits left unsaved, so it runs beside the specs that change the same section and template.

// The template preview fills from the made-up sample section, whose values are the legend's examples.
async function sample(page) {
    await page.getByTestId('template-preview-with').click();
    await page.getByRole('option', { name: 'Sample section' }).click();
}

test('a section leader opens next week and can post its roll call, with signatures and practice shut until it starts', async ({ page }) => {
    await openOwnRollcall(page, 'Vasquez.R');
    await expect(page).toHaveURL(/\/rollcall\/\d+$/);

    // The week arrows sit in the head's More menu (Story 10.12 story match).
    await page.getByTestId('rollcall-more').click();
    await page.getByTestId('next-week').click();
    await expect(page).toHaveURL(/week=\d{4}-\d{2}-\d{2}/);
    // The seed sets no game on any unit, so the section's setup notice (RC-101) comes first and this one folds under it.
    await expect(page.getByTestId('setup-gap')).toHaveAttribute('data-code', 'RC-101');
    await page.getByTestId('notice-stack-more').click();
    await expect(page.getByTestId('upcoming-week-notice')).toContainText('post its roll call now');

    // The browser tests run the three-step flow: next week opens on Review and post, the other two wait for the week.
    await expect(page.getByRole('button', { name: /^Step 3, Review and post/ })).toHaveAttribute('aria-current', 'step');
    await expect(page.getByRole('button', { name: /^Step 1, Signatures/ })).toBeDisabled();
    await expect(page.getByRole('button', { name: /^Step 1, Signatures/ })).toHaveAttribute('title', 'Opens when the week starts');
    await expect(page.getByTestId('forum-bbcode')).toContainText('2/1/A/1-7');
    await expect(page.getByTestId('mark-posted')).toBeVisible();
    await expect(page.getByTestId('confirm-practice')).toHaveCount(0);
    await expect(page.getByTestId('review-blockers')).toHaveCount(0);

    // A week after next is not open: the page goes back to the weeks it can show.
    const url = new URL(page.url());
    const next = new Date(`${url.searchParams.get('week')}T00:00:00Z`);
    next.setUTCDate(next.getUTCDate() + 7);
    await page.goto(`${url.pathname}?week=${next.toISOString().slice(0, 10)}`);
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    expect(new URL(page.url()).searchParams.get('week')).not.toBe(next.toISOString().slice(0, 10));
});

test('the nickname, name link and milpac address codes fill in, in the sample and from a real section', async ({ page }) => {
    await page.goto('/__e2e/login/Pike.S?to=/settings/templates');
    await page.getByTestId('template-mode-source').click();
    await sample(page);
    await page
        .getByTestId('template-body')
        .fill('[b]{{unit}}{{#nickname}} "{{nickname}}"{{/nickname}}[/b]\n{{#troopers}}[url={{milpac_url}}]{{display_name}}[/url] {{name_link}}\n{{/troopers}}');

    await expect(page.getByTestId('template-problem-message')).toHaveCount(0);
    const post = page.getByTestId('template-preview-post');
    await expect(post).toContainText('"Jaegers"');
    await expect(post.getByRole('link', { name: 'SGT Jay.JH' })).toHaveAttribute('href', /^https:\/\/7cav\.us\/rosters\/profile\/\d+\/$/);
    // {{name_link}}: the bare username, linked to the same page.
    await expect(post.getByRole('link', { name: 'Jay.JH', exact: true })).toHaveAttribute('href', /^https:\/\/7cav\.us\/rosters\/profile\/\d+\/$/);

    // Filled from 2/1/A/1-7 this week: each trooper links to their own milpac page.
    await page.getByTestId('template-preview-with').click();
    await page.getByRole('option', { name: /2\/1\/A\/1-7/ }).click();
    await expect(page.getByTestId('template-preview-loading')).toHaveCount(0);
    // 2/1/A/1-7 has no nickname, so the preview leads with the red note linking to Org structure; the milpac links follow.
    await expect(post.locator('[data-no-nickname]')).toHaveCount(1);
    const links = post.locator('a[href^="https://7cav.us/rosters/profile/"]');
    await expect(links.first()).toHaveAttribute('href', /^https:\/\/7cav\.us\/rosters\/profile\/\d+\/$/);
    const hrefs = await links.evaluateAll((all) => all.map((a) => a.getAttribute('href')));
    expect(hrefs.length).toBeGreaterThan(1);
    // Each trooper's two links ([url={{milpac_url}}] and {{name_link}}) go to the same page, and no two troopers share one.
    expect(new Set(hrefs).size).toBe(hrefs.length / 2);
});

test('a roll call pasted from the forum with an [XTABLE] is accepted and previewed as a table', async ({ page }) => {
    await page.goto('/__e2e/login/Pike.S?to=/settings/templates');
    await page.getByTestId('template-mode-source').click();
    await sample(page);
    const xtable =
        '[XTABLE=skin1]{thead}{tr}{th=width:30}#{/th}{th}Name{/th}{/tr}{/thead}{tbody}\n{{#troopers}}{tr}{td=align:center}{{n}}{/td}{td}{{display_name}}{/td}{/tr}\n{{/troopers}}{/tbody}[/XTABLE]';
    await page.getByTestId('template-body').fill(xtable);

    await expect(page.getByTestId('template-problem-message')).toHaveCount(0);
    const table = page.getByTestId('template-preview-post').locator('table');
    await expect(table).toHaveCount(1);
    await expect(table.locator('th')).toHaveText(['#', 'Name']);
    await expect(table.locator('tr').nth(1).locator('td')).toHaveText(['1', 'SGT Jay.JH']);
    await expect(page.getByTestId('template-preview-post')).not.toContainText('{td');

    // Visual and back to Source leaves it exactly as pasted.
    await page.getByTestId('template-mode-visual').click();
    await page.getByTestId('template-mode-source').click();
    await expect(page.getByTestId('template-body')).toHaveValue(xtable);
});

test('a long unbroken note wraps in the report preview instead of running off the page', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    const leader = freshSection();
    await page.goto(`/__e2e/login/${leader}?to=/reports`);
    await expect(page).toHaveURL(/\/reports\/\d+\/\d{4}-\d{2}-\d{2}$/);

    const long = `https://7cav.us/${'x'.repeat(300)}`;
    await page.locator('#report-notes').fill(long);
    const note = page.getByText(long, { exact: true }).last();
    await expect(note).toBeVisible();

    const overflow = await note.evaluate((el) => ({
        el: el.scrollWidth - el.clientWidth,
        page: document.documentElement.scrollWidth - window.innerWidth,
    }));
    expect(overflow.el).toBeLessThanOrEqual(1);
    expect(overflow.page).toBeLessThanOrEqual(1);
});
