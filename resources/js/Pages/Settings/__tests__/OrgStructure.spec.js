import { afterEach, describe, it, expect, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import OrgStructure from '../OrgStructure.vue';
import { chooseSearch, searchLabels, searchSelect } from '@/testing/searchSelect';

// `useForm` needs a real Inertia page context; stub the adapter surface this page touches
// while keeping enough behaviour to assert the submit call it makes (Story 1.8 AC #2, #5;
// Story 1.9 AC #1, #2, #4). The page calls `useForm` twice (add-node form, edit form) — tell
// them apart by their distinct initial shape (`type` only exists on the add form).
const addSubmit = vi.fn();
const editSubmit = vi.fn();
let deleteSpy = vi.fn();
let postSpy = vi.fn();
let addFormState = { type: 'battalion', parent_id: null, ordinal: '', processing: false, errors: {} };
let editFormState = { name: '', callsign: '', parent_id: null, processing: false, errors: {} };

const toastSuccess = vi.fn();
const toastError = vi.fn();
vi.mock('vue-sonner', () => ({ toast: { success: (...a) => toastSuccess(...a), error: (...a) => toastError(...a) } }));

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    // `<Head>` needs a real Inertia app instance (it injects the head-manager on setup),
    // which this unit test deliberately doesn't stand up — stub it to a no-op like the rest
    // of the adapter surface this page touches.
    Head: { template: '<head></head>' },
    router: { delete: (...args) => deleteSpy(...args), post: (...args) => postSpy(...args) },
    useForm: (initial) => ('type' in initial
        ? { ...addFormState, post: addSubmit, reset: vi.fn(), clearErrors: vi.fn() }
        : { ...editFormState, patch: editSubmit, clearErrors: vi.fn() }),
}));

const UNITS = [
    { id: 1, parent_id: null, type: 'regiment', name: '7th Cavalry Regiment', callsign: null, path: '1/', trooper_count: 0 },
    { id: 2, parent_id: 1, type: 'battalion', name: '2nd Battalion', callsign: '2-7', path: '1/2/', trooper_count: 0 },
];

describe('Settings/OrgStructure', () => {
    const deleteDialog = () => document.body.querySelector('[data-testid="delete-dialog"]');
    const inDialog = (testid) => document.body.querySelector(`[data-testid="${testid}"]`);
    const mountAttached = () => mount(OrgStructure, { props: { units: UNITS, isAdmin: true }, attachTo: document.body });

    it('renders every unit in the tree', () => {
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false } });

        expect(wrapper.text()).toContain('7th Cavalry Regiment');
        expect(wrapper.text()).toContain('2nd Battalion');
    });

    it('hides the add-node control for a non-Admin (AC #5 — UI mirrors the server gate)', () => {
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false } });

        expect(wrapper.find('[data-testid="add-unit-form"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="add-unit-open"]').exists()).toBe(false);
    });

    it('opens Add unit in its own dialog, apart from the details panel, from a button named for where the unit goes', async () => {
        const wrapper = mountAttached();

        expect(inDialog('add-unit-form')).toBeNull();
        expect(wrapper.find('[data-testid="add-unit-open"]').text()).toBe('Add a battalion under 7th Cavalry Regiment');

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        expect(wrapper.find('[data-testid="add-unit-open"]').text()).toBe('Add under it');
        expect(wrapper.find('[data-testid="add-unit-open"]').attributes('title')).toBe('Add a company under 2nd Battalion');

        await wrapper.find('[data-testid="add-unit-open"]').trigger('click');
        await flushPromises();
        expect(inDialog('add-unit-dialog').textContent).toContain('Add a unit');
        expect(wrapper.find('[data-testid="add-unit-form"]').exists()).toBe(false);
        expect(inDialog('add-unit-dialog').querySelector('#edit-name')).toBeNull();

        inDialog('add-unit-cancel').click();
        await flushPromises();
        expect(inDialog('add-unit-form')).toBeNull();
        wrapper.unmount();
    });

    it("lists the unit's own fields before its nickname, and both before Add unit", async () => {
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        const html = wrapper.html();

        // Add sits with the unit's actions in its header, above the lines; the name form comes before the nickname.
        expect(html.indexOf('data-testid="add-unit-open"')).toBeLessThan(html.indexOf('data-testid="edit-unit-form"'));
        expect(html.indexOf('data-testid="edit-unit-form"')).toBeLessThan(html.indexOf('data-testid="label-form"'));
        expect(wrapper.find('label[for="edit-label"]').text()).toBe('Nickname');
    });

    it("shows a battalion's accountability and, read only, what the units under it use, each linked to its Admin tab", async () => {
        const choices = [{ key: 'sp_own_unit', label: 'Section practice in own unit' }, { key: 'ftx', label: 'FTX' }];
        const battalionAccountability = {
            2: {
                unitId: 2, type: 'battalion', kind: 'staff', options: ['sp_own_unit'], source: 'own', from: null, choices, canEdit: false,
                units: [
                    { id: 3, label: 'A/2-7', type: 'company', options: ['sp_own_unit', 'ftx'], source: 'default' },
                    { id: 5, label: '1/1/A/2-7', type: 'section', options: ['sp_own_unit'], source: 'own' },
                ],
            },
        };
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false, battalionAccountability } });

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');

        expect(wrapper.text()).toContain('What counts for Battalion HQ accountability');
        const company = wrapper.get('[data-testid="accountability-under-unit-3"]');
        expect(company.text()).toContain('A/2-7 (default): Section practice in own unit, FTX');
        expect(company.get('a').attributes('href')).toBe('/roster/3?view=admin');
        expect(wrapper.get('[data-testid="accountability-under-section"]').text()).toContain('Section makeups (1)');
        expect(wrapper.find('[data-testid="accountability-under-platoon"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="accountability-under-unit-5"]').text()).toContain('(set)');
    });

    it('opens the unit named in ?unit=, as the template preview links here (07DEC26)', async () => {
        window.history.replaceState({}, '', '/settings/org-structure?unit=2');
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false } });
        await flushPromises();
        window.history.replaceState({}, '', '/');

        expect(wrapper.find('[data-testid="detail-panel"]').text()).toContain('2nd Battalion');
    });

    it('unfolds the Name line with the nickname form for an Admin opening ?unit=', async () => {
        window.history.replaceState({}, '', '/settings/org-structure?unit=2');
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });
        await flushPromises();
        window.history.replaceState({}, '', '/');

        expect(wrapper.get('[data-testid="edit-line-name"]').attributes('aria-expanded')).toBe('true');
        expect(wrapper.get('[data-testid="editor-name"]').isVisible()).toBe(true);
    });

    it('shows the detail panel for the selected unit', async () => {
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false } });

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');

        expect(wrapper.find('[data-testid="detail-panel"]').text()).toContain('2nd Battalion');
        expect(wrapper.find('[data-testid="detail-panel"]').text()).toContain('2-7');
    });

    it('keeps the details in view beside the tree, and brings them into view below it on a narrow screen', async () => {
        const matchMedia = window.matchMedia;
        window.matchMedia = vi.fn(() => ({ matches: false }));
        const scrollIntoView = vi.fn();
        const original = Element.prototype.scrollIntoView;
        Element.prototype.scrollIntoView = scrollIntoView;
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false }, attachTo: document.body });

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-testid="detail-panel"]').classes()).toEqual(expect.arrayContaining(['lg:sticky', 'lg:overflow-y-auto']));
        expect(scrollIntoView).toHaveBeenCalledOnce();

        // Beside the tree (wide screen) the sticky details are already in view: nothing scrolls the page.
        window.matchMedia = vi.fn(() => ({ matches: true }));
        await wrapper.find('[data-testid="unit-row-1"]').trigger('click');
        await flushPromises();

        expect(scrollIntoView).toHaveBeenCalledOnce();
        wrapper.unmount();
        window.matchMedia = matchMedia;
        Element.prototype.scrollIntoView = original;
    });

    // AC #3: the tree must be collapsible. This is `OrgTreeNode`'s entire reason to exist, so
    // its toggle behaviour is asserted from the page that actually wires `collapsed` through.
    it('collapses and re-expands a branch on caret click', async () => {
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false } });

        expect(wrapper.find('[data-testid="unit-row-2"]').exists()).toBe(true);

        await wrapper.find('[data-testid="unit-row-1"] button').trigger('click');
        expect(wrapper.find('[data-testid="unit-row-2"]').exists()).toBe(false);

        await wrapper.find('[data-testid="unit-row-1"] button').trigger('click');
        expect(wrapper.find('[data-testid="unit-row-2"]').exists()).toBe(true);
    });

    it('starts with every unit open, and folds or opens them all from one control (11DEC26)', async () => {
        const units = [
            ...UNITS,
            { id: 3, parent_id: 2, type: 'company', name: 'Alpha Company', callsign: 'A/2-7', path: '1/2/3/', trooper_count: 4 },
            { id: 4, parent_id: 3, type: 'platoon', name: '1st Platoon', callsign: '1/A/2-7', path: '1/2/3/4/', trooper_count: 4 },
            { id: 5, parent_id: 1, type: 'battalion', name: '3rd Battalion', callsign: '3-7', path: '1/5/', trooper_count: 2 },
            { id: 6, parent_id: 5, type: 'company', name: 'Bravo Company', callsign: 'B/3-7', path: '1/5/6/', trooper_count: 2 },
        ];
        const wrapper = mount(OrgStructure, { props: { units, isAdmin: false } });

        for (const id of [2, 3, 4, 5, 6]) expect(wrapper.find(`[data-testid="unit-row-${id}"]`).exists()).toBe(true);
        const fold = wrapper.get('[data-testid="tree-fold-all"]');
        expect(fold.text()).toBe('Collapse all');

        await fold.trigger('click');
        // The regiment stays open, so its battalions still show; everything under them folds.
        expect(wrapper.find('[data-testid="unit-row-2"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="unit-row-5"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="unit-row-3"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="unit-row-6"]').exists()).toBe(false);
        expect(fold.text()).toBe('Expand all');

        await fold.trigger('click');
        expect(wrapper.find('[data-testid="unit-row-4"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="unit-row-6"]').exists()).toBe(true);
    });

    // The single most breakable behaviour on this page is the write — assert the submit path
    // is actually wired to the server route, not just that the form renders.
    it('submits the add-node form to the org-structure store route', async () => {
        addFormState = { type: 'battalion', parent_id: 1, ordinal: '3', processing: false, errors: {} };
        const wrapper = mountAttached();

        await wrapper.find('[data-testid="add-unit-open"]').trigger('click');
        await flushPromises();
        inDialog('add-unit-form').dispatchEvent(new Event('submit'));
        wrapper.unmount();

        expect(addSubmit).toHaveBeenCalledWith('/settings/org-structure', expect.objectContaining({ onSuccess: expect.any(Function) }));
    });

    it('says why an add was refused instead of showing the raw error page', async () => {
        toastError.mockReset();
        const wrapper = mountAttached();

        await wrapper.find('[data-testid="add-unit-open"]').trigger('click');
        await flushPromises();
        inDialog('add-unit-form').dispatchEvent(new Event('submit'));
        wrapper.unmount();

        expect(addSubmit.mock.lastCall[1].onHttpException({ status: 403 })).toBe(false);
        expect(toastError).toHaveBeenCalledWith('The unit was not added. You are not allowed to do that; reload the page, or exit view as first.');
    });

    it('selects the new unit after an add and shows empty units so it does not vanish', async () => {
        addFormState = { type: 'battalion', parent_id: 1, ordinal: '', processing: false, errors: {} };
        toastSuccess.mockReset();
        addSubmit.mockReset();
        const wrapper = mountAttached();

        await wrapper.find('[data-testid="add-unit-open"]').trigger('click');
        await flushPromises();
        const select = inDialog('add-ordinal');
        select.value = '3';
        select.dispatchEvent(new Event('change'));
        await flushPromises();
        inDialog('add-unit-form').dispatchEvent(new Event('submit'));

        // The Inertia reload brings the new, empty unit in with the page props before `onSuccess` runs.
        const added = { id: 3, parent_id: 1, type: 'battalion', name: '3rd Battalion', callsign: '3-7', path: '1/3/', trooper_count: 0, empty: true };
        await wrapper.setProps({ units: [...UNITS, added] });
        addSubmit.mock.lastCall[1].onSuccess();
        await flushPromises();

        expect(toastSuccess).toHaveBeenCalledWith('Added 3rd Battalion (3-7). Empty units are now shown.');
        expect(wrapper.find('[data-testid="show-empty"]').attributes('data-state')).toBe('checked');
        expect(wrapper.find('[data-testid="unit-row-3"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="detail-panel"]').text()).toContain('3rd Battalion');
        wrapper.unmount();
    });

    it('never hides the selected unit for being empty', async () => {
        const units = [...UNITS, { id: 3, parent_id: 1, type: 'battalion', name: '3rd Battalion', callsign: '3-7', path: '1/3/', trooper_count: 0, empty: true }];
        const wrapper = mount(OrgStructure, { props: { units, isAdmin: true } });
        expect(wrapper.find('[data-testid="unit-row-3"]').exists()).toBe(false);

        await wrapper.find('[data-testid="show-empty"]').trigger('click');
        await wrapper.find('[data-testid="unit-row-3"]').trigger('click');
        await wrapper.find('[data-testid="show-empty"]').trigger('click');

        expect(wrapper.find('[data-testid="unit-row-3"]').exists()).toBe(true);
    });

    it('renders a server-side validation error next to its field', async () => {
        addFormState = {
            type: 'section',
            parent_id: null,
            ordinal: '',
            processing: false,
            errors: { type: 'A section cannot be placed under a regiment.' },
        };
        const wrapper = mountAttached();
        await wrapper.find('[data-testid="add-unit-open"]').trigger('click');
        await flushPromises();

        expect(inDialog('error-type').textContent).toBe('A section cannot be placed under a regiment.');
        wrapper.unmount();
    });

    // Story 1.9 AC #1, #2 — the detail panel becomes an editable form for an Admin, pre-filled
    // from the selected unit (the `watch(selectedUnit, ...)` in OrgStructure.vue).
    it('shows editable name/callsign fields for an Admin, pre-filled with the unit\'s current values', async () => {
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');

        expect(wrapper.find('[data-testid="edit-unit-form"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="edit-name"]').element.value).toBe('2nd Battalion');
        expect(wrapper.find('[data-testid="edit-callsign"]').element.value).toBe('2-7');
    });

    it('keeps the detail panel read-only for a non-Admin (AC #5 — UI mirrors the server gate)', async () => {
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false } });

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');

        expect(wrapper.find('[data-testid="edit-unit-form"]').exists()).toBe(false);
    });

    it('submits the edit form to the update route for the selected unit', async () => {
        editFormState = { name: '2nd Battalion', callsign: '2-7', parent_id: 1, processing: false, errors: {} };
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        await wrapper.find('[data-testid="edit-unit-form"]').trigger('submit');

        expect(editSubmit).toHaveBeenCalledWith('/settings/org-structure/2', expect.objectContaining({ preserveScroll: true }));
    });

    it('says why an edit failed instead of showing the raw error page', async () => {
        toastError.mockReset();
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        await wrapper.find('[data-testid="edit-unit-form"]').trigger('submit');

        expect(editSubmit.mock.lastCall[1].onHttpException({ status: 500 })).toBe(false);
        expect(toastError).toHaveBeenCalledWith('The unit was not saved (error 500). Try again.');
    });

    it('renders a server-side validation error on the edit form', async () => {
        editFormState = {
            name: '2nd Battalion',
            callsign: '2-7',
            parent_id: 1,
            processing: false,
            errors: { parent_id: 'Cannot move "2nd Battalion" under itself.' },
        };
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');

        expect(wrapper.find('[data-testid="edit-error-parent_id"]').text()).toBe('Cannot move "2nd Battalion" under itself.');
    });

    // Story 1.9 AC #4: delete asks for confirmation, in the app's dialog, before dispatching the request.
    it('asks for confirmation in a dialog and calls router.delete when deleting from the detail panel', async () => {
        deleteSpy = vi.fn();
        const wrapper = mountAttached();

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        await wrapper.find('[data-testid="delete-unit"]').trigger('click');
        await flushPromises();

        expect(deleteDialog().textContent).toContain('Delete 2nd Battalion?');
        expect(deleteSpy).not.toHaveBeenCalled();

        inDialog('delete-dialog-confirm').click();
        await flushPromises();

        expect(deleteSpy).toHaveBeenCalledWith('/settings/org-structure/2', expect.objectContaining({ preserveScroll: true }));
        wrapper.unmount();
    });

    // A blocked delete (remaining children) 422s with `errors.delete`: the message must
    // actually reach the page, or a refused delete looks like nothing happened at all.
    it('shows the server\'s reason inside the dialog when a delete is refused', async () => {
        deleteSpy = vi.fn((url, { onError }) => onError({ delete: 'Cannot delete "2nd Battalion": it still has units under it.' }));
        const wrapper = mountAttached();

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        await wrapper.find('[data-testid="delete-unit"]').trigger('click');
        await flushPromises();
        inDialog('delete-dialog-confirm').click();
        await flushPromises();

        expect(inDialog('delete-dialog-error').textContent).toBe('Cannot delete "2nd Battalion": it still has units under it.');
        wrapper.unmount();
        deleteSpy = vi.fn();
    });

    it('says in plain words why a delete failed on an HTTP error, instead of the raw error page', async () => {
        let handled;
        deleteSpy = vi.fn((url, { onHttpException }) => {
            handled = onHttpException({ status: 419 });
        });
        const wrapper = mountAttached();

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        await wrapper.find('[data-testid="delete-unit"]').trigger('click');
        await flushPromises();
        inDialog('delete-dialog-confirm').click();
        await flushPromises();

        expect(handled).toBe(false);
        expect(inDialog('delete-dialog-error').textContent).toBe('The unit was not deleted. Your session expired; reload the page and try again.');
        wrapper.unmount();
        deleteSpy = vi.fn();
    });

    it('does not delete when the dialog is cancelled', async () => {
        deleteSpy = vi.fn();
        const wrapper = mountAttached();

        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        await wrapper.find('[data-testid="delete-unit"]').trigger('click');
        await flushPromises();
        [...deleteDialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Cancel').click();
        await flushPromises();

        expect(deleteSpy).not.toHaveBeenCalled();
        expect(deleteDialog()).toBeNull();
        wrapper.unmount();
    });

    // The rows carry no tools (Story 10.20): the selected unit's header holds Add, Deactivate and Delete, and its lines
    // the edits, each for an Admin only.
    it('puts no tools on the tree rows, and the unit\'s edits on its own lines for an Admin only', async () => {
        const adminWrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });
        expect(adminWrapper.find('[data-testid="tool-edit-2"]').exists()).toBe(false);
        expect(adminWrapper.find('[data-testid="tool-add-2"]').exists()).toBe(false);
        expect(adminWrapper.find('[data-testid="tool-delete-2"]').exists()).toBe(false);
        await adminWrapper.find('[data-testid="unit-row-2"]').trigger('click');
        for (const line of ['under', 'name']) expect(adminWrapper.find(`[data-testid="edit-line-${line}"]`).exists()).toBe(true);
        expect(adminWrapper.find('[data-testid="delete-unit"]').exists()).toBe(true);

        const nonAdminWrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false } });
        await nonAdminWrapper.find('[data-testid="unit-row-2"]').trigger('click');
        expect(nonAdminWrapper.find('[data-testid="edit-line-under"]').exists()).toBe(false);
        expect(nonAdminWrapper.find('[data-testid="edit-line-name"]').exists()).toBe(false);
        expect(nonAdminWrapper.find('[data-testid="delete-unit"]').exists()).toBe(false);
        expect(nonAdminWrapper.get('[data-testid="detail-name"]').text()).toBe('2nd Battalion');
        expect(nonAdminWrapper.get('[data-testid="detail-callsign"]').text()).toBe('2-7');
    });

    it('gives the root no move: it has nothing to sit under', async () => {
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

        await wrapper.find('[data-testid="unit-row-1"]').trigger('click');
        expect(wrapper.find('[data-testid="edit-line-under"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="detail-parent"]').text()).toBe('None, this is the root');
    });

    it('hides the detail panel\'s delete button for the root, matching the tree\'s tools', async () => {
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

        await wrapper.find('[data-testid="unit-row-1"]').trigger('click');

        expect(wrapper.find('[data-testid="delete-unit"]').exists()).toBe(false);
    });

    it('pre-fills the add-node form from the selected unit\'s Add', async () => {
        const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

        // Battalion (id 2) has no children yet, so its Add adds a Company under it.
        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');

        expect(wrapper.vm.form.type).toBe('company');
        expect(wrapper.vm.form.parent_id).toBe(2);
    });

    // Story 2.9 — import from the Cav position groups.
    describe('import from Cav roster', () => {
        it('hides the import action for a non-Admin', () => {
            const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false } });

            expect(wrapper.find('[data-testid="import-from-cav"]').exists()).toBe(false);
        });

        it('posts to the import route when an Admin clicks it', async () => {
            postSpy = vi.fn();
            const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

            await wrapper.find('[data-testid="import-from-cav"]').trigger('click');

            expect(postSpy).toHaveBeenCalledWith('/settings/org-structure/import', {}, expect.objectContaining({ preserveScroll: true }));
            expect(wrapper.find('[data-testid="import-from-cav"]').text()).toBe('Importing');
            expect(wrapper.find('[data-testid="import-from-cav"]').attributes('disabled')).toBeDefined();
        });

        it('shows the server error when the import is refused, and re-enables the button', async () => {
            postSpy = vi.fn((url, data, { onError, onFinish }) => {
                onError({ import: 'Could not read the Cav position groups: down.' });
                onFinish();
            });
            const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

            await wrapper.find('[data-testid="import-from-cav"]').trigger('click');

            expect(wrapper.find('[data-testid="import-error"]').text()).toBe('Could not read the Cav position groups: down.');
            expect(wrapper.find('[data-testid="import-from-cav"]').attributes('disabled')).toBeUndefined();
        });

        it('says in plain words when the import is refused for too many requests, instead of the raw error page', async () => {
            let handled;
            postSpy = vi.fn((url, data, { onHttpException, onFinish }) => {
                handled = onHttpException({ status: 429 });
                onFinish();
            });
            const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

            await wrapper.find('[data-testid="import-from-cav"]').trigger('click');

            expect(handled).toBe(false);
            expect(wrapper.find('[data-testid="import-error"]').text()).toBe('The import did not run. Too many requests; wait a minute and try again.');
            expect(wrapper.find('[data-testid="import-from-cav"]').attributes('disabled')).toBeUndefined();
        });

        it('reports how many nodes and mappings were created, and what was skipped', () => {
            const wrapper = mount(OrgStructure, {
                props: {
                    units: UNITS,
                    isAdmin: true,
                    importResult: { unitsCreated: 31, mappingsCreated: 29, skippedTitles: ['Section Leader 3/2/C/1-7'] },
                },
            });

            const text = wrapper.find('[data-testid="import-result"]').text();
            expect(text).toContain('31 nodes');
            expect(text).toContain('29 placement mappings');
            expect(text).toContain('1 position title skipped');
            expect(text).toContain('Section Leader 3/2/C/1-7');
        });

        it('reports existing mappings that now disagree with Cav', () => {
            const wrapper = mount(OrgStructure, {
                props: { units: UNITS, isAdmin: true, importResult: { unitsCreated: 0, mappingsCreated: 0, mappingsDiffering: 2, skippedTitles: [] } },
            });

            expect(wrapper.find('[data-testid="import-result"]').text()).toContain('2 existing mappings point at a different unit');
        });

        it('reports the mappings it moved to where Cav now lists the billet', () => {
            const wrapper = mount(OrgStructure, {
                props: { units: UNITS, isAdmin: true, importResult: { unitsCreated: 0, mappingsCreated: 0, mappingsRepointed: 3, mappingsDiffering: 0, skippedTitles: [] } },
            });

            const text = wrapper.find('[data-testid="import-result"]').text();
            expect(text).toContain('3 mappings moved to the unit the Cav now lists');
            expect(text).not.toContain('existing mapping');
        });

        // Story 1.16 adds command-billet mapping counts to the same flash. They appear only when
        // the server sends them, so this page works on either side of that change.
        it('reports command-billet mappings created, repointed and removed when the server sends them', () => {
            const wrapper = mount(OrgStructure, {
                props: {
                    units: UNITS,
                    isAdmin: true,
                    importResult: {
                        unitsCreated: 0,
                        mappingsCreated: 0,
                        skippedTitles: [],
                        commandMappingsCreated: 4,
                        commandMappingsRepointed: 1,
                        commandMappingsRemoved: 2,
                    },
                },
            });

            const text = wrapper.find('[data-testid="import-result"]').text();
            expect(text).toContain('4 command mappings created');
            expect(text).toContain('1 repointed');
            expect(text).toContain('2 removed');
        });

        it('says nothing about command mappings when the server does not send them', () => {
            const wrapper = mount(OrgStructure, {
                props: { units: UNITS, isAdmin: true, importResult: { unitsCreated: 1, mappingsCreated: 1, skippedTitles: [] } },
            });

            expect(wrapper.find('[data-testid="import-result"]').text()).not.toContain('command');
        });

        it('falls back to the first server error when there is no import key', async () => {
            postSpy = vi.fn((url, data, { onError, onFinish }) => {
                onError({ other: 'Something else went wrong.' });
                onFinish();
            });
            const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true } });

            await wrapper.find('[data-testid="import-from-cav"]').trigger('click');

            expect(wrapper.find('[data-testid="import-error"]').text()).toBe('Something else went wrong.');
        });

        it('omits the skipped line when nothing was skipped', () => {
            const wrapper = mount(OrgStructure, {
                props: { units: UNITS, isAdmin: true, importResult: { unitsCreated: 0, mappingsCreated: 0, mappingsDiffering: 0, skippedTitles: [] } },
            });

            expect(wrapper.find('[data-testid="import-result"]').text()).not.toContain('skipped');
            expect(wrapper.find('[data-testid="import-result"]').text()).not.toContain('different section');
        });
    });

    it('says how many troopers a unit counts in its header, and how many the regiment counts in the page\'s', async () => {
        const units = [
            { id: 1, parent_id: null, type: 'regiment', name: '7th Cavalry Regiment', callsign: null, path: '1/', trooper_count: 1 },
            { id: 2, parent_id: 1, type: 'battalion', name: '2nd Battalion', callsign: '2-7', path: '1/2/', trooper_count: 0 },
        ];
        const wrapper = mount(OrgStructure, { props: { units, isAdmin: false } });

        expect(wrapper.text()).toContain('1 trooper in 2 units shown');
        await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
        expect(wrapper.get('[data-testid="detail-panel"] header').text()).toContain('0 troopers');
    });

    // Story 2.6: troopers the roster sync could not place. Since Story 10.20 they are placed on the roster's Unplaced
    // view (Story 10.7); the inbox here counts them and links there.
    describe('Needs a look', () => {
        const trooper = (id) => ({ id, cav_id: id, username: `Doe${id}.J`, rank: 'PFC', mos: '11B', billet: 'Rifleman', position_id: id });
        const billets = { byUnit: {}, conflicts: [], conflictsByUnit: {}, catalog: [], renamed: [], new: [] };

        it('opens on its own while no unit is chosen, with the count beside its row', () => {
            const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true, billets, unplacedTroopers: [trooper(1), trooper(2)], unplacedTotal: 250, inactivePlaced: [] } });

            expect(wrapper.get('[data-testid="needs-a-look-count"]').text()).toBe('250');
            expect(wrapper.get('[data-testid="unplaced-count"]').text()).toBe('250 troopers the roster sync could not place');
            expect(wrapper.get('[data-testid="unplaced-link"]').attributes('href')).toBe('/roster?show=unplaced');
            expect(wrapper.find('[data-testid="unplaced-trooper"]').exists()).toBe(false);
        });

        it('gives way to a unit when one is chosen, and comes back from its row', async () => {
            const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true, billets, unplacedTroopers: [trooper(1)], unplacedTotal: 1, inactivePlaced: [] } });

            await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
            expect(wrapper.find('[data-testid="org-inbox"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="detail-panel"]').exists()).toBe(true);

            await wrapper.find('[data-testid="needs-a-look"]').trigger('click');
            expect(wrapper.find('[data-testid="org-inbox"]').exists()).toBe(true);
            expect(wrapper.get('[data-testid="unit-row-2"]').attributes('aria-selected')).toBe('false');
        });

        it('says so when everyone is placed, and waits for a unit to be chosen', () => {
            const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: true, billets, unplacedTroopers: [], unplacedTotal: 0, inactivePlaced: [] } });

            expect(wrapper.get('[data-testid="needs-a-look-count"]').text()).toBe('0');
            expect(wrapper.find('[data-testid="org-inbox"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="detail-empty"]').exists()).toBe(true);
        });

        it('is not there for anyone but an Admin', () => {
            const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false } });

            expect(wrapper.find('[data-testid="needs-a-look"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="org-inbox"]').exists()).toBe(false);
        });

        it('says why nobody can be placed while the chain of command is empty, beside the import', () => {
            const wrapper = mount(OrgStructure, { props: { units: [], isAdmin: true, unplacedTroopers: [trooper(1)], unplacedTotal: 1 } });

            expect(wrapper.find('[data-testid="first-run"]').exists()).toBe(true);
            expect(wrapper.get('[data-testid="unplaced-hint"]').text()).toContain('The chain of command is empty');
        });
    });

    describe('find a unit', () => {
        const TREE = [
            ...UNITS,
            { id: 10, parent_id: 2, type: 'company', name: 'Alpha Company', callsign: 'A/2-7', path: '1/2/10/', trooper_count: 0 },
            { id: 11, parent_id: 10, type: 'platoon', name: '1st Platoon', callsign: 'Nightriders', path: '1/2/10/11/', trooper_count: 0 },
            { id: 12, parent_id: 11, type: 'section', name: '1st Squad', callsign: 'Nightriders-1', path: '1/2/10/11/12/', trooper_count: 6 },
        ];

        let wrapper;
        afterEach(() => {
            wrapper?.unmount();
            vi.useRealTimers();
        });

        function mountTree(props = {}) {
            wrapper = mount(OrgStructure, { props: { units: TREE, isAdmin: false, ...props }, attachTo: document.body });
            return wrapper;
        }

        async function type(text) {
            const input = wrapper.find('[data-testid="unit-search-input"]');
            await input.trigger('focus');
            await input.setValue(text);
            return input;
        }

        it('is a labelled combobox tied to its list of matches', () => {
            mountTree();
            const input = wrapper.find('[data-testid="unit-search-input"]');

            expect(input.attributes('role')).toBe('combobox');
            expect(input.attributes('aria-controls')).toBe('unit-search-results');
            expect(input.attributes('aria-expanded')).toBe('false');
            expect(wrapper.find('label[for="unit-search"]').text()).toContain('Find a unit');
        });

        it('stays at the top of the explorer before any unit is imported', () => {
            mountTree({ units: [] });

            expect(wrapper.find('[data-testid="unit-search"]').exists()).toBe(true);
        });

        it('lists matches by name or callsign with the units above them', async () => {
            mountTree();
            const input = await type('NIGHT');

            expect(input.attributes('aria-expanded')).toBe('true');
            const options = wrapper.findAll('[role="option"]');
            expect(options.map((o) => o.attributes('id'))).toEqual(['unit-search-option-11', 'unit-search-option-12']);
            expect(options[1].text()).toContain('1st Squad');
            expect(options[1].text()).toContain('Nightriders-1');
            expect(options[1].text()).toContain('2nd Battalion / Alpha Company / 1st Platoon');
            expect(wrapper.find('[data-testid="unit-search-status"]').text()).toBe('2 units match');
        });

        it('says so when nothing matches', async () => {
            mountTree();
            await type('zulu');

            expect(wrapper.findAll('[role="option"]')).toHaveLength(0);
            expect(wrapper.find('[data-testid="unit-search-empty"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="unit-search-status"]').text()).toBe('No units match');
        });

        it('moves the active match with the arrow keys and wraps around', async () => {
            mountTree();
            const input = await type('night');

            expect(input.attributes('aria-activedescendant')).toBe('unit-search-option-11');
            await input.trigger('keydown', { key: 'ArrowDown' });
            expect(input.attributes('aria-activedescendant')).toBe('unit-search-option-12');
            expect(wrapper.find('#unit-search-option-12').attributes('aria-selected')).toBe('true');
            await input.trigger('keydown', { key: 'ArrowDown' });
            expect(input.attributes('aria-activedescendant')).toBe('unit-search-option-11');
            await input.trigger('keydown', { key: 'ArrowUp' });
            expect(input.attributes('aria-activedescendant')).toBe('unit-search-option-12');
        });

        it('on Enter opens the collapsed branches above the match, selects it and focuses its row', async () => {
            mountTree();
            // Collapse the battalion: the squad is two levels under it and out of the tree.
            await wrapper.find('[data-testid="unit-row-2"] button').trigger('click');
            expect(wrapper.find('[data-testid="unit-row-12"]').exists()).toBe(false);

            const input = await type('squad');
            await input.trigger('keydown', { key: 'Enter' });
            await flushPromises();

            const row = wrapper.find('[data-testid="unit-row-12"]');
            expect(row.exists()).toBe(true);
            expect(row.attributes('aria-selected')).toBe('true');
            expect(document.activeElement).toBe(row.element);
            expect(wrapper.find('[data-testid="detail-panel"]').text()).toContain('1st Squad');
            expect(input.attributes('aria-expanded')).toBe('false');
        });

        it('highlights the picked row briefly', async () => {
            vi.useFakeTimers();
            mountTree();
            await type('alpha');
            await wrapper.find('[data-testid="unit-search-option-10"]').trigger('click');

            expect(wrapper.find('[data-testid="unit-row-10"]').attributes('data-highlighted')).toBe('true');
            vi.advanceTimersByTime(2000);
            await flushPromises();
            expect(wrapper.find('[data-testid="unit-row-10"]').attributes('data-highlighted')).toBeUndefined();
            expect(wrapper.find('[data-testid="unit-row-10"]').attributes('aria-selected')).toBe('true');
        });

        it('scrolls the picked row into view', async () => {
            mountTree();
            const scroll = vi.fn();
            const original = Element.prototype.scrollIntoView;
            Element.prototype.scrollIntoView = scroll;
            await type('alpha');
            await wrapper.find('[data-testid="unit-search-option-10"]').trigger('click');
            await flushPromises();

            expect(scroll.mock.contexts).toContain(wrapper.find('[data-testid="unit-row-10"]').element);
            Element.prototype.scrollIntoView = original;
        });

        it('closes the list on Escape, then clears the box on a second Escape', async () => {
            mountTree();
            const input = await type('alpha');

            await input.trigger('keydown', { key: 'Escape' });
            expect(input.attributes('aria-expanded')).toBe('false');
            expect(input.element.value).toBe('alpha');

            await input.trigger('keydown', { key: 'Escape' });
            expect(input.element.value).toBe('');
        });
    });

    describe('Undo add', () => {
        afterEach(() => vi.useRealTimers());

        const fresh = (minutes) => ({
            id: 3, parent_id: 2, type: 'company', name: 'Charlie Company', callsign: 'C/2-7', path: '1/2/3/', trooper_count: 0, empty: true,
            undo_add_until: new Date(Date.now() + minutes * 60000).toISOString(),
        });

        it('shows an Undo add button with the minutes left to the leader who added the unit, and ticks down', async () => {
            vi.useFakeTimers();
            vi.setSystemTime(new Date('2026-11-01T12:00:00Z'));
            const wrapper = mount(OrgStructure, { props: { units: [...UNITS, fresh(42)], isAdmin: false } });
            await wrapper.find('[data-testid="show-empty"]').trigger('click');
            await wrapper.find('[data-testid="unit-row-3"]').trigger('click');

            expect(wrapper.find('[data-testid="undo-add"]').text()).toBe('Undo add, 42 min left');

            vi.advanceTimersByTime(60000);
            await flushPromises();
            expect(wrapper.find('[data-testid="undo-add"]').text()).toBe('Undo add, 41 min left');

            vi.advanceTimersByTime(41 * 60000);
            await flushPromises();
            expect(wrapper.find('[data-testid="undo-add"]').exists()).toBe(false);
            wrapper.unmount();
        });

        it('has no Undo add button on a unit the viewer may not undo', async () => {
            const wrapper = mount(OrgStructure, { props: { units: UNITS, isAdmin: false } });
            await wrapper.find('[data-testid="unit-row-2"]').trigger('click');

            expect(wrapper.find('[data-testid="undo-add"]').exists()).toBe(false);
        });

        it('deletes the unit from the Undo add button and says so', async () => {
            deleteSpy = vi.fn();
            toastSuccess.mockReset();
            const wrapper = mount(OrgStructure, { props: { units: [...UNITS, fresh(30)], isAdmin: false } });
            await wrapper.find('[data-testid="show-empty"]').trigger('click');
            await wrapper.find('[data-testid="unit-row-3"]').trigger('click');
            await wrapper.find('[data-testid="undo-add"]').trigger('click');

            expect(deleteSpy).toHaveBeenCalledWith('/settings/org-structure/3', expect.any(Object));
            deleteSpy.mock.lastCall[1].onSuccess();
            expect(toastSuccess).toHaveBeenCalledWith('Removed Charlie Company (C/2-7).');
        });

        it('shows the server reason when an undo is refused', async () => {
            deleteSpy = vi.fn();
            toastError.mockReset();
            const wrapper = mount(OrgStructure, { props: { units: [...UNITS, fresh(30)], isAdmin: false } });
            await wrapper.find('[data-testid="show-empty"]').trigger('click');
            await wrapper.find('[data-testid="unit-row-3"]').trigger('click');
            await wrapper.find('[data-testid="undo-add"]').trigger('click');
            deleteSpy.mock.lastCall[1].onError({ delete: 'You can undo this for 60 minutes after adding it, while it is still empty.' });

            expect(toastError).toHaveBeenCalledWith('You can undo this for 60 minutes after adding it, while it is still empty.');
        });

        it('offers Undo on the success toast right after adding, which deletes the new unit', async () => {
            addFormState = { type: 'company', parent_id: 2, ordinal: '', processing: false, errors: {} };
            toastSuccess.mockReset();
            addSubmit.mockReset();
            deleteSpy = vi.fn();
            const units = UNITS.map((unit) => ({ ...unit, can_add_child: true }));
            const wrapper = mount(OrgStructure, { props: { units, isAdmin: false }, attachTo: document.body });

            await wrapper.find('[data-testid="unit-row-2"]').trigger('click');
            await wrapper.find('[data-testid="add-unit-open"]').trigger('click');
            await flushPromises();
            const select = inDialog('add-ordinal');
            select.value = 'C';
            select.dispatchEvent(new Event('change'));
            await flushPromises();
            inDialog('add-unit-form').dispatchEvent(new Event('submit'));

            await wrapper.setProps({ units: [...units, fresh(60)] });
            addSubmit.mock.lastCall[1].onSuccess();
            await flushPromises();

            const [message, options] = toastSuccess.mock.lastCall;
            expect(message).toBe('Added Charlie Company (C/2-7). Empty units are now shown.');
            expect(options.action.label).toBe('Undo');
            options.action.onClick();
            expect(deleteSpy).toHaveBeenCalledWith('/settings/org-structure/3', expect.any(Object));
            wrapper.unmount();
        });
    });
});
