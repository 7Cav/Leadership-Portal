import { test, expect as baseExpect } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

// The screenshots in the guides (resources/docs). Run them with `npm run shoot:guides` (see tests/guide-shots/README.md).
// Every name on screen is made up: the leader pages are shot in the hands-on tutorial's practice section as
// SGT Narrator.S (database/seeders/WalkthroughLeaderSeeder.php), the Admin pages on the browser tests' seeded data.

// The browser tests' server answers one request at a time, so a step can take a while.
const expect = baseExpect.configure({ timeout: 20_000 });

const OUT = fileURLToPath(new URL('../../public/guide-img/guides/', import.meta.url));
const LEADER = 'Narrator.S';
// GUIDE_SHOTS_NOW: the moment the server's clock reads, when it runs on a set clock (an ISO time). The browser then
// reads the same, so "in 10 h" and "2 h ago" agree with the server.
const NOW = process.env.GUIDE_SHOTS_NOW ? new Date(process.env.GUIDE_SHOTS_NOW) : null;
const ADMIN = 'Pike.S';

test.use({ colorScheme: 'dark', viewport: { width: 1200, height: 1000 }, deviceScaleFactor: 2, permissions: ['clipboard-read', 'clipboard-write'] });

/**
 * Saves one picture of `target` as public/guide-img/guides/<name>.png, no taller than `maxHeight` CSS pixels (the top
 * of it is kept). The page is scrolled to the top first, so the sticky top bar never covers the picture.
 */
async function shot(page, name, target, { maxHeight = 900, scroll = true } = {}) {
    mkdirSync(OUT, { recursive: true });
    await quiet(page);
    if (scroll) {
        await page.evaluate(() => window.scrollTo(0, 0));
    } else {
        await target.scrollIntoViewIfNeeded();
    }
    await page.waitForTimeout(400);
    const box = await target.boundingBox();
    // Down to the lowest thing drawn in it, not the empty page under that.
    const bottom = await target.evaluate((el) => Math.max(...[...el.querySelectorAll('*')].map((c) => c.getBoundingClientRect()).filter((r) => r.width > 0 && r.height > 0).map((r) => r.bottom)));
    const height = Math.min(bottom + 16 - box.y, box.height, maxHeight, page.viewportSize().height - box.y);
    await page.screenshot({
        path: `${OUT}${name}.png`,
        animations: 'disabled',
        caret: 'hide',
        clip: { x: box.x, y: box.y, width: box.width, height },
    });
}

/**
 * Takes what is not part of the screen off the page: the tutorial's coach card, its frame and the blue it draws round
 * what a step points at, and notices that pop up after a click.
 */
async function quiet(page) {
    await page.evaluate(() => {
        // No focus ring on whatever was clicked or typed in last.
        document.activeElement?.blur?.();
        // The coach writes that blue again as the page changes, so switch the style off rather than empty it.
        document.getElementById('tutorial-target-style')?.setAttribute('media', 'not all');
        if (!document.getElementById('guide-shots-quiet')) {
            const style = Object.assign(document.createElement('style'), { id: 'guide-shots-quiet' });
            style.textContent = '[data-testid="tutorial-coach"],[data-testid="tutorial-frame"],[data-sonner-toaster]{display:none!important}';
            document.head.appendChild(style);
        }
    });
}

const main = (page) => page.locator('#main');

async function signIn(page, username, to) {
    if (NOW) {
        await page.clock.setFixedTime(NOW);
    }
    await page.goto(`/__e2e/login/${username}?to=${encodeURIComponent(to)}`);
    await page.waitForLoadState('networkidle');
    // Fold the sidebar: the page gets its width, and a picture stays narrow enough to read at the 680 pixels a guide
    // shows it.
    const fold = page.getByRole('button', { name: 'Collapse', exact: true });
    if (await fold.isVisible()) {
        await fold.click();
    }
}

// First, so the audit log shows the seeded changes rather than this run's tutorial start.
test('Admin and command pages, on the browser tests\' made-up data', async ({ page }) => {
    await signIn(page, ADMIN, '/settings/org-structure');
    await page.getByRole('treeitem', { name: /1st Section/ }).first().click().catch(() => page.getByText('1st Section', { exact: true }).first().click());
    await page.waitForLoadState('networkidle');
    await shot(page, 'org-structure', main(page));

    await page.goto('/settings/templates');
    await page.waitForLoadState('networkidle');
    await shot(page, 'templates', main(page));

    await page.goto('/settings/games');
    await page.waitForLoadState('networkidle');
    await shot(page, 'games', main(page), { maxHeight: 560 });

    await page.goto('/settings/audit-log');
    await page.waitForLoadState('networkidle');
    await shot(page, 'audit-log', main(page), { maxHeight: 640 });

    await page.goto('/ics');
    await page.waitForLoadState('networkidle');
    await shot(page, 'ics', main(page));

    await page.goto('/game-identities');
    await page.waitForLoadState('networkidle');
    await shot(page, 'game-identities', main(page), { maxHeight: 560 });

    // A platoon leader's training plan for the month.
    await signIn(page, 'Navarro.D', '/reports');
    await page.getByRole('treegrid').getByRole('row').first().click();
    await page.getByTestId('report-panel').getByTestId('open-report').click();
    await page.getByTestId('training-plan-link').click();
    await expect(page).toHaveURL(/\/plans\//);
    await page.waitForLoadState('networkidle');
    // Two weeks written, not sent: nothing is saved until Send for approval.
    const weeks = page.getByLabel(/^\d{2}[A-Z]{3}\d{2} to \d{2}[A-Z]{3}\d{2}$/);
    await weeks.nth(0).fill('Room clearing, two-man entries');
    await weeks.nth(1).fill('Clearing a building');
    await shot(page, 'training-plan', main(page), { maxHeight: 740 });
});

test('leader pages, in the tutorial\'s practice section', async ({ page }) => {
    await signIn(page, LEADER, '/docs');
    // A run left in the tutorial: leave it, so this run starts a fresh practice copy.
    if (await page.getByTestId('tutorial-exit').isVisible()) {
        await page.getByTestId('tutorial-exit').click();
        await page.goto('/docs');
    }
    await page.getByTestId('docs-tutorial-practice').click();
    await expect(page.getByText('Create this week\'s roll call')).toBeVisible();
    // The coach would cover part of the page.
    await page.getByTestId('tutorial-coach-toggle').click();

    // Roll call, step 1: Create.
    await shot(page, 'rollcall-create', main(page));
    await page.getByPlaceholder('Type this week\'s training topic').fill('Clearing a building');
    await page.getByRole('button', { name: 'Create roll call' }).click();

    // Step 2: Post.
    await expect(page.getByTestId('mark-posted')).toBeVisible();
    await shot(page, 'rollcall-post', main(page));
    await page.getByLabel('Forum thread link').fill('https://7cav.us/threads/practice-roll-call.1/');
    await page.getByTestId('mark-posted').click();

    // Step 3: Sign and mark. Mark as posted moves on by itself; open it by name, so a slow move is not shot halfway.
    await expect(page.getByTestId('mark-posted')).toBeHidden();
    await page.getByRole('button', { name: /^Step 3, Sign and mark/ }).click();
    await expect(page.getByRole('heading', { name: '1 trooper still needs a choice' })).toBeVisible();
    await shot(page, 'rollcall-sign-and-mark', main(page));
    await page.getByRole('radio', { name: /^Will attend/ }).first().click();
    await page.getByRole('radio', { name: /^Attended/ }).first().click();
    await page.getByTestId('rollcall-more').click();
    await page.getByTestId('menu-confirm-practice').click();

    // Step 4: Close for review.
    await page.getByRole('button', { name: /Next: close for review/ }).click();
    await page.getByRole('button', { name: 'Copy the post' }).click();
    await page.getByText('I edited it in the thread').click();
    await page.getByTestId('close-more-toggle').click();
    await page.locator('#close-notes').fill('Good room clearing drills. Comms on the stack still slow.');
    await page.waitForTimeout(800);
    await shot(page, 'rollcall-close', main(page));
    await page.getByRole('button', { name: 'Close and send report' }).click();

    // The weekly report and its send window.
    const dialog = page.getByRole('alertdialog');
    await expect(dialog).toBeVisible();
    await dialog.getByText('I have read the preview and my notes as command will see them').click();
    await shot(page, 'report-send-dialog', dialog, { scroll: false });
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await shot(page, 'report', main(page));

    // Home, the roster and game identities.
    await page.getByRole('link', { name: 'Home', exact: true }).first().click();
    await expect(page).toHaveURL(/\/home/);
    await page.waitForLoadState('networkidle');
    await shot(page, 'home', main(page), { maxHeight: 640 });

    await page.getByRole('link', { name: 'Roster', exact: true }).first().click();
    await page.waitForLoadState('networkidle');
    await shot(page, 'roster', main(page));

});
