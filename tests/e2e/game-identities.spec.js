import { expect, test } from '@playwright/test';
import { randomBytes } from 'node:crypto';
import { freshSection, steamId } from './fresh-section.js';

// Story 7.2. Every test links identities, so each one gets a section of its own (GameIdentitySectionSeeder): eight
// troopers linked to no game, under a leader of its own. A retry or a --repeat-each copy starts as clean as the first
// run, and tests on other workers never see each other's links, so they run in parallel like the rest of the suite.
let leader;
test.beforeEach(() => {
    leader = freshSection();
});

// Save the form and wait for the save to land: the page then moves the form on from the game it saved, to the trooper's
// next missing game, or closes the flyout when none is left. Typing before then goes into a form that the save's own
// refill is about to clear.
async function saveAndMoveOn(page) {
    const game = await page.getByTestId('identity-game').inputValue();
    await page.getByTestId('identity-save').click();
    await expect.poll(() => page.evaluate(() => document.querySelector('[data-testid="identity-game"]')?.value ?? null)).not.toBe(game);
}

test('a section leader links their troopers, hits a collision, then edits and removes an identity', async ({ page }) => {
    await page.goto(`/__e2e/login/${leader}?to=/home`);
    await page.getByTestId('nav-Game identities').click();

    await expect(page).toHaveURL(/\/game-identities$/);
    await expect(page.getByRole('heading', { name: 'Game identities' })).toBeVisible();
    // The section plays Hell Let Loose: the count is troopers linked on it, and the queue opens on the ones missing it.
    await expect(page.getByTestId('coverage-hll-count')).toHaveText('0 of 8 linked');
    await expect(page.getByTestId('view-main')).toHaveAttribute('data-state', 'active');

    const rows = page.locator('[data-testid^="row-"]');
    await expect(rows).toHaveCount(8);
    const firstName = (await page.getByTestId(/^name-/).first().textContent()).trim();
    const steam = steamId();

    // Linking the unit's game is all the unit-game view asks: the trooper leaves it and the flyout closes.
    await rows.first().locator('[data-testid^="open-"]').click();
    await expect(page.getByTestId('identity-game')).toHaveValue('hll');
    await page.getByTestId('identity-id').fill(steam);
    await page.getByTestId('identity-save').click();
    await expect(page.getByTestId('coverage-hll-count')).toHaveText('1 of 8 linked');
    await expect(page.getByTestId('identity-form')).toHaveCount(0);
    await expect(rows).toHaveCount(7);

    // The other games are optional, and wait under Everyone (Missing any game is left out while it holds everyone).
    await page.getByTestId('view-everyone').click();
    await expect(rows).toHaveCount(8);
    const first = rows.filter({ hasText: firstName });
    // Only the unit's game is a column (Story 10.14): the optional ones are added from the trooper's flyout.
    await first.locator('[data-testid^="name-"]').click();
    await page.getByTestId('panel-add').click();
    await expect(page.getByTestId('identity-game')).toHaveValue('arma');
    await page.getByTestId('identity-id').fill(steamId());
    await page.getByTestId('identity-save').click();
    await expect(page.getByTestId('identity-game')).toHaveValue('wardogs');
    await page.getByTestId('identity-id').fill(steamId());
    await page.getByTestId('identity-save').click();
    // Still queued: Hell Let Loose: Vietnam is its own game, and the same ID there as on WW2 is no collision (#431).
    await expect(page.getByTestId('identity-game')).toHaveValue('hll-vietnam');
    await page.getByTestId('identity-id').fill(steam);
    await page.getByTestId('identity-save').click();
    // Everyone keeps them, now linked on every game, with the flyout still on them until it is closed.
    await expect(page.getByTestId('identity-hll-vietnam')).toContainText(steam);
    await page.getByTestId('identity-cancel').click();
    await expect(page.getByTestId('identity-form')).toHaveCount(0);
    await expect(rows).toHaveCount(8);
    // Optional games do not move the count.
    await expect(page.getByTestId('coverage-hll-count')).toHaveText('1 of 8 linked');

    // The same Steam ID on another trooper is a readable error on the field, not a 500, and Link stays off until it changes.
    await rows.filter({ hasNotText: firstName }).first().locator('[data-testid^="open-"]').click();
    await page.getByTestId('identity-id').fill(steam);
    await page.getByTestId('identity-save').click();
    await expect(page.getByTestId('error-platform_id')).toContainText(`Already linked to ${firstName} on Hell Let Loose (WW2). One ID belongs to one trooper`);
    await expect(page.getByTestId('error-platform_id')).toContainText('One ID belongs to one trooper');
    await expect(page.getByTestId('identity-save')).toBeDisabled();
    await expect(page.getByTestId('coverage-hll-count')).toHaveText('1 of 8 linked');
    await page.getByTestId('identity-cancel').click();

    // Everyone view: change the ID in place, then remove.
    await page.getByTestId('view-everyone').click();
    await expect(rows).toHaveCount(8);
    // Their name shows their identities; Add identity is only for adding, and a fully linked trooper has none.
    await page.getByTestId(/^name-/).filter({ hasText: firstName }).click();
    await expect(page.getByTestId('identity-form')).toHaveCount(0);
    await page.getByTestId('edit-hll').click();
    const changed = steamId();
    await page.getByTestId('identity-id').fill(changed);
    await page.getByTestId('identity-save').click();
    await expect(page.getByTestId('identity-hll')).toContainText(changed);
    await expect(page.getByTestId('coverage-hll-count')).toHaveText('1 of 8 linked');

    // Removing an optional game leaves the count; removing the unit's game takes them off it.
    await page.getByTestId('remove-arma').click();
    await page.getByTestId('confirm-remove-arma').click();
    await expect(page.getByTestId('identity-arma')).toHaveCount(0);
    await expect(page.getByTestId('coverage-hll-count')).toHaveText('1 of 8 linked');
    await page.getByTestId('remove-hll').click();
    await page.getByTestId('confirm-remove-hll').click();
    await expect(page.getByTestId('identity-hll')).toHaveCount(0);
    await expect(page.getByTestId('coverage-hll-count')).toHaveText('0 of 8 linked');
});

// #429: a linked identity wraps in full inside its box at every width, never cut off or scrolling the page.
for (const [label, width, height] of [['phone', 375, 800], ['tablet', 820, 1000], ['desktop', 1440, 900]]) {
    test(`a long linked identity wraps in full with Edit and Remove reachable on ${label}`, async ({ page }) => {
        const longId = randomBytes(16).toString('hex'); // 32 characters, unbroken, and no other test's
        await page.setViewportSize({ width, height });
        await page.goto(`/__e2e/login/${leader}?to=/game-identities`);
        // Everyone: the flyout stays on the trooper after the save, on their next game, with the identity listed.
        await page.getByTestId('view-everyone').click();

        await page.locator('[data-testid^="open-"]').last().click();
        await page.getByTestId('identity-game').selectOption('hll');
        // 32 hex characters is the shape of an Epic ID, the longest ID this game takes.
        await page.getByTestId('identity-kind').selectOption('Epic ID');
        await page.getByTestId('identity-id').fill(longId);
        await page.getByTestId('identity-save').click();

        const box = page.getByTestId('identity-hll');
        await expect(box).toContainText(longId);
        await expect(box.getByTestId('edit-hll')).toBeVisible();
        await expect(box.getByTestId('remove-hll')).toBeVisible();

        const fits = await page.evaluate(() => {
            const rect = document.querySelector('[data-testid="identity-hll"]').getBoundingClientRect();
            const inside = [...document.querySelectorAll('[data-testid="identity-hll"] *')].every(
                // Right edge inside the box, and no text clipped by an ellipsis (scrollWidth > clientWidth).
                (el) => el.getBoundingClientRect().right <= rect.right + 0.5 && el.scrollWidth <= el.clientWidth + 1,
            );
            const doc = document.documentElement;

            return { inside, pageScroll: doc.scrollWidth > doc.clientWidth };
        });
        expect(fits).toEqual({ inside: true, pageScroll: false });
    });
}

// #427, in the flyout (Story 10.14): picking a trooper anywhere down the table opens the flyout in view with its first
// field focused, and Cancel brings focus back to the cell that opened it.
for (const [label, width, height] of [['phone', 375, 500], ['tablet', 820, 600], ['desktop', 1440, 520]]) {
    test(`picking a trooper down the table opens the flyout in view, focuses its first field and returns to the cell on ${label}`, async ({ page }) => {
        await page.setViewportSize({ width, height });
        await page.goto(`/__e2e/login/${leader}?to=/game-identities`);
        await page.getByTestId('view-everyone').click();

        const lastOpen = page.locator('[data-testid^="open-"]').last();
        const openId = await lastOpen.getAttribute('data-testid');
        await lastOpen.scrollIntoViewIfNeeded();
        await lastOpen.click();

        await expect(page.getByTestId('identity-game')).toBeFocused();
        await expect(page.getByTestId('identity-game')).toBeInViewport();

        await page.getByTestId('identity-cancel').click();
        await expect(page.getByTestId('identity-form')).toHaveCount(0);
        await expect(page.getByTestId(openId)).toBeFocused();
    });
}

test('saving the unit game of a trooper lands on the row that took their place, in view, on phone', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 500 });
    await page.goto(`/__e2e/login/${leader}?to=/game-identities`);

    const rows = page.locator('[data-testid^="row-"]');
    await expect(rows).toHaveCount(8);
    const lastOpen = page.locator('[data-testid^="open-"]').last();
    await lastOpen.scrollIntoViewIfNeeded();
    await lastOpen.click();

    // The unit-game view opens on that game; saving it drops the trooper from the view and closes the flyout.
    await expect(page.getByTestId('identity-game')).toHaveValue('hll');
    await page.getByTestId('identity-id').fill(steamId());
    await saveAndMoveOn(page);

    await expect(page.getByTestId('identity-form')).toHaveCount(0);
    await expect(rows).toHaveCount(7);
    const focused = page.locator('[data-testid^="open-"]:focus');
    await expect(focused).toHaveCount(1);
    await expect(focused).toBeInViewport();
});

test('a flyout taller than the screen keeps the first identity and Save reachable on desktop', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 460 });
    await page.goto(`/__e2e/login/${leader}?to=/game-identities`);
    await page.getByTestId('view-everyone').click();
    await page.locator('[data-testid^="open-"]').nth(1).click();

    for (const game of ['hll', 'arma', 'wardogs']) {
        await page.getByTestId('identity-game').selectOption(game);
        await page.getByTestId('identity-id').fill(steamId());
        await saveAndMoveOn(page);
        await expect(page.getByTestId(`identity-${game}`)).toBeVisible();
    }

    await page.getByTestId('edit-hll').scrollIntoViewIfNeeded();
    await expect(page.getByTestId('edit-hll')).toBeInViewport();
    await page.getByTestId('identity-save').scrollIntoViewIfNeeded();
    await expect(page.getByTestId('identity-save')).toBeInViewport();
    await expect(page.getByTestId('identity-cancel')).toBeInViewport();
});
