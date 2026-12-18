import { describe, it, expect, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { nextTick, reactive } from 'vue';
import StaffGrants from '../StaffGrants.vue';
import { searchLabels } from '@/testing/searchSelect';

const grantSubmit = vi.fn();
const toastError = vi.fn();
vi.mock('vue-sonner', () => ({ toast: { error: (...a) => toastError(...a) } }));
let deleteSpy = vi.fn();
let postSpy = vi.fn();
let patchSpy = vi.fn();
let grantFormState = { user_id: null, unit_id: null, reason: '', processing: false, errors: {} };

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    // The form is reactive like the real one, so a field change re-renders what depends on it.
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    router: { delete: (...args) => deleteSpy(...args), post: (...args) => postSpy(...args), patch: (...args) => patchSpy(...args) },
    useForm: (initial) => reactive({ ...initial, ...grantFormState, post: grantSubmit, reset: vi.fn(), clearErrors: vi.fn() }),
}));

const UNITS = [
    { id: 1, name: '7th Cavalry Regiment', label: '7th Cavalry Regiment' },
    { id: 2, name: '2nd Battalion', label: '2nd Battalion' },
];

const USERS = [{ id: 10, username: 'jsmith' }];

const GRANTS = [
    { id: 100, user_id: 10, username: 'jsmith', holder_serving: true, unit_id: 2, unit_name: '2nd Battalion', unit_label: '2nd Battalion', created_at: '2026-08-11T00:00:00Z' },
];

describe('Settings/StaffGrants', () => {
    // Reasons are asked for in the app's dialog (portalled to the body), not the browser's prompt().
    const dialog = () => document.body.querySelector('[data-testid="staff-grants-dialog"]');
    const field = (testid) => document.body.querySelector(`[data-testid="${testid}"]`);
    const typeReason = async (text) => {
        const input = field('staff-grants-dialog-reason');
        input.value = text;
        input.dispatchEvent(new Event('input'));
        await nextTick();
    };
    const confirmDialog = async () => {
        field('staff-grants-dialog-confirm').click();
        await flushPromises();
    };
    const open = async (wrapper, testid) => {
        await wrapper.find(`[data-testid="${testid}"]`).trigger('click');
        await flushPromises();
    };
    const attached = (props) => mount(StaffGrants, { props, attachTo: document.body });

    // The grant form opens from the page's Grant scope button; with no grants it is what an Admin sees first.
    const openForm = async (wrapper) => {
        await wrapper.find('[data-testid="new-grant"]').trigger('click');
    };
    // Revoke, Renew and Change end open in place on the grant's card, with the reason.
    const typeIn = async (wrapper, testid, text) => {
        await wrapper.find(`[data-testid="${testid}"]`).setValue(text);
    };

    it('has Who can sign in as a second tab for an Admin, and no tabs for anyone else', () => {
        const admin = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: true } });
        const links = admin.get('[data-testid="staff-grants-tabs"]').findAll('a').map((a) => [a.text(), a.attributes('href'), a.attributes('aria-current') ?? null]);
        expect(links).toEqual([
            ['Grants', '/settings/staff-grants', 'page'],
            ['Who can sign in', '/settings/who-can-sign-in', null],
        ]);

        const reader = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: false } });
        expect(reader.find('[data-testid="staff-grants-tabs"]').exists()).toBe(false);
    });

    it('lists the people with grants, one grant holder open on the right with each grant as a card', async () => {
        const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: false } });

        expect(wrapper.find('h1').text()).toBe('Staff grants');
        expect(wrapper.find('[data-testid="person-u:10"]').text()).toContain('jsmith');
        expect(wrapper.find('[data-testid="person-u:10"]').text()).toContain('1 grant · 2nd Battalion');
        expect(wrapper.find('[data-testid="person-u:10"]').attributes('aria-current')).toBe('page');
        expect(wrapper.find('[data-testid="person-panel"] h2').text()).toBe('jsmith');
        expect(wrapper.find('[data-testid="grant-row-100"]').text()).toContain('2nd Battalion');
        expect(wrapper.find('[data-testid="lapsed-100"]').exists()).toBe(false);
    });

    it('lists the Admins first, then the grant holders, and dots a holder of an Admin billet waiting for a decision', async () => {
        const wrapper = mount(StaffGrants, {
            props: {
                grants: [{ ...GRANTS[0], cav_id: 77 }],
                units: UNITS,
                users: USERS,
                isAdmin: true,
                adminViaBillet: [{ id: 31, title: 'Regimental Chief of Staff', group: 'Regimental HQ', adminGroup: true, holders: ['COL Mercer.T'], holderCavIds: [5150], own: false }],
                adminBillets: [{ id: 41, title: 'S6 1IC', group: 'S6', status: 'pending', adminGroup: true, holders: ['SGT jsmith'], holderCavIds: [77], own: false }],
            },
        });

        const ids = wrapper.findAll('[data-testid^="person-u:"], [data-testid^="person-n:"]').map((item) => item.attributes('data-testid'));
        expect(ids).toEqual(['person-n:COL Mercer.T', 'person-u:10']);
        expect(wrapper.find('[data-testid="person-flag-u:10"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="person-flag-n:COL Mercer.T"]').exists()).toBe(false);
    });

    it('searches the people by name or unit', async () => {
        const other = { ...GRANTS[0], id: 103, user_id: 11, username: 'kdoe', unit_id: 1, unit_label: '7th Cavalry Regiment' };
        const wrapper = mount(StaffGrants, { props: { grants: [...GRANTS, other], units: UNITS, users: USERS, isAdmin: false } });

        await wrapper.find('[data-testid="people-search"]').setValue('cavalry');
        expect(wrapper.find('[data-testid="person-u:11"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="person-u:10"]').exists()).toBe(false);

        await wrapper.find('[data-testid="person-u:11"]').trigger('click');
        expect(wrapper.find('[data-testid="person-panel"] h2').text()).toBe('kdoe');
    });

    it('tags a grant on an inactive unit, still listed, and dots its holder', async () => {
        const inactive = { ...GRANTS[0], id: 102, unit_inactive: true };
        const wrapper = mount(StaffGrants, { props: { grants: [...GRANTS, inactive], units: UNITS, users: USERS, isAdmin: true } });

        expect(wrapper.find('[data-testid="unit-inactive-102"]').text()).toContain('Inactive unit');
        expect(wrapper.find('[data-testid="unit-inactive-102"] .sr-only').text()).toContain('gives no scope while its unit is inactive');
        expect(wrapper.find('[data-testid="unit-inactive-100"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="person-flag-u:10"]').text()).toBe('Needs a look');
    });

    it('marks a grant whose holder is not serving as lapsed, still listed and revocable', async () => {
        const lapsed = { ...GRANTS[0], id: 101, user_id: 12, username: 'gone.k', holder_serving: false };
        const wrapper = mount(StaffGrants, { props: { grants: [...GRANTS, lapsed], units: UNITS, users: USERS, isAdmin: true } });

        // Needing a look, gone.k comes first and opens first.
        expect(wrapper.findAll('[data-testid^="person-u:"]')[0].attributes('data-testid')).toBe('person-u:12');
        expect(wrapper.find('[data-testid="grant-row-101"]').text()).toContain('2nd Battalion');
        expect(wrapper.find('[data-testid="lapsed-101"]').text()).toContain('Lapsed: not serving');
        expect(wrapper.find('[data-testid="lapsed-101"] .sr-only').text()).toContain('gives no scope while its holder is not on a serving Cav roster');
        expect(wrapper.find('[data-testid="revoke-101"]').exists()).toBe(true);
    });

    it('tells two same-named units apart by their chain in the picker and on the grant', async () => {
        const units = [
            { id: 3, name: '1st Platoon', label: 'Alpha Company › 1st Platoon' },
            { id: 4, name: '1st Platoon', label: 'Bravo Company › 1st Platoon' },
        ];
        const grants = [{ ...GRANTS[0], unit_id: 4, unit_name: '1st Platoon', unit_label: 'Bravo Company › 1st Platoon' }];
        const wrapper = mount(StaffGrants, { props: { grants, units, users: USERS, isAdmin: true } });

        expect(wrapper.find('[data-testid="grant-row-100"]').text()).toContain('Bravo Company › 1st Platoon');
        await openForm(wrapper);
        expect(searchLabels(wrapper, 'grant-unit_id')).toEqual(['Alpha Company › 1st Platoon', 'Bravo Company › 1st Platoon']);
    });

    it('shows an empty state to a non-Admin when there are no grants', async () => {
        const wrapper = mount(StaffGrants, { props: { grants: [], units: UNITS, users: USERS, isAdmin: false } });

        expect(wrapper.find('[data-testid="grants-empty"]').text()).toContain('No staff grants yet');
        expect(wrapper.find('[data-testid="grant-form"]').exists()).toBe(false);
    });

    it('lands an Admin on the Admins, form closed, when there are no grants (11DEC26)', async () => {
        const adminViaBillet = [
            { id: 31, title: 'Regimental Chief of Staff', group: 'Regimental HQ', adminGroup: true, holders: ['COL Mercer.T'], own: false },
            { id: 32, title: 'S6 1IC', group: 'S6', adminGroup: true, holders: ['CPT Lowe.B'], own: false },
            { id: 33, title: 'Regimental Commanding Officer', group: 'Regimental HQ', adminGroup: true, holders: ['GEN Hart.D'], own: false },
            { id: 34, title: 'Regimental Command Sergeant Major', group: 'Regimental HQ', adminGroup: true, holders: ['CSM Pell.R'], own: false },
            { id: 35, title: 'Regimental Deputy Chief of Staff', group: 'Regimental HQ', adminGroup: true, holders: ['MG Ruiz.O'], own: false },
            { id: 36, title: 'Regimental Executive Officer', group: 'Regimental HQ', adminGroup: true, holders: ['GEN Moss.K'], own: false },
        ];
        const wrapper = mount(StaffGrants, { props: { grants: [], units: UNITS, users: USERS, adminViaBillet, isAdmin: true } });

        expect(wrapper.find('[data-testid="grant-form"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="grants-empty"]').text()).toContain('No staff grants yet');
        expect(wrapper.get('[data-testid="people-heading"]').text()).toBe('Admins · 6');
        expect(wrapper.find('[data-testid="no-grants-note"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="person-admin-n:COL Mercer.T"]').exists()).toBe(true);

        // Command order: CO, XO, Chief of Staff, deputy, CSM, then the staff.
        const order = wrapper.findAll('[data-testid^="person-n:"]').map((row) => row.attributes('data-testid'));
        expect(order).toEqual(['person-n:GEN Hart.D', 'person-n:GEN Moss.K', 'person-n:COL Mercer.T', 'person-n:MG Ruiz.O', 'person-n:CSM Pell.R', 'person-n:CPT Lowe.B']);

        await wrapper.get('[data-testid="new-grant"]').trigger('click');
        expect(wrapper.find('[data-testid="grant-form"]').exists()).toBe(true);
    });

    it('lists a grant holder who is also an Admin by billet once, with both their billet and their grants', async () => {
        const grant = { ...GRANTS[0], id: 105, user_id: 14, username: 'Mercer.T' };
        const wrapper = mount(StaffGrants, {
            props: { grants: [grant], units: UNITS, users: USERS, adminViaBillet: [{ id: 31, title: 'Regimental Chief of Staff', group: 'Regimental HQ', adminGroup: true, holders: ['COL Mercer.T'], own: false }], isAdmin: true },
        });

        expect(wrapper.findAll('[data-testid^="person-u:"], [data-testid^="person-n:"]')).toHaveLength(1);
        expect(wrapper.find('[data-testid="person-admin-u:14"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="person-u:14"]').text()).toContain('COL Mercer.T');
    });

    it('keys a person by cav_id, so a login name that differs from the roster name still shows once', async () => {
        const grant = { ...GRANTS[0], id: 106, user_id: 15, username: 'OldForumName', cav_id: 5150 };
        const wrapper = mount(StaffGrants, {
            props: {
                grants: [grant],
                units: UNITS,
                users: USERS,
                adminViaBillet: [{ id: 31, title: 'Regimental Chief of Staff', group: 'Regimental HQ', adminGroup: true, holders: ['COL Mercer.T'], holderCavIds: [5150], own: false }],
                regimentalHq: [{ id: 7, cavId: 5150, name: 'COL Mercer.T', billet: 'Regimental Chief of Staff' }],
                isAdmin: true,
            },
        });

        expect(wrapper.findAll('[data-testid^="person-u:"], [data-testid^="person-n:"]')).toHaveLength(1);
        expect(wrapper.find('[data-testid="person-admin-u:15"]').exists()).toBe(true);
    });

    it('hides the grant form and every action for a non-Admin (AC #4 — UI mirrors the server gate)', async () => {
        const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: false } });

        expect(wrapper.find('[data-testid="new-grant"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="add-grant"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="revoke-100"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="edit-100"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="admin-billets-entry"]').exists()).toBe(false);
    });

    it('shows the grant form and the grant actions for an Admin, Add a grant picking the person', async () => {
        const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: true } });

        expect(wrapper.find('[data-testid="revoke-100"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="edit-100"]').text()).toBe('Change end');
        await wrapper.find('[data-testid="add-grant"]').trigger('click');
        expect(wrapper.find('[data-testid="grant-form"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="grant-form"]').text()).toContain('Staff member');
        expect(wrapper.find('[data-testid="grant-form"]').text()).toContain('Scope over');
    });

    it('submits the grant form to the staff-grants store route', async () => {
        grantFormState = { user_id: 10, unit_id: 1, reason: 'S1 staff, no line billet', processing: false, errors: {} };
        const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: true } });

        await openForm(wrapper);
        await wrapper.find('[data-testid="grant-form"]').trigger('submit');

        expect(grantSubmit).toHaveBeenCalledWith('/settings/staff-grants', expect.objectContaining({ preserveScroll: true }));
    });

    it('says why a grant was refused instead of showing the raw error page', async () => {
        const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: true } });

        await openForm(wrapper);
        await wrapper.find('[data-testid="grant-form"]').trigger('submit');

        expect(grantSubmit.mock.lastCall[1].onHttpException({ status: 419 })).toBe(false);
        expect(toastError).toHaveBeenCalledWith('The grant was not added. Your session expired; reload the page and try again.');
    });

    it('renders a server-side validation error next to its field', async () => {
        grantFormState = {
            user_id: null,
            unit_id: 1,
            reason: 'reason',
            processing: false,
            errors: { user_id: 'User #10 is already an Admin and cannot receive a staff grant.' },
        };
        const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: true } });

        await openForm(wrapper);
        expect(wrapper.find('[data-testid="error-user_id"]').text()).toBe('User #10 is already an Admin and cannot receive a staff grant.');
    });

    it('revokes in place on the grant card, with a reason, through router.delete', async () => {
        deleteSpy = vi.fn();
        const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: true } });

        await wrapper.find('[data-testid="revoke-100"]').trigger('click');
        const form = wrapper.find('[data-testid="grant-row-100"] [data-testid="revoke-form"]');
        expect(form.text()).toContain("They lose 2nd Battalion from their next page load. Their own billet's scope stays.");

        await typeIn(wrapper, 'revoke-reason', 'no longer staff');
        await form.trigger('submit');

        expect(deleteSpy).toHaveBeenCalledWith('/settings/staff-grants/100', expect.objectContaining({ data: { reason: 'no longer staff' }, preserveScroll: true }));
    });

    it('does not revoke on Cancel, and closes the form (a deliberate no-op)', async () => {
        deleteSpy = vi.fn();
        const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: true } });

        await wrapper.find('[data-testid="revoke-100"]').trigger('click');
        await wrapper.find('[data-testid="cancel-revoke"]').trigger('click');

        expect(deleteSpy).not.toHaveBeenCalled();
        expect(wrapper.find('[data-testid="revoke-form"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="revoke-100"]').exists()).toBe(true);
    });

    // A blank reason cannot be sent: the revoke stays disabled until there is one, so it is never a silent no-op.
    it('keeps the revoke disabled until a reason is typed', async () => {
        deleteSpy = vi.fn();
        const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: true } });

        await wrapper.find('[data-testid="revoke-100"]').trigger('click');
        expect(wrapper.find('[data-testid="submit-revoke"]').element.disabled).toBe(true);
        await typeIn(wrapper, 'revoke-reason', '   ');
        expect(wrapper.find('[data-testid="submit-revoke"]').element.disabled).toBe(true);
        await wrapper.find('[data-testid="revoke-form"]').trigger('submit');

        expect(deleteSpy).not.toHaveBeenCalled();
    });

    it("shows the server's reason in the card when a revoke is refused", async () => {
        deleteSpy = vi.fn((url, { onError }) => onError({ reason: 'The action "portal_role_grant.revoked" requires a reason before it can be recorded.' }));
        const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: true } });

        await wrapper.find('[data-testid="revoke-100"]').trigger('click');
        await typeIn(wrapper, 'revoke-reason', 'no longer staff');
        await wrapper.find('[data-testid="revoke-form"]').trigger('submit');

        expect(wrapper.find('[data-testid="revoke-error"]').text()).toBe('The action "portal_role_grant.revoked" requires a reason before it can be recorded.');
        deleteSpy = vi.fn();
    });

    it('says in plain words why a revoke failed on an HTTP error, instead of the raw error page', async () => {
        let handled;
        deleteSpy = vi.fn((url, { onHttpException }) => {
            handled = onHttpException({ status: 403 });
        });
        const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: true } });

        await wrapper.find('[data-testid="revoke-100"]').trigger('click');
        await typeIn(wrapper, 'revoke-reason', 'no longer staff');
        await wrapper.find('[data-testid="revoke-form"]').trigger('submit');

        expect(handled).toBe(false);
        expect(wrapper.find('[data-testid="revoke-error"]').text()).toBe('The grant was not revoked. You are not allowed to do that; reload the page, or exit view as first.');
        deleteSpy = vi.fn();
    });

    describe('Admin via billet', () => {
        const APPROVED = [
            {
                id: 31,
                title: 'Regimental Chief of Staff',
                group: 'Regimental HQ',
                status: 'approved',
                approvedAs: null,
                adminGroup: true,
                holders: ['COL Mercer.T'],
                own: false,
                decidedAt: '2026-10-28T10:00:00Z',
                decidedBy: 'Hale.S',
            },
            {
                id: 32,
                title: 'Regimental Adjutant General',
                group: 'Regimental HQ',
                status: 'approved',
                approvedAs: null,
                adminGroup: true,
                holders: ['MAJ Abbot.F', 'CPT Doyle.K'],
                own: true,
                decidedAt: '2026-10-27T09:00:00Z',
                decidedBy: 'Hale.S',
            },
            {
                id: 33,
                title: 'S6 1IC',
                group: 'Support Attachment',
                status: 'approved',
                approvedAs: null,
                adminGroup: false,
                holders: [],
                own: false,
                decidedAt: null,
                decidedBy: null,
            },
        ];
        const HQ = [
            { id: 7, name: 'COL Mercer.T', billet: 'Regimental Chief of Staff' },
            { id: 8, name: 'MAJ #4410', billet: null },
        ];
        const mountAdmin = async (props = {}) => {
            const wrapper = attached({ grants: GRANTS, units: UNITS, users: USERS, adminViaBillet: APPROVED, regimentalHq: HQ, isAdmin: true, ...props });
            const entry = wrapper.find('[data-testid="admin-billets-entry"]');
            if (entry.exists()) await entry.trigger('click');

            return wrapper;
        };

        it('lists each approved billet with its names, every holder, and who approved it and when', async () => {
            const wrapper = await mountAdmin();
            const section = wrapper.find('[data-testid="admin-via-billet"]');

            expect(section.find('h2').text()).toBe('Admins by billet');
            expect(section.text()).toContain('Whoever holds one of these billets is an Admin while they hold it and serve');

            const chief = wrapper.find('[data-testid="admin-via-billet-31"]');
            expect(chief.text()).toContain('Regimental Chief of Staff');
            expect(wrapper.find('[data-testid="admin-via-billet-group-31"]').text()).toBe('Regimental HQ');
            expect(chief.text()).toContain('COL Mercer.T');
            expect(wrapper.find('[data-testid="admin-via-billet-approved-31"]').text()).toBe('28OCT26 by Hale.S');

            expect(wrapper.find('[data-testid="admin-via-billet-32"]').text()).toContain('MAJ Abbot.F, CPT Doyle.K');
            expect(wrapper.find('[data-testid="admin-via-billet-33"]').text()).toContain('Vacant');
            expect(wrapper.find('[data-testid="admin-via-billet-approved-33"]').text()).toBe('Not known');
        });

        it('shows no "Approved as" line or Renamed tag when the names match, and flags a group that cannot make an Admin', async () => {
            const wrapper = await mountAdmin();

            expect(wrapper.find('[data-testid="admin-via-billet-approved-as-31"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="admin-via-billet-renamed-31"]').exists()).toBe(false);
            expect(wrapper.text()).not.toContain('approved as');
            expect(wrapper.find('[data-testid="admin-via-billet-not-admin-31"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="admin-via-billet-not-admin-33"]').text()).toContain('Not an Admin billet');
        });

        it('shows the approved names under the billet, with the Renamed tag, when they differ from the names now', async () => {
            const wrapper = await mountAdmin({
                adminViaBillet: [{ ...APPROVED[0], approvedAs: { title: 'Chief of Staff', group: 'Regimental HQ' } }],
            });

            expect(wrapper.find('[data-testid="admin-via-billet-approved-as-31"]').text()).toBe('approved as Chief of Staff');
            expect(wrapper.find('[data-testid="admin-via-billet-renamed-31"]').text()).toBe('Renamed');
        });

        it("offers revoke on every approved billet but the viewer's own, and posts the reject with a reason", async () => {
            postSpy = vi.fn();
            const wrapper = await mountAdmin();

            expect(wrapper.find('[data-testid="admin-via-billet-revoke-32"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="admin-via-billet-own-32"]').text()).toBe('Your own');
            expect(wrapper.find('[data-testid="admin-via-billet-32"]').text()).toContain('(you)');

            await open(wrapper, 'admin-via-billet-revoke-31');
            expect(dialog().textContent).toContain('Revoke Regimental Chief of Staff as an Admin billet?');
            await typeReason('Left the S6 shop');
            await confirmDialog();

            expect(postSpy).toHaveBeenCalledWith(
                '/settings/staff-grants/admin-billets/31/reject',
                { reason: 'Left the S6 shop' },
                expect.objectContaining({ preserveScroll: true }),
            );
            wrapper.unmount();
        });

        it("posts no revoke without a reason, and shows the server's refusal in the dialog", async () => {
            postSpy = vi.fn((url, data, { onError }) => onError({ adminBillet: 'You hold this billet, so another Admin has to decide on it.' }));
            const wrapper = await mountAdmin();

            await open(wrapper, 'admin-via-billet-revoke-31');
            await confirmDialog();
            expect(postSpy).not.toHaveBeenCalled();

            await typeReason('reason');
            await confirmDialog();
            expect(field('staff-grants-dialog-error').textContent).toBe('You hold this billet, so another Admin has to decide on it.');
            wrapper.unmount();
        });

        it('lists the Admins by billet and the Regimental HQ staff as people, their placement in what their billet gives', async () => {
            const wrapper = await mountAdmin();

            expect(wrapper.find('[data-testid="admin-billets-entry"]').text()).toContain('3 approved');
            // Holders of an Admin group's billet are Admins; a billet in a group that cannot make an Admin is not.
            expect(wrapper.find('[data-testid="person-admin-n:COL Mercer.T"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="person-admin-n:MAJ #4410"]').exists()).toBe(false);

            await wrapper.find('[data-testid="person-n:COL Mercer.T"]').trigger('click');
            const billet = wrapper.find('[data-testid="person-billet"]');
            expect(billet.text()).toContain('Admin, by billet (Regimental Chief of Staff)');
            expect(billet.find('[data-testid="regimental-hq-7"]').text()).toBe('The whole regiment, read-only, by placement on Regimental HQ');
            expect(wrapper.find('[data-testid="add-grant"]').exists()).toBe(false);

            await wrapper.find('[data-testid="person-n:MAJ #4410"]').trigger('click');
            expect(wrapper.find('[data-testid="regimental-hq-8"]').exists()).toBe(true);
            wrapper.unmount();
        });

        it('says so when nothing is approved, and is not shown to a non-Admin', async () => {
            expect((await mountAdmin({ adminViaBillet: [] })).find('[data-testid="admin-via-billet-empty"]').text()).toContain(
                'No billet is approved yet. Approve one above to make whoever holds it an Admin.',
            );
            expect((await mountAdmin({ isAdmin: false })).find('[data-testid="admin-via-billet"]').exists()).toBe(false);
        });
    });

    describe('Admin billets', () => {
        const BILLETS = [
            {
                id: 21,
                title: 'Regimental Chief of Staff',
                group: 'Regimental HQ',
                status: 'pending',
                approvedAs: null,
                adminGroup: true,
                holders: ['COL Mercer.T'],
                own: false,
                decidedAt: null,
                decidedBy: null,
            },
            {
                id: 22,
                title: 'Regimental Adjutant General',
                group: 'Regimental HQ',
                status: 'pending',
                approvedAs: { title: 'Adjutant General', group: 'Regimental HQ' },
                adminGroup: true,
                holders: [],
                own: false,
                decidedAt: '2026-10-28T10:00:00Z',
                decidedBy: 'Hale.S',
            },
            {
                id: 23,
                title: 'Regimental Finance Officer',
                group: 'Regimental HQ',
                status: 'rejected',
                approvedAs: null,
                adminGroup: true,
                holders: ['CPT Hale.S'],
                own: true,
                decidedAt: '2026-10-28T10:00:00Z',
                decidedBy: 'Abbot.F',
            },
            {
                id: 24,
                title: 'S6 1IC',
                group: 'Support Attachment',
                status: 'pending',
                approvedAs: { title: 'S6 1IC', group: 'Support Attachment' },
                adminGroup: false,
                holders: ['SGT Wire.S'],
                own: false,
                decidedAt: '2026-10-20T10:00:00Z',
                decidedBy: 'Hale.S',
            },
            {
                id: 25,
                title: 'S6 Clerk',
                group: 'Support Attachment',
                status: 'rejected',
                approvedAs: null,
                adminGroup: true,
                holders: [],
                own: false,
                decidedAt: '2026-10-20T10:00:00Z',
                decidedBy: 'Hale.S',
            },
        ];
        const mountAdmin = async () => {
            const wrapper = attached({ grants: GRANTS, units: UNITS, users: USERS, adminBillets: BILLETS, isAdmin: true });
            await wrapper.find('[data-testid="admin-billets-entry"]').trigger('click');

            return wrapper;
        };

        it('lists each pending or rejected billet with its names now, its holder and its status, and no "Confirmed as" column', async () => {
            const wrapper = await mountAdmin();

            // The entry under the people counts the ones waiting, not the rejected ones.
            expect(wrapper.find('[data-testid="admin-billets-waiting"]').text()).toBe('3 waiting');
            expect(wrapper.find('[data-testid="admin-billets-entry"]').attributes('aria-current')).toBe('page');

            const first = wrapper.find('[data-testid="admin-billet-21"]');
            expect(first.text()).toContain('Regimental Chief of Staff');
            expect(first.text()).not.toContain(' in Regimental HQ');
            expect(first.text()).toContain('COL Mercer.T');
            expect(wrapper.find('[data-testid="admin-billet-status-21"]').text()).toBe('Waiting for an Admin');
            expect(wrapper.find('[data-testid="admin-billet-status-23"]').text()).toBe('Rejected');
            expect(wrapper.find('[data-testid="admin-billet-22"]').text()).toContain('Vacant');
            expect(wrapper.find('[data-testid="admin-billets"]').text()).not.toContain('Confirmed as');
            expect(wrapper.find('[data-testid="admin-billets"]').text()).not.toContain('Not confirmed yet');
        });

        it('shows "Approved as" with the Renamed tag only when the approved names differ from the names now', async () => {
            const wrapper = await mountAdmin();

            expect(wrapper.find('[data-testid="admin-billet-approved-as-22"]').text()).toBe('approved as Adjutant General');
            expect(wrapper.find('[data-testid="admin-billet-renamed-22"]').text()).toBe('Renamed');
            for (const id of [21, 23, 25]) {
                expect(wrapper.find(`[data-testid="admin-billet-approved-as-${id}"]`).exists()).toBe(false);
                expect(wrapper.find(`[data-testid="admin-billet-renamed-${id}"]`).exists()).toBe(false);
            }
        });

        it('shows a billet moved out of the Admin billet groups as such, with no approve', async () => {
            const wrapper = await mountAdmin();

            expect(wrapper.find('[data-testid="admin-billet-24"]').text()).toContain('S6 1IC');
            expect(wrapper.find('[data-testid="admin-billet-group-24"]').text()).toBe('Support Attachment');
            expect(wrapper.find('[data-testid="admin-billet-approved-as-24"]').text()).toBe('approved as S6 1IC');
            expect(wrapper.find('[data-testid="admin-billet-not-admin-24"]').text()).toContain('Not an Admin billet');
            expect(wrapper.find('[data-testid="admin-billet-approve-24"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="admin-billet-reject-24"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="admin-billet-not-admin-21"]').exists()).toBe(false);
        });

        it("offers approve and reject by status, and neither on the viewer's own billet", async () => {
            const wrapper = await mountAdmin();

            expect(wrapper.find('[data-testid="admin-billet-approve-21"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="admin-billet-reject-21"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="admin-billet-approve-25"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="admin-billet-reject-25"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="admin-billet-approve-23"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="admin-billet-reject-23"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="admin-billet-own-23"]').text()).toBe('Your billet');
        });

        it('asks for a reason in a dialog and posts the decision with it', async () => {
            postSpy = vi.fn();
            const wrapper = await mountAdmin();

            await open(wrapper, 'admin-billet-approve-21');
            expect(dialog().textContent).toContain('as an Admin billet?');
            await typeReason('Confirmed with Regiment');
            await confirmDialog();

            expect(postSpy).toHaveBeenCalledWith(
                '/settings/staff-grants/admin-billets/21/approve',
                { reason: 'Confirmed with Regiment' },
                expect.objectContaining({ preserveScroll: true }),
            );

            // The dialog closes on success; the next one starts with an empty reason.
            postSpy.mock.calls[0][2].onSuccess();
            await flushPromises();
            await open(wrapper, 'admin-billet-reject-22');
            expect(field('staff-grants-dialog-reason').value).toBe('');
            await typeReason('Not an S6 billet');
            await confirmDialog();

            expect(postSpy).toHaveBeenCalledWith(
                '/settings/staff-grants/admin-billets/22/reject',
                { reason: 'Not an S6 billet' },
                expect.objectContaining({ preserveScroll: true }),
            );
            wrapper.unmount();
        });

        it("posts nothing without a reason, shows the server's refusal, and puts an HTTP error in plain words", async () => {
            postSpy = vi.fn((url, data, { onError }) => onError({ adminBillet: 'You hold this billet, so another Admin has to decide on it.' }));
            const wrapper = await mountAdmin();

            await open(wrapper, 'admin-billet-approve-21');
            expect(field('staff-grants-dialog-confirm').disabled).toBe(true);
            await confirmDialog();
            expect(postSpy).not.toHaveBeenCalled();

            await typeReason('reason');
            await confirmDialog();
            expect(field('staff-grants-dialog-error').textContent).toBe('You hold this billet, so another Admin has to decide on it.');

            postSpy = vi.fn((url, data, { onHttpException }) => onHttpException({ status: 500 }));
            await confirmDialog();
            expect(field('staff-grants-dialog-error').textContent).toBe('The decision was not saved (error 500). Try again.');
            wrapper.unmount();
        });

        it('says so when no billet waits, and is not shown to a non-Admin', async () => {
            const empty = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, adminBillets: [], isAdmin: true } });
            expect(empty.find('[data-testid="admin-billets-waiting"]').exists()).toBe(false);
            await empty.find('[data-testid="admin-billets-entry"]').trigger('click');
            expect(empty.find('[data-testid="admin-billets-empty"]').text()).toContain(
                'No billet is waiting for a decision. The org import lists every Regimental HQ, S6 1IC and S6 2IC billet here.',
            );

            const leader = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, adminBillets: BILLETS, isAdmin: false } });
            expect(leader.find('[data-testid="admin-billets"]').exists()).toBe(false);
        });
    });
    describe('end dates', () => {
        const DATED = [
            { ...GRANTS[0], id: 101, mode: 'ends', expires_at: '2099-11-30T23:59:59Z', renew_every_days: null, past_end: false },
            { ...GRANTS[0], id: 102, mode: 'renew', expires_at: '2026-10-31T23:59:59Z', renew_every_days: 30, past_end: true },
        ];

        it('shows each grant status, its holder dotted and listed first when one is lapsing', async () => {
            const other = { ...GRANTS[0], id: 104, user_id: 11, username: 'kdoe' };
            const lapsing = DATED.map((grant) => ({ ...grant, user_id: 12, username: 'late.r' }));
            const wrapper = mount(StaffGrants, { props: { grants: [other, ...lapsing], units: UNITS, users: USERS, isAdmin: false } });

            const people = wrapper.findAll('[data-testid^="person-u:"]');
            expect(people.map((item) => item.attributes('data-testid'))).toEqual(['person-u:12', 'person-u:11']);
            expect(wrapper.find('[data-testid="person-flag-u:12"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="person-flag-u:11"]').exists()).toBe(false);

            // late.r opens first, the lapsed grant on top.
            expect(wrapper.findAll('article')[0].attributes('data-testid')).toBe('grant-row-102');
            expect(wrapper.find('[data-testid="grant-status-101"]').text()).toBe('Ends 30NOV99');
            expect(wrapper.find('[data-testid="grant-status-102"]').text()).toBe('Lapsed since 31OCT26, renew to restore');
            expect(wrapper.find('[data-testid="renew-102"]').exists()).toBe(false);

            await wrapper.find('[data-testid="person-u:11"]').trigger('click');
            expect(wrapper.find('[data-testid="grant-status-104"]').text()).toBe('No end');
        });

        it('offers quick picks for the end date only once a mode is chosen', async () => {
            const wrapper = mount(StaffGrants, { props: { grants: GRANTS, units: UNITS, users: USERS, isAdmin: true } });
            await openForm(wrapper);
            expect(wrapper.find('[data-testid="grant-date"]').exists()).toBe(false);

            await wrapper.find('[data-testid="grant-mode"]').setValue('renew');
            expect(wrapper.find('[data-testid="grant-preset-30"]').exists()).toBe(true);
            await wrapper.find('[data-testid="grant-preset-7"]').trigger('click');
            expect(wrapper.find('[data-testid="grant-hint"]').text()).toMatch(/^Stops working after 23 59Z on \d{2}[A-Z]{3}\d{2} until someone renews it\.$/);
            // The chosen preset is marked, for the eye and for a screen reader.
            expect(wrapper.find('[data-testid="grant-preset-7"]').attributes('aria-pressed')).toBe('true');
            expect(wrapper.find('[data-testid="grant-preset-7"]').attributes('data-variant')).toBe('primary');
            expect(wrapper.find('[data-testid="grant-preset-30"]').attributes('aria-pressed')).toBe('false');
        });

        it('renews a lapsing grant in place by its period, with a reason', async () => {
            postSpy = vi.fn();
            const wrapper = mount(StaffGrants, { props: { grants: DATED, units: UNITS, users: USERS, isAdmin: true } });

            expect(wrapper.find('[data-testid="renew-102"]').text()).toBe('Renew 30 days');
            await wrapper.find('[data-testid="renew-102"]').trigger('click');
            const form = wrapper.find('[data-testid="grant-row-102"] [data-testid="edit-form"]');
            expect(form.text()).toContain('With no date it moves on by 30 days from today and works again at once.');
            expect(wrapper.find('[data-testid="edit-mode"]').element.value).toBe('renew');
            expect(wrapper.find('[data-testid="submit-edit"]').element.disabled).toBe(true);

            await typeIn(wrapper, 'edit-reason', 'still on staff');
            expect(wrapper.find('[data-testid="submit-edit"]').text()).toBe('Renew grant');
            await form.trigger('submit');
            expect(postSpy.mock.calls[0][0]).toBe('/settings/staff-grants/102/renew');
            expect(postSpy.mock.calls[0][1]).toEqual({ ends_on: null, reason: 'still on staff' });
        });

        it('renews to a picked date, and changes the end instead when another mode is picked', async () => {
            postSpy = vi.fn();
            patchSpy = vi.fn();
            const wrapper = mount(StaffGrants, { props: { grants: DATED, units: UNITS, users: USERS, isAdmin: true } });

            await wrapper.find('[data-testid="renew-102"]').trigger('click');
            await wrapper.find('[data-testid="edit-ends-on"]').setValue('2099-01-31');
            await typeIn(wrapper, 'edit-reason', 'one more month');
            await wrapper.find('[data-testid="edit-form"]').trigger('submit');
            expect(postSpy.mock.calls[0][1]).toEqual({ ends_on: '2099-01-31', reason: 'one more month' });

            await wrapper.find('[data-testid="edit-mode"]').setValue('none');
            expect(wrapper.find('[data-testid="submit-edit"]').text()).toBe('Save end date');
            await wrapper.find('[data-testid="edit-form"]').trigger('submit');
            expect(patchSpy).toHaveBeenCalledWith('/settings/staff-grants/102', { mode: 'none', ends_on: null, reason: 'one more month' }, expect.objectContaining({ preserveScroll: true }));
        });

        it('changes an end date in place, closing on success, with a refusal in plain words', async () => {
            patchSpy = vi.fn();
            const wrapper = mount(StaffGrants, { props: { grants: DATED, units: UNITS, users: USERS, isAdmin: true } });

            await wrapper.find('[data-testid="edit-101"]').trigger('click');
            const form = wrapper.find('[data-testid="grant-row-101"] [data-testid="edit-form"]');
            expect(wrapper.find('[data-testid="edit-mode"]').element.value).toBe('ends');
            expect(wrapper.find('[data-testid="edit-ends-on"]').element.value).toBe('2099-11-30');
            await typeIn(wrapper, 'edit-reason', 'longer tour');
            await form.trigger('submit');
            expect(patchSpy.mock.calls[0][0]).toBe('/settings/staff-grants/101');
            expect(patchSpy.mock.calls[0][1]).toEqual({ mode: 'ends', ends_on: '2099-11-30', reason: 'longer tour' });

            patchSpy.mock.calls[0][2].onHttpException({ status: 500 });
            await nextTick();
            expect(wrapper.find('[data-testid="edit-error"]').text()).toBe('The end date was not saved (error 500). Try again.');

            patchSpy.mock.calls[0][2].onSuccess();
            await nextTick();
            expect(wrapper.find('[data-testid="edit-form"]').exists()).toBe(false);
        });
    });
});
