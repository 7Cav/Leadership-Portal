import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { nextTick, reactive } from 'vue';
import Templates from '../Templates.vue';
import { chooseSearch, searchLabels, searchValue } from '@/testing/searchSelect';
import { EVENT_STRINGS, FILTERS, LISTS, ROW_FLAGS, ROW_STRINGS, TOP_STRINGS } from '@/lib/bbcode';

const post = vi.fn();
const toastError = vi.fn();
const toastSuccess = vi.fn();
const routerGet = vi.fn();
const routerPost = vi.fn();
let formState;
let createState;
const createPost = vi.fn();
const mockPage = { url: '/settings/templates', props: {} };

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    router: { get: (...args) => routerGet(...args), post: (...args) => routerPost(...args) },
    usePage: () => mockPage,
    useForm: (initial) => {
        // The page has two forms: the editor's, and the new-template dialog's (the one with a name).
        if ('name' in initial) {
            createState = reactive({ ...initial, processing: false, errors: {}, post: createPost, reset: vi.fn(), clearErrors: vi.fn() });

            return createState;
        }
        formState = reactive({ ...initial, processing: false, errors: {}, post, reset: vi.fn(), clearErrors: vi.fn() });

        return formState;
    },
}));

vi.mock('vue-sonner', () => ({ toast: { error: (...args) => toastError(...args), success: (...args) => toastSuccess(...args) } }));

afterEach(() => {
    mockPage.props = {};
    document.body.innerHTML = '';
    vi.unstubAllGlobals();
    post.mockReset();
    toastError.mockReset();
    toastSuccess.mockReset();
    routerGet.mockReset();
    routerPost.mockReset();
    createPost.mockReset();
});

const COMPANIES = [
    { id: 1, name: 'Echo Company', callsign: 'E/2-7' },
    { id: 2, name: 'Foxtrot Company', callsign: null },
];
const VERSION_2 = { id: 22, version: 2, body: '[B]second[/B]', createdAt: '2026-10-08T09:30:00+00:00', createdBy: 'Pike.S' };
const VERSION_1 = { id: 21, version: 1, body: '[B]first[/B]', createdAt: '2026-10-01T09:30:00+00:00', createdBy: 'Pike.S' };

const STARTER = '[B]{{unit}}[/B]{{#troopers}}{{name}}{{/troopers}}';

const TEMPLATES = [
    { id: 5, name: 'Regiment default', isRegimentDefault: true, enabled: true, isCompanyActive: false, version: 1 },
    { id: 7, name: 'Standard', isRegimentDefault: false, enabled: true, isCompanyActive: true, version: 2 },
    { id: 8, name: 'Training week', isRegimentDefault: false, enabled: false, isCompanyActive: false, version: 1 },
];

const props = (overrides = {}) => ({
    artifactType: { value: 'rollcall_bbcode', label: 'Roll call BBCode' },
    companies: COMPANIES,
    company: 1,
    templates: TEMPLATES,
    template: 7,
    canManage: true,
    canManageCompany: true,
    active: VERSION_2,
    history: [{ ...VERSION_2, isActive: true }, { ...VERSION_1, isActive: false }],
    maxBodyLength: 20000,
    starter: STARTER,
    isAdmin: true,
    ...overrides,
});

const page = (overrides = {}) => mount(Templates, { props: props(overrides), attachTo: document.body });
// Making a version active is confirmed in place, under the versions.
const dialog = () => document.body.querySelector('[data-testid="activate-panel"]');
// Reka's tab trigger activates on mousedown.
const openTab = (wrapper, name) => wrapper.get(`[data-testid="tab-${name}"]`).trigger('mousedown', { button: 0 });
const starterDialog = () => document.body.querySelector('[data-testid="starter-dialog"]');
const field = (testid) => document.body.querySelector(`[data-testid="${testid}"]`);
const typeReason = async (text) => {
    const input = field('activate-reason');
    input.value = text;
    input.dispatchEvent(new Event('input'));
    await nextTick();
};

describe('Settings/Templates', () => {
    it('lists the companies, labelled with their callsign when they have one', () => {
        const options = searchLabels(page(), 'company-select');

        expect(options).toEqual(['E/2-7 Echo Company', 'Foxtrot Company']);
    });

    it('asks the server for another company when one is chosen', async () => {
        const wrapper = page();
        await chooseSearch(wrapper, 'company-select', '2');

        expect(routerGet).toHaveBeenCalledWith('/settings/templates', { company: '2' }, { preserveScroll: true });
    });

    describe('switching company with unsaved changes', () => {
        const switchTo = async (wrapper, id) => {
            await chooseSearch(wrapper, 'company-select', id);
        };

        it('does not ask when nothing was changed', async () => {
            const confirm = vi.fn();
            vi.stubGlobal('confirm', confirm);

            await switchTo(page(), '2');

            expect(confirm).not.toHaveBeenCalled();
            expect(routerGet).toHaveBeenCalled();
        });

        it.each([
            ['the template', 'body', '[B]half-written[/B]'],
            ['the reason', 'reason', 'Adds the squad column'],
        ])('asks before dropping an edit to %s, and staying keeps the draft and the company', async (_label, field, value) => {
            const confirm = vi.fn(() => false);
            vi.stubGlobal('confirm', confirm);
            const wrapper = page();
            formState[field] = value;

            await switchTo(wrapper, '2');
            await nextTick();

            expect(confirm).toHaveBeenCalledOnce();
            expect(routerGet).not.toHaveBeenCalled();
            expect(searchValue(wrapper, 'company-select')).toBe('1');
            expect(formState[field]).toBe(value);
        });

        it('switches when the Admin agrees to lose the draft', async () => {
            vi.stubGlobal('confirm', vi.fn(() => true));
            const wrapper = page();
            formState.body = '[B]half-written[/B]';

            await switchTo(wrapper, '2');

            expect(routerGet).toHaveBeenCalledWith('/settings/templates', { company: '2' }, { preserveScroll: true });
        });
    });

    it('shows the active version number and starts an Admin\'s editor from its text', () => {
        const wrapper = page();

        expect(wrapper.get('[data-testid="active-version"]').text()).toBe('Version 2');
        expect(formState.body).toBe('[B]second[/B]');
        expect(wrapper.get('[data-testid="template-body"]').element.value).toBe('[B]second[/B]');
    });

    it('lists every version with its date in forum convention and its author, marking the active one', () => {
        const wrapper = page();

        expect(wrapper.get('[data-testid="version-row-22"]').text()).toContain('08OCT26 by Pike.S');
        expect(wrapper.get('[data-testid="version-row-21"]').text()).toContain('01OCT26');
        expect(wrapper.get('[data-testid="version-row-22"]').find('[data-testid="active-badge"]').exists()).toBe(true);
        expect(wrapper.get('[data-testid="version-row-21"]').find('[data-testid="active-badge"]').exists()).toBe(false);
    });

    it('offers an Admin a way to make an older version active, but not the one that already is', () => {
        const wrapper = page();

        expect(wrapper.find('[data-testid="activate-21"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="activate-22"]').exists()).toBe(false);
    });

    it('saves an edit as a new version through the form', async () => {
        const wrapper = page();

        await wrapper.get('[data-testid="template-form"]').trigger('submit');

        expect(post).toHaveBeenCalledWith('/settings/templates', expect.objectContaining({ preserveScroll: true }));
    });

    it('saves a template opened and not touched exactly as it was, Windows line ends and all (#704)', async () => {
        const body = '[CENTER]\r\n[B]{{unit}}[/B]\r\n[/CENTER]\r\n{{#troopers}}[TR][TD]{{name}}[/TD][/TR]\n{{/troopers}}';
        const wrapper = page({ active: { ...VERSION_2, body } });
        await flushPromises();

        await wrapper.get('[data-testid="template-form"]').trigger('submit');

        expect(formState.body).toBe(body);
    });

    it('marks the editor invalid when the server refused the template, and points it at the reason (#704)', async () => {
        const wrapper = page();
        formState.errors.body = 'Unknown name "nme".';
        await nextTick();

        expect(wrapper.get('[data-testid="error-body"]').attributes('id')).toBe('template-server-error');
        expect(wrapper.get('[data-testid="template-visual"]').attributes('aria-describedby')).toBe('template-server-error');
        expect(wrapper.get('[data-testid="template-visual"]').attributes('aria-invalid')).toBe('true');
    });

    it('says why a save was refused or failed instead of showing the raw error page', async () => {
        const wrapper = page();

        await wrapper.get('[data-testid="template-form"]').trigger('submit');
        const { onHttpException } = post.mock.calls[0][1];

        expect(onHttpException({ status: 419 })).toBe(false);
        expect(toastError).toHaveBeenCalledWith('The template was not saved. Your session expired; reload the page and try again.');
    });

    it('opens on Edit, with Versions and its count as the second tab of the open template', async () => {
        const wrapper = page();

        expect(wrapper.get('[data-testid="tab-edit"]').attributes('aria-selected')).toBe('true');
        expect(wrapper.get('[data-testid="tab-versions"]').text()).toBe('Versions2');
        expect(wrapper.get('[data-testid="tab-versions-panel"]').attributes('hidden')).toBeDefined();

        await openTab(wrapper, 'versions');

        expect(wrapper.get('[data-testid="tab-versions"]').attributes('aria-selected')).toBe('true');
        expect(wrapper.get('[data-testid="tab-versions-panel"]').attributes('hidden')).toBeUndefined();
        // The editor stays mounted behind Edit, so a draft survives a look at the versions.
        expect(wrapper.find('[data-testid="template-body"]').exists()).toBe(true);
    });

    it('asks for a reason in place before making an older version active, and cancelling does nothing', async () => {
        const wrapper = page();
        await openTab(wrapper, 'versions');

        expect(dialog()).toBeNull();

        await wrapper.get('[data-testid="activate-21"]').trigger('click');
        await flushPromises();

        expect(dialog()).not.toBeNull();
        expect(dialog().textContent).toContain('Make version 1 active again?');
        expect(dialog().textContent).toContain('Roll calls that use Standard read as version 1 from now on. Version 2 stays in the list');
        expect(dialog().querySelector('label[for="activate-reason"]').textContent).toContain('Reason');

        field('activate-cancel').click();
        await flushPromises();

        expect(dialog()).toBeNull();
        expect(routerPost).not.toHaveBeenCalled();
    });

    it('keeps the confirm button disabled until there is a reason, so a blank one is never sent', async () => {
        const wrapper = page();

        await wrapper.get('[data-testid="activate-21"]').trigger('click');
        await flushPromises();

        expect(field('activate-confirm').disabled).toBe(true);

        await typeReason('   ');
        expect(field('activate-confirm').disabled).toBe(true);
        field('activate-confirm').click();
        expect(routerPost).not.toHaveBeenCalled();
    });

    it('sends the reason when making an older version active, and shows a pending state that blocks a second click', async () => {
        const wrapper = page();

        await wrapper.get('[data-testid="activate-21"]').trigger('click');
        await flushPromises();
        await typeReason('The second edit broke the table');
        field('activate-confirm').click();
        await nextTick();

        expect(routerPost).toHaveBeenCalledWith('/settings/templates/21/activate', { reason: 'The second edit broke the table' }, expect.objectContaining({ preserveScroll: true }));

        const options = routerPost.mock.calls[0][2];
        options.onStart();
        await nextTick();

        expect(field('activate-confirm').disabled).toBe(true);
        expect(field('activate-confirm').textContent).toContain('Activating');

        field('activate-confirm').click();
        expect(routerPost).toHaveBeenCalledOnce();
    });

    it('shows the server\'s error for the reason inside the dialog and lets the Admin try again', async () => {
        const wrapper = page();

        await wrapper.get('[data-testid="activate-21"]').trigger('click');
        await flushPromises();
        await typeReason('because');
        field('activate-confirm').click();
        const options = routerPost.mock.calls[0][2];
        options.onStart();
        options.onError({ reason: 'The reason is too short.' });
        options.onFinish();
        await nextTick();

        expect(field('activate-error').textContent).toBe('The reason is too short.');
        expect(field('activate-confirm').disabled).toBe(false);
    });

    it('opens the text of a version to read, so a rollback is never blind', async () => {
        const wrapper = page();

        expect(wrapper.find('[data-testid="version-body-21"]').exists()).toBe(false);

        await wrapper.get('[data-testid="view-21"]').trigger('click');

        expect(wrapper.get('[data-testid="version-body-21"]').text()).toBe('[B]first[/B]');
        expect(wrapper.get('[data-testid="view-21"]').attributes('aria-expanded')).toBe('true');

        await wrapper.get('[data-testid="view-21"]').trigger('click');

        expect(wrapper.find('[data-testid="version-body-21"]').exists()).toBe(false);
    });

    describe('comparing a version with the active one', () => {
        const ACTIVE = { ...VERSION_2, body: '[B]{{unit}}[/B]\n[TABLE]\n{{#troopers}}[TR][TD]{{name}}[/TD][/TR]{{/troopers}}\n[/TABLE]' };
        const OLDER = { ...VERSION_1, body: '[B]{{unit_name}}[/B]\n[TABLE]\n{{#troopers}}[TR][TD]{{name}}[/TD][/TR]{{/troopers}}\n[/TABLE]\n[I]Signed {{signed}}[/I]' };
        const compared = (overrides = {}) => page({ active: ACTIVE, history: [{ ...ACTIVE, isActive: true }, { ...OLDER, isActive: false }], ...overrides });

        it('offers it on every version but the active one', () => {
            const wrapper = compared();

            expect(wrapper.get('[data-testid="compare-21"]').text()).toBe('Compare with active');
            expect(wrapper.find('[data-testid="compare-22"]').exists()).toBe(false);
        });

        it('shows what the version has that the active one does not, line by line', async () => {
            const wrapper = compared();

            await wrapper.get('[data-testid="compare-21"]').trigger('click');

            const diff = wrapper.get('[data-testid="version-compare-21"]');
            expect(wrapper.get('[data-testid="compare-21"]').attributes('aria-expanded')).toBe('true');
            expect(wrapper.get('[data-testid="compare-21"]').text()).toBe('Hide comparison');
            expect(diff.text()).toContain('From the active version 2 to version 1');
            expect(diff.get('[data-testid="diff-summary"]').text()).toBe('2 lines added, 1 line removed');
            expect(diff.findAll('[data-testid="diff-removed"]').map((row) => row.text())).toEqual(['1−Removed: [B]{{unit}}[/B]']);
            expect(diff.findAll('[data-testid="diff-added"]').map((row) => row.text())).toEqual(['1+Added: [B]{{unit_name}}[/B]', '5+Added: [I]Signed {{signed}}[/I]']);
            expect(diff.findAll('[data-testid="diff-same"]')).toHaveLength(3);

            await wrapper.get('[data-testid="compare-21"]').trigger('click');

            expect(wrapper.find('[data-testid="version-compare-21"]').exists()).toBe(false);
        });

        it('lets a non-Admin compare too, since comparing changes nothing', async () => {
            const wrapper = compared({ isAdmin: false, canManage: false, canManageCompany: false });

            await wrapper.get('[data-testid="compare-21"]').trigger('click');

            expect(wrapper.find('[data-testid="version-compare-21"]').exists()).toBe(true);
        });

        it('says so when the version has the same text as the active one', async () => {
            const wrapper = compared({ history: [{ ...ACTIVE, isActive: true }, { ...VERSION_1, body: ACTIVE.body, isActive: false }] });

            await wrapper.get('[data-testid="compare-21"]').trigger('click');

            expect(wrapper.get('[data-testid="diff-summary"]').text()).toBe('No differences.');
            expect(wrapper.find('[data-testid="diff-lines"]').exists()).toBe(false);
        });

        it('offers nothing to compare with while the company has no active version', () => {
            expect(compared({ active: null }).find('[data-testid="compare-21"]').exists()).toBe(false);
        });
    });

    it('lets a non-Admin read a version too, since reading changes nothing', async () => {
        const wrapper = page({ isAdmin: false, canManage: false, canManageCompany: false });

        await wrapper.get('[data-testid="view-21"]').trigger('click');

        expect(wrapper.get('[data-testid="version-body-21"]').text()).toBe('[B]first[/B]');
    });

    it('keeps the controls, disabled with the reason, while an Admin is viewing as a leader', async () => {
        mockPage.props = { viewAs: { kind: 'unit', designation: '2/1/A/1-7', label: 'SGT Vasquez.R', admin: true } };
        const wrapper = page({ isAdmin: false, canManage: false, canManageCompany: false });

        expect(wrapper.find('[data-testid="template-form"]').exists()).toBe(true);
        expect(wrapper.get('[data-testid="template-body"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="template-reason"]').attributes('disabled')).toBeDefined();
        expect(wrapper.find('[data-testid="save-template"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="save-template-readonly"]').attributes('aria-disabled')).toBe('true');
        expect(wrapper.get('[data-testid="activate-21"]').attributes('aria-disabled')).toBe('true');

        await wrapper.get('[data-testid="activate-21"]').trigger('click');
        await flushPromises();

        expect(dialog()).toBeNull();
        expect(routerPost).not.toHaveBeenCalled();
    });

    it('hides every editing control from a non-Admin and shows the active text read-only', () => {
        const wrapper = page({ isAdmin: false, canManage: false, canManageCompany: false });

        expect(wrapper.find('[data-testid="template-form"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="activate-21"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="template-readonly"]').text()).toBe('[B]second[/B]');
    });

    it('says plainly when a company has no template yet, and offers an Admin the first one', () => {
        const wrapper = page({ active: null, history: [] });

        expect(wrapper.get('[data-testid="no-active"]').text()).toContain('no text yet');
        expect(wrapper.get('[data-testid="no-active"]').text()).toContain('Write it below');
        expect(wrapper.get('[data-testid="no-versions"]').exists()).toBe(true);
        expect(formState.body).toBe('');
    });

    it("tells someone who may not edit that the company's command can write it", () => {
        const wrapper = page({ active: null, history: [], isAdmin: false, canManage: false, canManageCompany: false });

        expect(wrapper.get('[data-testid="no-active"]').text()).toContain("The company's command can write it here");
        expect(wrapper.find('[data-testid="template-readonly"]').exists()).toBe(false);
    });

    it('says there are no companies, with no controls, when the org has none', () => {
        const wrapper = page({ companies: [], company: null, active: null, history: [] });

        expect(wrapper.get('[data-testid="no-companies"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="company-select"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="template-form"]').exists()).toBe(false);
    });

    it('shows the server\'s validation errors beside the field they belong to', () => {
        const wrapper = page();
        formState.errors = { body: 'A template needs some text.', reason: 'The reason field is required.', template_id: 'That record no longer exists.' };

        return wrapper.vm.$nextTick().then(() => {
            expect(wrapper.get('[data-testid="error-body"]').text()).toBe('A template needs some text.');
            expect(wrapper.get('[data-testid="error-reason"]').text()).toBe('The reason field is required.');
            expect(wrapper.get('[data-testid="error-template_id"]').text()).toBe('That record no longer exists.');
        });
    });

    it('caps the editor at the server\'s limit', () => {
        expect(page().get('[data-testid="template-body"]').attributes('maxlength')).toBe('20000');
    });

    it('starts an Admin with no template from a blank editor, and fills the default only on request', async () => {
        const wrapper = page({ active: null, history: [] });

        expect(wrapper.get('[data-testid="template-body"]').element.value).toBe('');
        expect(wrapper.get('[data-testid="use-starter"]').text()).toBe('Start from the default');
        await wrapper.get('[data-testid="use-starter"]').trigger('click');
        await flushPromises();

        expect(starterDialog()).toBeNull();
        expect(wrapper.get('[data-testid="template-body"]').element.value).toBe(STARTER);
    });

    describe('starting from the default template', () => {
        it('fills the editor with the default straight away when it holds the active text unchanged', async () => {
            const wrapper = page();

            await wrapper.get('[data-testid="use-starter"]').trigger('click');
            await flushPromises();

            expect(starterDialog()).toBeNull();
            expect(wrapper.get('[data-testid="template-body"]').element.value).toBe(STARTER);
        });

        it('only fills the editor: nothing is saved until the Admin saves a new version', async () => {
            const wrapper = page();

            await wrapper.get('[data-testid="use-starter"]').trigger('click');
            await flushPromises();

            expect(post).not.toHaveBeenCalled();
            expect(routerPost).not.toHaveBeenCalled();
            expect(formState.reason).toBe('');
            expect(wrapper.get('[data-testid="save-template"]').text()).toBe('Save as version 3');
        });

        it('asks before replacing edits that are not saved, and keeping them changes nothing', async () => {
            const wrapper = page();
            await wrapper.get('[data-testid="template-body"]').setValue('[B]my edit[/B]');

            await wrapper.get('[data-testid="use-starter"]').trigger('click');
            await flushPromises();

            expect(starterDialog()).not.toBeNull();
            expect(starterDialog().textContent).toContain('Replace your edits with the default template?');
            expect(formState.body).toBe('[B]my edit[/B]');

            [...starterDialog().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Keep my edits').click();
            await flushPromises();

            expect(starterDialog()).toBeNull();
            expect(formState.body).toBe('[B]my edit[/B]');
        });

        it('replaces the edits with the default once the Admin confirms', async () => {
            const wrapper = page();
            await wrapper.get('[data-testid="template-body"]').setValue('[B]my edit[/B]');

            await wrapper.get('[data-testid="use-starter"]').trigger('click');
            await flushPromises();
            starterDialog().querySelector('[data-testid="starter-confirm"]').click();
            await flushPromises();

            expect(starterDialog()).toBeNull();
            expect(wrapper.get('[data-testid="template-body"]').element.value).toBe(STARTER);
        });

        it('does not ask when the editor already holds the default', async () => {
            const wrapper = page();
            await wrapper.get('[data-testid="template-body"]').setValue(STARTER);

            await wrapper.get('[data-testid="use-starter"]').trigger('click');
            await flushPromises();

            expect(starterDialog()).toBeNull();
        });

        it('is not offered to a non-Admin, or while an Admin is viewing as a leader', () => {
            expect(page({ isAdmin: false, canManage: false, canManageCompany: false }).find('[data-testid="use-starter"]').exists()).toBe(false);

            mockPage.props = { viewAs: { kind: 'unit', designation: '2/1/A/1-7', label: 'SGT Vasquez.R', admin: true } };
            expect(page({ isAdmin: false, canManage: false, canManageCompany: false }).find('[data-testid="use-starter"]').exists()).toBe(false);
        });
    });

    describe('the legend of template codes', () => {
        const groups = [
            ['values', TOP_STRINGS, (name) => `{{${name}}}`],
            ['lists', LISTS, (name) => `{{#${name}}}...{{/${name}}}`],
            ['rowValues', ROW_STRINGS, (name) => `{{${name}}}`],
            ['rowFlags', ROW_FLAGS, (name) => `{{#${name}}}...{{/${name}}}`],
            ['eventValues', EVENT_STRINGS, (name) => `{{${name}}}`],
            ['filters', FILTERS, (name) => `{{value|${name}}}`],
        ];

        it.each(groups)('lists every code in the %s group the parser accepts, each with a meaning and an example', (key, names, code) => {
            const group = page().get(`[data-testid="legend-${key}"]`);
            const entries = group.findAll('[data-testid^="legend-entry-"]').filter((entry) => !entry.find('[data-testid="legend-soon"]').exists());

            expect(entries.map((entry) => entry.attributes('data-testid'))).toEqual(names.map((name) => `legend-entry-${name}`));
            for (const [index, name] of names.entries()) {
                const entry = entries[index];
                expect(entry.get('[data-testid="legend-code"]').text()).toBe(code(name));
                expect(entry.get('[data-testid="legend-meaning"]').text()).toMatch(/^[A-Z].{5,}\.$/);
                expect(entry.get('[data-testid="legend-example"]').text()).not.toBe('');
            }
        });

        it('lists {{patch}} as a working code, to insert or copy like any other', () => {
            const entry = page().get('[data-testid="legend-entry-patch"]');

            expect(entry.classes()).not.toContain('opacity-55');
            expect(entry.get('[data-testid="legend-code"]').text()).toBe('{{patch}}');
            expect(entry.find('[data-testid="legend-soon"]').exists()).toBe(false);
            expect(entry.find('[data-testid="legend-copy-patch"]').exists()).toBe(true);
        });

        it('heads each group with its name and where its codes go', () => {
            const wrapper = page();
            const heading = (key) => [wrapper.get(`[data-testid="legend-${key}"] h4`).text(), wrapper.get(`[data-testid="legend-${key}"] [data-testid="legend-where"]`).text()];

            expect(heading('values')).toEqual(['Values', 'Anywhere in the template']);
            expect(heading('topFlags')).toEqual(['Yes/no flags for the post', 'Anywhere in the template']);
            expect(heading('rowFlags')).toEqual(['Yes/no flags for a trooper', 'Inside {{#troopers}}']);
            expect(wrapper.find('[data-testid="legend-lists"] [data-testid="legend-where"]').exists()).toBe(false);
        });

        it('copies a code to the clipboard from its button', async () => {
            const writeText = vi.fn().mockResolvedValue();
            vi.stubGlobal('navigator', { ...navigator, clipboard: { writeText } });
            const wrapper = page();
            const button = wrapper.get('[data-testid="legend-copy-rank_icon"]');

            expect(button.attributes('aria-label')).toBe('Copy {{rank_icon}}');
            await button.trigger('click');
            await flushPromises();

            expect(writeText).toHaveBeenCalledWith('{{rank_icon}}');
            expect(button.attributes('aria-label')).toBe('Copied {{rank_icon}}');
            expect(toastSuccess).toHaveBeenCalledWith('Code copied', { description: '{{rank_icon}}' });
            expect(toastError).not.toHaveBeenCalled();
        });

        it('says so when the browser will not copy a code, and shows no tick', async () => {
            const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
            const writeText = vi.fn().mockRejectedValue(Object.assign(new Error('denied'), { name: 'NotAllowedError' }));
            vi.stubGlobal('navigator', { ...navigator, clipboard: { writeText } });
            const wrapper = page();
            const button = wrapper.get('[data-testid="legend-copy-rank_icon"]');

            await button.trigger('click');
            await flushPromises();

            expect(toastError).toHaveBeenCalledWith('Could not copy the code', { description: expect.stringContaining('blocked clipboard access') });
            expect(toastSuccess).not.toHaveBeenCalled();
            expect(button.attributes('aria-label')).toBe('Copy {{rank_icon}}');
            consoleError.mockRestore();
        });

        // In the Source tab, where the cursor is a textarea's; the visual mode's own tests are the editor's.
        describe('inserting a code into the editor', () => {
            const editor = (wrapper) => wrapper.get('[data-testid="template-body"]').element;
            const select = (wrapper, start, end = start) => {
                editor(wrapper).focus();
                editor(wrapper).setSelectionRange(start, end);
                editor(wrapper).dispatchEvent(new Event('select'));
            };

            beforeEach(() => {
                window.localStorage.setItem('templates.editor-mode', 'source');
            });

            afterEach(() => {
                vi.useRealTimers();
                window.localStorage.removeItem('templates.editor-mode');
            });

            it('puts a value code at the cursor and keeps the cursor after it, in the editor', async () => {
                const wrapper = page({ active: { ...VERSION_2, body: '[B][/B]' } });
                select(wrapper, 3);

                await wrapper.get('[data-testid="legend-insert-unit"]').trigger('click');
                await flushPromises();

                expect(formState.body).toBe('[B]{{unit}}[/B]');
                expect(editor(wrapper).value).toBe('[B]{{unit}}[/B]');
                expect(document.activeElement).toBe(editor(wrapper));
                expect([editor(wrapper).selectionStart, editor(wrapper).selectionEnd]).toEqual([11, 11]);
            });

            it('replaces the selection with a value code', async () => {
                const wrapper = page({ active: { ...VERSION_2, body: 'Week of WEEK here' } });
                select(wrapper, 8, 12);

                await wrapper.get('[data-testid="legend-insert-week"]').trigger('click');
                await flushPromises();

                expect(formState.body).toBe('Week of {{week}} here');
                expect(editor(wrapper).selectionStart).toBe(16);
            });

            it('wraps the selection in a section\'s open and close tags, the cursor after the close', async () => {
                const wrapper = page({ active: { ...VERSION_2, body: '[TR]row[/TR]' } });
                select(wrapper, 0, 12);

                await wrapper.get('[data-testid="legend-insert-troopers"]').trigger('click');
                await flushPromises();

                expect(formState.body).toBe('{{#troopers}}[TR]row[/TR]{{/troopers}}');
                expect(editor(wrapper).selectionStart).toBe(38);
                expect(editor(wrapper).selectionEnd).toBe(38);
            });

            it('puts the cursor between a section\'s tags when nothing is selected', async () => {
                const wrapper = page({ active: { ...VERSION_2, body: 'ab' } });
                select(wrapper, 1);

                await wrapper.get('[data-testid="legend-insert-sp_present"]').trigger('click');
                await flushPromises();

                expect(formState.body).toBe('a{{#sp_present}}{{/sp_present}}b');
                expect([editor(wrapper).selectionStart, editor(wrapper).selectionEnd]).toEqual([16, 16]);
            });

            it('inserts through the browser\'s own editing where it can, so Ctrl+Z undoes it, and does not insert twice', async () => {
                const wrapper = page({ active: { ...VERSION_2, body: 'a[TR]row[/TR]b' } });
                let selection = null;
                // As a browser does: the text goes in at the selection and an `input` event follows.
                document.execCommand = vi.fn((_command, _ui, text) => {
                    const field = editor(wrapper);
                    selection = [field.selectionStart, field.selectionEnd, document.activeElement === field];
                    field.setRangeText(text, field.selectionStart, field.selectionEnd, 'end');
                    field.dispatchEvent(new Event('input'));

                    return true;
                });
                select(wrapper, 1, 13);

                try {
                    await wrapper.get('[data-testid="legend-insert-troopers"]').trigger('click');
                    await flushPromises();

                    expect(document.execCommand).toHaveBeenCalledOnce();
                    expect(document.execCommand).toHaveBeenCalledWith('insertText', false, '{{#troopers}}[TR]row[/TR]{{/troopers}}');
                    expect(selection).toEqual([1, 13, true]);
                    // The browser's own `input` event updates the form; the page does not write the text a second time.
                    expect(formState.body).toBe('a{{#troopers}}[TR]row[/TR]{{/troopers}}b');
                } finally {
                    delete document.execCommand;
                }
            });

            it('redraws the preview after an insert, as typing does', async () => {
                vi.useFakeTimers();
                const wrapper = page({ active: { ...VERSION_2, body: '[I][/I]' } });
                select(wrapper, 3);

                await wrapper.get('[data-testid="legend-insert-unit_name"]').trigger('click');
                await nextTick();
                vi.advanceTimersByTime(300);
                await nextTick();

                expect(wrapper.get('[data-testid="template-preview-post"] em').text()).toBe('1st Section');
            });

            it('leaves the editor as it was when the code would take it past the length limit', async () => {
                const wrapper = page({ active: { ...VERSION_2, body: 'x'.repeat(19995) } });
                select(wrapper, 0);

                await wrapper.get('[data-testid="legend-insert-unit"]').trigger('click');
                await flushPromises();

                expect(formState.body).toBe('x'.repeat(19995));
            });

            it('tells an Admin a code can be clicked, and keeps the copy button beside it', () => {
                const wrapper = page();

                expect(wrapper.get('[data-testid="syntax-help"]').text()).toContain('Click a code to put it in the template at the cursor.');
                expect(wrapper.get('[data-testid="legend-insert-rank"]').attributes('aria-label')).toBe('Insert {{rank}} in the template');
                expect(wrapper.find('[data-testid="legend-copy-rank"]').exists()).toBe(true);
            });

            it('offers a non-Admin only the copy button', () => {
                const wrapper = page({ isAdmin: false, canManage: false, canManageCompany: false });

                expect(wrapper.find('[data-testid^="legend-insert-"]').exists()).toBe(false);
                expect(wrapper.get('[data-testid="legend-entry-rank"] [data-testid="legend-code"]').text()).toBe('{{rank}}');
                expect(wrapper.find('[data-testid="legend-copy-rank"]').exists()).toBe(true);
                expect(wrapper.get('[data-testid="syntax-help"]').text()).not.toContain('Click a code');
            });

            it('offers only the copy button while an Admin is viewing as a leader, and the editor stays as it was', async () => {
                mockPage.props = { viewAs: { kind: 'unit', designation: '2/1/A/1-7', label: 'SGT Vasquez.R', admin: true } };
                const wrapper = page({ isAdmin: false, canManage: false, canManageCompany: false });

                expect(wrapper.find('[data-testid^="legend-insert-"]').exists()).toBe(false);
                expect(wrapper.find('[data-testid="legend-copy-rank"]').exists()).toBe(true);
                await wrapper.get('[data-testid="legend-entry-rank"] [data-testid="legend-code"]').trigger('click');
                expect(formState.body).toBe('[B]second[/B]');
            });
        });

        it('explains the rank icon and shows how to print it only when Cav has one', () => {
            const entry = page().get('[data-testid="legend-entry-rank_icon"]');

            expect(entry.text()).toContain('rank insignia');
            expect(entry.text()).toContain('{{#rank_icon}}[img]{{rank_icon}}[/img]{{/rank_icon}}');
        });

        it('explains the rank icon width and shows how to size the [IMG] with it', () => {
            const entry = page().get('[data-testid="legend-entry-rank_icon_width"]');

            expect(entry.text()).toContain('same size');
            expect(entry.text()).toContain('[IMG width="{{rank_icon_width}}" height="auto"]{{rank_icon}}[/IMG]');
        });
    });

    describe('the preview', () => {
        afterEach(() => {
            vi.useRealTimers();
        });

        it('draws the active template as the forum shows it, filled with the sample section', () => {
            const wrapper = page({ active: { ...VERSION_2, body: '[B]{{unit}}[/B][TABLE]{{#troopers}}[TR][TD]{{display_name}}[/TD][/TR]{{/troopers}}[/TABLE]' } });
            const post = wrapper.get('[data-testid="template-preview-post"]');

            expect(post.get('strong').text()).toBe('1/E/2-7');
            expect(post.findAll('td').map((cell) => cell.text())).toEqual(['SGT Jay.JH', 'CPL Adams.P', 'SPC Reyes.M', 'PFC Novak.T', 'PVT Okafor.B', 'PVT Ibarra.L']);
            expect(wrapper.get('[data-testid="template-preview"]').text()).toContain('sample section of 6 troopers');
        });

        it('follows the editor a moment after the Admin stops typing', async () => {
            vi.useFakeTimers();
            const wrapper = page();
            const body = wrapper.get('[data-testid="template-body"]');

            await body.setValue('[I]{{unit_name}}[/I]');
            expect(wrapper.get('[data-testid="template-preview-post"]').find('em').exists()).toBe(false);

            vi.advanceTimersByTime(300);
            await nextTick();

            expect(wrapper.get('[data-testid="template-preview-post"] em').text()).toBe('1st Section');
        });

        it('follows typing in the visual mode too (#704)', async () => {
            vi.useFakeTimers();
            const wrapper = page({ active: { ...VERSION_2, body: '[I]x[/I]' } });
            const surface = wrapper.get('[data-testid="template-visual"]').element;

            surface.querySelector('em').firstChild.data = 'typed';
            surface.dispatchEvent(new Event('input'));
            await nextTick();
            vi.advanceTimersByTime(300);
            await nextTick();

            expect(formState.body).toBe('[I]typed[/I]');
            expect(wrapper.get('[data-testid="template-preview-post"] em').text()).toBe('typed');
        });

        it('says why there is no preview while the codes do not parse', async () => {
            vi.useFakeTimers();
            const wrapper = page();

            await wrapper.get('[data-testid="template-body"]').setValue('{{#troopers}}');
            vi.advanceTimersByTime(300);
            await nextTick();

            expect(wrapper.find('[data-testid="template-preview-post"]').exists()).toBe(false);
            expect(wrapper.get('[data-testid="template-preview-error"]').text()).toContain('is never closed');
        });

        it('shows HTML in a template as text, never as markup', () => {
            const wrapper = page({ active: { ...VERSION_2, body: '<img src=x onerror=alert(1)><script>alert(1)</script>[IMG]javascript:alert(1)[/IMG]' } });
            const post = wrapper.get('[data-testid="template-preview-post"]');

            expect(post.find('img, script').exists()).toBe(false);
            expect(post.text()).toContain('<script>alert(1)</script>');
        });

        it('shows nothing for an empty editor', () => {
            const wrapper = page({ active: null, history: [] });

            expect(wrapper.find('[data-testid="template-preview-post"]').exists()).toBe(false);
            expect(wrapper.get('[data-testid="template-preview-empty"]').text()).toBe('The forum post shows here as you write the template.');
        });

        describe('with a real section', () => {
            const SECTIONS = [
                { id: 7, designation: '2/1/E/2-7', name: '2nd Section', platoon: '1/E/2-7' },
                { id: 8, designation: '3/1/E/2-7', name: '3rd Section', platoon: '1/E/2-7' },
            ];
            const TABLE = '[B]{{unit}}[/B] {{week_start}} [TABLE]{{#troopers}}[TR][TD]{{display_name}}[/TD][TD]{{sp}}[/TD][/TR]{{/troopers}}[/TABLE]';
            const ROLLCALL = {
                section: { id: 7, designation: '2/1/E/2-7', name: '2nd Section', platoon: '1/E/2-7' },
                week: { start: '2026-10-03T00:00:00+00:00', closes: '2026-10-09T23:59:00+00:00' },
                troopers: [
                    { id: 1, cavId: 11, rank: 'Sergeant', rankShort: 'SGT', rankIcon: null, name: 'Vasquez.R', displayName: 'SGT Vasquez.R', rollcall: 'will_attend', status: 'present' },
                    { id: 2, cavId: 12, rank: 'Private', rankShort: 'PVT', rankIcon: null, name: 'Lowe.K', displayName: 'PVT Lowe.K', rollcall: 'unsigned', status: 'loa' },
                ],
            };
            const respond = (status, body = {}) => vi.fn(async () => ({ ok: status < 300, status, json: async () => body }));
            const real = (overrides = {}) => page({ active: { ...VERSION_2, body: TABLE }, previewSections: SECTIONS, ...overrides });
            const pick = async (wrapper, id) => {
                await chooseSearch(wrapper, 'template-preview-with', id);
                await flushPromises();
            };

            it("offers the company's sections next to the sample, and starts on the first of them", async () => {
                const fetch = respond(200, ROLLCALL);
                vi.stubGlobal('fetch', fetch);
                const wrapper = real();
                expect(searchLabels(wrapper, 'template-preview-with')).toEqual(['Sample section', '2/1/E/2-7 2nd Section, this week', '3/1/E/2-7 3rd Section, this week']);
                expect(searchValue(wrapper, 'template-preview-with')).toBe('7');
                // The sample stands in while the section loads.
                expect(wrapper.get('[data-testid="template-preview-post"] strong').text()).toBe('1/E/2-7');

                await flushPromises();

                expect(fetch).toHaveBeenCalledTimes(1);
                expect(fetch).toHaveBeenCalledWith('/settings/templates/preview/7?company=1', expect.anything());
                expect(wrapper.get('[data-testid="template-preview-post"] strong').text()).toBe('2/1/E/2-7');
                expect(wrapper.get('[data-testid="template-preview-note"]').text()).toContain("2/1/E/2-7's 2 troopers");
            });

            it("marks a real section's missing nickname in the preview, linking to Org structure, and shows its patch (07DEC26)", async () => {
                vi.stubGlobal('fetch', respond(200, { ...ROLLCALL, resultImages: { patch: `${window.location.origin}/patch/7.png` } }));
                const wrapper = real({ active: { ...VERSION_2, body: '[B]{{unit}} {{nickname}}[/B]{{patch}}' } });
                await flushPromises();

                const note = wrapper.get('[data-testid="template-preview-post"] [data-no-nickname]');
                expect(note.text()).toBe('Note: no nickname found');
                expect(note.attributes('href')).toBe('/settings/org-structure?unit=7');
                expect(wrapper.get('[data-testid="template-preview-post"] img').attributes('src')).toBe(`${window.location.origin}/patch/7.png`);

                vi.stubGlobal('fetch', respond(200, { ...ROLLCALL, section: { ...ROLLCALL.section, label: 'Jaegers' } }));
                await pick(wrapper, '8');
                expect(wrapper.find('[data-testid="template-preview-post"] [data-no-nickname]').exists()).toBe(false);
                expect(wrapper.get('[data-testid="template-preview-post"] strong').text()).toBe('2/1/E/2-7 Jaegers');
            });

            it('keeps the sample, and asks for nothing, when the company has no section the viewer can open', async () => {
                const fetch = respond(200, ROLLCALL);
                vi.stubGlobal('fetch', fetch);
                const wrapper = page({ active: { ...VERSION_2, body: TABLE } });
                await flushPromises();

                expect(fetch).not.toHaveBeenCalled();
                expect(wrapper.get('[data-testid="template-preview-post"] strong').text()).toBe('1/E/2-7');
            });

            it('offers no picker when the company has no section the viewer can open', () => {
                vi.stubGlobal('fetch', respond(200, ROLLCALL));
                expect(page().find('[data-testid="template-preview-with"]').exists()).toBe(false);
            });

            it('loads the picked section for this week and fills the preview with its troopers and marks', async () => {
                const fetch = respond(200, ROLLCALL);
                vi.stubGlobal('fetch', fetch);
                const wrapper = real();

                await pick(wrapper, '7');

                expect(fetch).toHaveBeenCalledWith('/settings/templates/preview/7?company=1', expect.objectContaining({ headers: expect.objectContaining({ Accept: 'application/json' }) }));
                const post = wrapper.get('[data-testid="template-preview-post"]');
                expect(post.get('strong').text()).toBe('2/1/E/2-7');
                expect(post.text()).toContain('03Oct26');
                expect(post.findAll('td').map((cell) => cell.text())).toEqual(['SGT Vasquez.R', 'Yes', 'PVT Lowe.K', 'LOA']);
                expect(wrapper.get('[data-testid="template-preview-note"]').text()).toContain("2/1/E/2-7's 2 troopers and their marks this week");
            });

            it("lists and labels the picked section's fireteams as its rollcall post does", async () => {
                const ROLES = '[TABLE]{{#troopers}}[TR][TD]{{role}}[/TD][TD]{{display_name}}[/TD][/TR]{{/troopers}}[/TABLE]';
                const trooper = (id, name, extra = {}) => ({ id, cavId: 10 + id, rank: 'Private', rankShort: 'PVT', rankIcon: null, name, displayName: `PVT ${name}`, rollcall: 'unsigned', status: null, role: null, leadsFireteam: false, fireteamLeaderId: null, ...extra });
                vi.stubGlobal('fetch', respond(200, {
                    ...ROLLCALL,
                    troopers: [trooper(1, 'Adams.P'), trooper(2, 'Baker.Q', { fireteamLeaderId: 3 }), trooper(3, 'Cole.R', { role: 'ftl', leadsFireteam: true })],
                    fireteams: { show: true, order: 'by_fireteam', slAslLead: false, alphabet: 'nato', can: { edit: false, editPolicy: false } },
                }));
                const wrapper = real({ active: { ...VERSION_2, body: ROLES } });

                await pick(wrapper, '7');

                // Cole.R leads Fireteam Alpha with Baker.Q under him; Adams.P is in no fireteam, so he comes last.
                expect(wrapper.get('[data-testid="template-preview-post"]').findAll('td').map((cell) => cell.text())).toEqual([
                    'FTL Alpha', 'PVT Cole.R', '', 'PVT Baker.Q', '', 'PVT Adams.P',
                ]);
            });

            it('goes back to the sample when the sample is picked again', async () => {
                vi.stubGlobal('fetch', respond(200, ROLLCALL));
                const wrapper = real();

                await pick(wrapper, '7');
                await pick(wrapper, '');

                expect(wrapper.get('[data-testid="template-preview-post"] strong').text()).toBe('1/E/2-7');
                expect(wrapper.get('[data-testid="template-preview-note"]').text()).toContain('sample section of 6 troopers');
            });

            it('keeps the sample and says why when the section cannot be loaded', async () => {
                vi.stubGlobal('fetch', respond(403));
                const wrapper = real();

                await pick(wrapper, '7');

                expect(wrapper.get('[data-testid="template-preview-section-error"]').text()).toContain('no longer in your scope');
                expect(wrapper.get('[data-testid="template-preview-post"] strong').text()).toBe('1/E/2-7');
            });

            it('shows a section that was picked last, not one whose answer came back late', async () => {
                let answerFirst;
                const fetch = vi.fn((url) =>
                    url.includes('/7?')
                        ? new Promise((resolve) => (answerFirst = resolve))
                        : Promise.resolve({ ok: true, status: 200, json: async () => ({ ...ROLLCALL, section: { ...ROLLCALL.section, designation: '3/1/E/2-7' } }) }),
                );
                vi.stubGlobal('fetch', fetch);
                const wrapper = real();

                await chooseSearch(wrapper, 'template-preview-with', '7');
                await pick(wrapper, '8');
                answerFirst({ ok: true, status: 200, json: async () => ROLLCALL });
                await flushPromises();

                expect(wrapper.get('[data-testid="template-preview-post"] strong').text()).toBe('3/1/E/2-7');
            });

            it('goes back to the sample when another company with no section in view opens', async () => {
                vi.stubGlobal('fetch', respond(200, ROLLCALL));
                const wrapper = real();

                await pick(wrapper, '7');
                await wrapper.setProps({ company: 2, previewSections: [] });

                expect(wrapper.get('[data-testid="template-preview-post"] strong').text()).toBe('1/E/2-7');
                expect(wrapper.find('[data-testid="template-preview-with"]').exists()).toBe(false);
            });

            it("starts again from the other company's first section when another company opens", async () => {
                const fetch = respond(200, ROLLCALL);
                vi.stubGlobal('fetch', fetch);
                const wrapper = real();
                await flushPromises();

                await wrapper.setProps({ company: 2, previewSections: [{ id: 30, designation: '1/1/F/2-7', name: '1st Section', platoon: '1/F/2-7' }] });
                await flushPromises();

                expect(fetch).toHaveBeenLastCalledWith('/settings/templates/preview/30?company=2', expect.anything());
                expect(searchValue(wrapper, 'template-preview-with')).toBe('30');
            });
        });
    });

    it('shows the placeholder reference to a non-Admin too, since they read the template', () => {
        expect(page({ isAdmin: false, canManage: false, canManageCompany: false }).find('[data-testid="syntax-help"]').exists()).toBe(true);
    });
});

describe('Settings/Templates: the open template (Story 10.23)', () => {
    it('marks a draft Not saved, and Discard puts back the active text and clears the reason', async () => {
        const wrapper = page();
        expect(wrapper.find('[data-testid="template-unsaved"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="discard-template"]').exists()).toBe(false);

        formState.body = '[B]draft[/B]';
        formState.reason = 'why';
        await nextTick();
        expect(wrapper.get('[data-testid="template-unsaved"]').text()).toBe('Not saved');

        await wrapper.get('[data-testid="discard-template"]').trigger('click');

        expect(formState.body).toBe('[B]second[/B]');
        expect(formState.reason).toBe('');
        expect(wrapper.find('[data-testid="template-unsaved"]').exists()).toBe(false);
    });

    it('saves the first version as version 1', () => {
        expect(page({ active: null, history: [] }).get('[data-testid="save-template"]').text()).toBe('Save as version 1');
    });

    it('folds the template codes until asked for', async () => {
        const wrapper = page();
        const toggle = wrapper.get('[data-testid="syntax-help-toggle"]');

        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(wrapper.get('#template-codes').isVisible()).toBe(false);

        await toggle.trigger('click');

        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(wrapper.get('#template-codes').isVisible()).toBe(true);
    });

    it('says the company has no templates yet, and offers its command a new one', async () => {
        const wrapper = page({ templates: [], template: null, active: null, history: [] });

        expect(wrapper.get('[data-testid="no-templates"]').text()).toContain('This company has no templates yet.');
        expect(wrapper.find('[data-testid="open-template"]').exists()).toBe(false);

        await wrapper.get('[data-testid="empty-new-template"]').trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-testid="create-dialog"]')).not.toBeNull();
    });

    it('stays on Versions after a rollback, and opens another template on Edit', async () => {
        const wrapper = page();
        await openTab(wrapper, 'versions');
        await wrapper.setProps({ active: { ...VERSION_1 } });
        expect(wrapper.get('[data-testid="tab-versions"]').attributes('aria-selected')).toBe('true');

        await wrapper.setProps({ template: 8 });
        expect(wrapper.get('[data-testid="tab-edit"]').attributes('aria-selected')).toBe('true');
    });
});

describe('Settings/Templates: the company list (#375)', () => {
    const row = (wrapper, id) => wrapper.get(`[data-testid="template-row-${id}"]`);

    it('lists the regiment default and the company templates, marking the default, the company default and the ones switched off', () => {
        const wrapper = page();

        expect(row(wrapper, 5).find('[data-testid="badge-regiment-default"]').exists()).toBe(true);
        expect(row(wrapper, 7).find('[data-testid="badge-company-default"]').exists()).toBe(true);
        expect(row(wrapper, 5).get('[data-testid="badge-regiment-default"]').text()).toBe('Default');
        expect(row(wrapper, 7).get('[data-testid="badge-company-default"]').text()).toBe("Company's");
        expect(row(wrapper, 7).text()).toContain('v2 · sections may use it');
        expect(row(wrapper, 8).find('[data-testid="badge-off"]').text()).toBe('not offered to sections');
        expect(wrapper.get('[data-testid="open-template-name"]').text()).toBe('Standard');
        expect(wrapper.get('[data-testid="open-template-7"]').attributes('aria-current')).toBe('true');
    });

    it('offers the company command Offer to sections and Make company default on its own open template, never on the regiment default', () => {
        expect(page({ template: 5 }).find('[data-testid="switch-5"]').exists()).toBe(false);
        expect(page({ template: 5 }).find('[data-testid="make-default-5"]').exists()).toBe(false);

        const wrapper = page();
        expect(wrapper.get('[data-testid="open-template-meta"]').text()).toBe("Version 2, active · the company's own, its default · sections may use it");
        expect(wrapper.get('[data-testid="switch-7"]').attributes('aria-checked')).toBe('true');
        expect(wrapper.get('[data-testid="switch-7"]').element.closest('label').textContent).toContain('Offer to sections');
        expect(wrapper.find('[data-testid="make-default-7"]').exists()).toBe(false);
        expect(page({ template: 8 }).get('[data-testid="switch-8"]').attributes('aria-checked')).toBe('false');
        // Switched off: it would be passed over for the regiment default, so it is switched on first.
        expect(page({ template: 8 }).find('[data-testid="make-default-8"]').exists()).toBe(false);
        expect(page({ template: 8, templates: TEMPLATES.map((item) => ({ ...item, enabled: true })) }).find('[data-testid="make-default-8"]').exists()).toBe(true);
    });

    it('switches a template and makes one the company default through their own requests', async () => {
        const wrapper = page({ template: 8 });

        await wrapper.get('[data-testid="switch-8"]').trigger('click');
        await wrapper.setProps({ templates: TEMPLATES.map((item) => (item.id === 8 ? { ...item, enabled: true } : item)) });
        await wrapper.get('[data-testid="make-default-8"]').trigger('click');

        expect(routerPost).toHaveBeenNthCalledWith(1, '/settings/templates/8/switch', { enabled: true }, expect.objectContaining({ preserveScroll: true }));
        expect(routerPost).toHaveBeenNthCalledWith(2, '/settings/templates/8/company-active', {}, expect.objectContaining({ preserveScroll: true }));
    });

    it('hides the company controls from someone who may not manage the company', () => {
        const wrapper = page({ canManage: false, canManageCompany: false });

        expect(wrapper.find('[data-testid="new-template"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="switch-7"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="template-form"]').exists()).toBe(false);
    });

    it('shows the regiment default read-only to a company command, saying only an Admin edits it', () => {
        const wrapper = page({ template: 5, canManage: false });

        expect(wrapper.find('[data-testid="template-form"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="default-note"]').text()).toContain('Only an Admin edits it');
        expect(wrapper.find('[data-testid="new-template"]').exists()).toBe(true);
    });

    it('opens another template through the server, asking first when the editor holds unsaved text', async () => {
        vi.stubGlobal('confirm', vi.fn(() => false));
        const wrapper = page();

        formState.body = '[B]half-written[/B]';
        await wrapper.get('[data-testid="open-template-8"]').trigger('click');
        expect(routerGet).not.toHaveBeenCalled();

        formState.body = '[B]second[/B]';
        await wrapper.get('[data-testid="open-template-8"]').trigger('click');
        expect(routerGet).toHaveBeenCalledWith('/settings/templates', { company: 1, template: 8 }, { preserveScroll: true });
    });

    it('says when nothing of the company is switched on, so its sections use the regiment default', () => {
        const off = TEMPLATES.map((item) => ({ ...item, enabled: item.isRegimentDefault }));

        expect(page({ templates: off }).find('[data-testid="nothing-switched-on"]').exists()).toBe(true);
        expect(page().find('[data-testid="nothing-switched-on"]').exists()).toBe(false);
    });

    it('adds a template under a name and reason, starting from the open template', async () => {
        const wrapper = page();

        await wrapper.get('[data-testid="new-template"]').trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-testid="create-dialog"]')).not.toBeNull();

        createState.name = 'Training week 2';
        createState.reason = 'Second training layout';
        await nextTick();
        document.body.querySelector('[data-testid="create-confirm"]').click();
        await flushPromises();

        expect(createPost).toHaveBeenCalledWith('/settings/templates/new', expect.objectContaining({ preserveScroll: true }));
        expect(createState.company_id).toBe(1);
        expect(createState.body).toBe('[B]second[/B]');
    });

    it('keeps the company controls, disabled, while previewing', () => {
        mockPage.props = { viewAs: { kind: 'unit', designation: '2/1/A/1-7', label: 'SGT Vasquez.R', admin: true } };
        const wrapper = page({ isAdmin: false });

        expect(wrapper.get('[data-testid="new-template"]').attributes('aria-disabled')).toBe('true');
        expect(wrapper.get('[data-testid="switch-7"]').attributes('disabled')).toBeDefined();
    });
});

describe("Settings/Templates: a section's own templates", () => {
    const SECTIONS = [
        { id: 31, designation: '1/1/E/2-7', name: '1st Section', platoon: '1st Platoon' },
        { id: 32, designation: '2/1/E/2-7', name: '2nd Section', platoon: '1st Platoon' },
    ];
    const OWN = [{ id: 40, name: 'Our layout', isRegimentDefault: false, enabled: true, isCompanyActive: false, version: 1 }];
    const sectionPage = (overrides = {}) =>
        page({ sections: SECTIONS, section: 31, templates: OWN, template: 40, canManageCompany: false, canManageSection: true, ...overrides });

    it("offers the company and each of its sections the viewer reads, on the company's by default", () => {
        const wrapper = page({ sections: SECTIONS });

        expect(searchLabels(wrapper, 'owner-select')).toEqual(['The company', '1/1/E/2-7 1st Section', '2/1/E/2-7 2nd Section']);
        expect(searchValue(wrapper, 'owner-select')).toBe('');
    });

    it("offers no section choice when the viewer reads none of the company's sections", () => {
        expect(page().find('[data-testid="owner-select"]').exists()).toBe(false);
    });

    it("opens a section's templates through the server, and back to the company's", async () => {
        const wrapper = page({ sections: SECTIONS });
        await chooseSearch(wrapper, 'owner-select', '32');
        await chooseSearch(wrapper, 'owner-select', '');

        expect(routerGet).toHaveBeenNthCalledWith(1, '/settings/templates', { section: '32' }, { preserveScroll: true });
        expect(routerGet).toHaveBeenNthCalledWith(2, '/settings/templates', { company: 1 }, { preserveScroll: true });
    });

    it('asks before switching away from unsaved text, and stays when told to', async () => {
        const confirm = vi.fn(() => false);
        vi.stubGlobal('confirm', confirm);
        const wrapper = page({ sections: SECTIONS });

        formState.body = '[B]half-written[/B]';
        await chooseSearch(wrapper, 'owner-select', '32');

        expect(confirm).toHaveBeenCalled();
        expect(routerGet).not.toHaveBeenCalled();
    });

    it("lists the section's own templates with no switch or company default, and says only its rollcall uses them", () => {
        const wrapper = sectionPage();

        expect(searchValue(wrapper, 'owner-select')).toBe('31');
        expect(wrapper.get('[data-testid="section-note"]').text()).toContain("1/1/E/2-7 1st Section's own templates. Only this section's roll call can use them");
        expect(wrapper.find('[data-testid="template-row-40"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="switch-40"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="make-default-40"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="nothing-switched-on"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="template-form"]').exists()).toBe(true);
    });

    it("opens another of the section's templates by the section", async () => {
        const wrapper = sectionPage({ templates: [...OWN, { ...OWN[0], id: 41, name: 'Second' }] });

        await wrapper.get('[data-testid="open-template-41"]').trigger('click');

        expect(routerGet).toHaveBeenCalledWith('/settings/templates', { section: 31, template: 41 }, { preserveScroll: true });
    });

    it('says when the section has none yet, and shows no editor', () => {
        const wrapper = sectionPage({ templates: [], template: null, active: null, history: [], canManage: false });

        expect(wrapper.get('[data-testid="no-section-templates"]').text()).toContain('This section has no templates of its own yet.');
        expect(wrapper.find('[data-testid="template-form"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="new-template"]').exists()).toBe(true);
    });

    it('adds a template to the section, from the starter when it has none', async () => {
        const wrapper = sectionPage({ templates: [], template: null, active: null, history: [], canManage: false });

        await wrapper.get('[data-testid="new-template"]').trigger('click');
        await flushPromises();
        expect(document.body.querySelector('[data-testid="create-dialog"]').textContent).toContain("for 1/1/E/2-7 1st Section's roll call only");

        createState.name = 'Our layout';
        createState.reason = 'Our own post';
        await nextTick();
        document.body.querySelector('[data-testid="create-confirm"]').click();
        await flushPromises();

        expect(createPost).toHaveBeenCalledWith('/settings/templates/new', expect.objectContaining({ preserveScroll: true }));
        expect(createState.section_id).toBe(31);
        expect(createState.body).toBe(STARTER);
    });

    it("shows the section's template read-only to someone who only reads it", () => {
        const wrapper = sectionPage({ canManage: false, canManageSection: false });

        expect(wrapper.find('[data-testid="new-template"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="template-form"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="template-readonly"]').text()).toBe('[B]second[/B]');
    });

    it('keeps the controls, disabled, while previewing', () => {
        mockPage.props = { viewAs: { kind: 'unit', designation: '1/1/E/2-7', label: 'SGT Vasquez.R', admin: true } };
        const wrapper = sectionPage({ isAdmin: false, canManage: false, canManageSection: false });

        expect(wrapper.get('[data-testid="new-template"]').attributes('aria-disabled')).toBe('true');
        expect(wrapper.get('[data-testid="save-template-readonly"]').attributes('aria-disabled')).toBe('true');
    });

    it('creates a company template with no section when the company is open', async () => {
        const wrapper = page({ sections: SECTIONS });

        await wrapper.get('[data-testid="new-template"]').trigger('click');
        await flushPromises();
        createState.name = 'Company layout';
        createState.reason = 'why';
        await nextTick();
        document.body.querySelector('[data-testid="create-confirm"]').click();
        await flushPromises();

        expect(createState.company_id).toBe(1);
        expect(createState.section_id).toBeNull();
    });

    it('shows no battalion switch any more', () => {
        expect(page().find('[data-testid="template-policy"]').exists()).toBe(false);
    });
});

// 06DEC26: the ICS messages are templates too, on their own tab, in three kinds, with the ICS codes.
describe('the ICS tab', () => {
    const TYPES = [
        { value: 'rollcall_bbcode', short: 'Roll call', label: 'Roll call BBCode' },
        { value: 'ics_new_trooper', short: 'New trooper', label: 'ICS for a new trooper' },
        { value: 'ics_reenlistment', short: 'Re-enlistment', label: 'ICS for a re-enlistment' },
        { value: 'ics_transfer', short: 'Incoming transfer', label: 'ICS for an incoming transfer' },
    ];
    const CODES = { display_name: 'Short rank and username', unit: "The section's callsign", sender: 'You, the leader sending it', from_unit: 'Where a trooper who transferred in came from' };
    const ICS_BODY = 'Hello {{display_name}}, welcome to {{unit}} from {{from_unit}}.\n{{sender}}';
    const ics = (overrides = {}) =>
        page({
            artifactType: { value: 'ics_transfer', label: 'ICS for an incoming transfer', short: 'Incoming transfer', kind: 'ics' },
            types: TYPES,
            codes: CODES,
            active: { ...VERSION_2, body: ICS_BODY },
            history: [{ ...VERSION_2, body: ICS_BODY, isActive: true }],
            starter: 'Hello {{display_name}}',
            maxBodyLength: 10000,
            ...overrides,
        });

    it('shows the roll call and ICS tabs, the three ICS kinds, and the kind open', () => {
        const wrapper = ics();

        expect(wrapper.get('[data-testid="template-tab-ics"]').attributes('aria-selected')).toBe('true');
        expect(wrapper.get('[data-testid="template-tab-rollcall"]').attributes('aria-selected')).toBe('false');
        expect(wrapper.findAll('[data-testid="ics-kinds"] button').map((button) => button.text())).toEqual(['New trooper', 'Re-enlistment', 'Incoming transfer']);
        expect(wrapper.get('[data-testid="ics-kind-ics_transfer"]').attributes('aria-pressed')).toBe('true');
        expect(wrapper.get('[data-testid="ics-intro"]').text()).toContain('a new trooper, a re-enlistment and an incoming transfer');
    });

    it('opens another kind, or the roll call, for the same company', async () => {
        const wrapper = ics();

        await wrapper.get('[data-testid="ics-kind-ics_reenlistment"]').trigger('click');
        expect(routerGet).toHaveBeenLastCalledWith('/settings/templates', { type: 'ics_reenlistment', company: 1 }, expect.anything());

        await wrapper.get('[data-testid="template-tab-rollcall"]').trigger('mousedown', { button: 0 });
        expect(routerGet).toHaveBeenLastCalledWith('/settings/templates', { company: 1 }, expect.anything());
    });

    it('keeps the kind when another template is opened', async () => {
        await ics().get('[data-testid="open-template-5"]').trigger('click');

        expect(routerGet).toHaveBeenLastCalledWith('/settings/templates', { type: 'ics_transfer', company: 1, template: 5 }, expect.anything());
    });

    it('lists the ICS codes, offers them in the editor, and previews the message for a sample trooper', async () => {
        const wrapper = ics();

        expect(wrapper.findAll('[data-testid^="legend-entry-"]').map((entry) => entry.attributes('data-testid'))).toEqual([
            'legend-entry-display_name',
            'legend-entry-unit',
            'legend-entry-sender',
            'legend-entry-from_unit',
        ]);
        expect(wrapper.find('[data-testid="tool-table"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="tool-image-rc"]').exists()).toBe(false);

        await new Promise((resolve) => setTimeout(resolve, 300));
        expect(wrapper.get('[data-testid="template-preview-note"]').text()).toContain('a sample trooper');
        expect(wrapper.get('[data-testid="template-preview-post"]').text()).toContain('Hello PVT Reyes.M, welcome to 1/1/A/1-7 from 2/2/B/1-7.');
    });

    it('marks a code the ICS message does not have, in the server words', async () => {
        const wrapper = ics();
        formState.body = 'Hi {{week}}';
        await nextTick();

        expect(wrapper.get('[data-testid="template-problem-message"]').text()).toBe(
            'There is no code {{week}}. Use one of: {{display_name}}, {{unit}}, {{sender}}, {{from_unit}}.',
        );
    });

    it('adds a new template of the kind open', async () => {
        const wrapper = ics();
        await wrapper.get('[data-testid="new-template"]').trigger('click');
        createState.name = 'Ours';
        createState.reason = 'why';
        await nextTick();
        await field('create-confirm').click();

        expect(createState.type).toBe('ics_transfer');
        expect(createPost).toHaveBeenCalledWith('/settings/templates/new', expect.anything());
    });
});
