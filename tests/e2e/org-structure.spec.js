import { expect, test } from '@playwright/test';

// Staff, ELOA and New Recruit placement (decided 2026-10-24), against OrgPlacementSeeder: an Admin (Pike.S, from
// ReportRollupSeeder) opens Settings, Org structure. The DEVCOM platoon counts its Platoon Sergeant (placed on the
// platoon itself) with its section's trooper, keeps its WARDOGS label out of the tree and marks its vacant lead; ELOA
// lists Marlowe.E with the section he left; New Recruits stay hidden until the toggle under the tree shows them.

test('the org page counts HQ staff, hides New Recruits by default and shows where an ELOA trooper was', async ({ page }) => {
    await page.goto('/__e2e/login/Pike.S?to=/settings/org-structure');

    // The tree opens folded down to the viewer's own part of it: find the platoon to unfold its branch.
    await page.getByTestId('unit-search-input').fill('DEVCOM Platoon');
    await page.locator('[data-testid^="unit-search-option-"]').first().click();
    const platoon = page.locator('[data-testid^="unit-row-"]').filter({ hasText: 'DEVCOM Platoon' });
    // The nickname shows on the platoon's roster, not in the org tree; a vacant lead is a dot on the row.
    await expect(platoon).not.toContainText('WARDOGS');
    await expect(platoon.locator('[data-testid^="lead-vacant-"]')).toHaveAttribute('aria-label', 'HQ vacant');
    await platoon.click();
    await expect(page.getByTestId('detail-panel').locator('header')).toContainText('2 troopers');

    const recruits = page.locator('[data-testid^="unit-row-"]').filter({ hasText: 'New Recruits' });
    await expect(recruits).toHaveCount(0);
    await page.getByTestId('hidden-toggle').click();
    await page.getByTestId('show-recruits').check();
    await recruits.click();
    await expect(page.getByTestId('detail-panel').locator('header')).toContainText('1 trooper');

    await page.locator('[data-testid^="unit-row-"]').filter({ hasText: 'Extended Leave of Absence' }).click();
    const member = page.getByTestId('group-members').getByTestId('group-member').filter({ hasText: 'Marlowe.E' });
    await expect(member.getByTestId('member-was')).toHaveText('was: 1/9/D/DEVCOM');
});
