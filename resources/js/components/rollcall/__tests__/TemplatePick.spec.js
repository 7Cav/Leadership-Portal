import { afterEach, describe, expect, it } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import TemplatePick from '../TemplatePick.vue';
import { chooseSearch, searchLabels } from '@/testing/searchSelect';

enableAutoUnmount(afterEach);

const OPTIONS = [
    { id: 5, name: 'Regiment default', isRegimentDefault: true, isSection: false, version: 1 },
    { id: 11, name: 'Our own', isRegimentDefault: false, isSection: true, version: 2 },
    { id: 7, name: 'Bravo standard', isRegimentDefault: false, isSection: false, version: 3 },
    { id: 9, name: 'Training (from A/1-7)', isRegimentDefault: false, isSection: false, version: 1 },
];
const factory = (picker = {}, props = {}) =>
    mount(TemplatePick, { props: { picker: { options: OPTIONS, picked: null, moved: null, ...picker }, template: { name: 'Bravo standard', source: 'company' }, ...props } });

describe('TemplatePick', () => {
    it("marks the regiment default and the section's own, and lists a copy from a move like any company template", () => {
        const labels = searchLabels(factory(), 'template-pick-select');

        expect(labels).toEqual(['Company default', 'Regiment default (regiment)', 'Our own (this section)', 'Bravo standard', 'Training (from A/1-7)']);
    });

    it("emits a pick of the section's own template", async () => {
        const wrapper = factory();
        await chooseSearch(wrapper, 'template-pick-select', '11');

        expect(wrapper.emitted('pick')).toEqual([[11]]);
    });

    it('emits the pick, or null for the company default, and not a pick that changes nothing', async () => {
        const wrapper = factory({ picked: 9 });
        await chooseSearch(wrapper, 'template-pick-select', '7');
        await chooseSearch(wrapper, 'template-pick-select', '');
        await chooseSearch(wrapper, 'template-pick-select', '9');

        expect(wrapper.emitted('pick')).toEqual([[7], [null]]);
    });

    it('says the regiment default is only a starting point, and links a leader who can edit templates to make their own', () => {
        const onDefault = { template: { name: 'Regiment default', source: 'default' }, sectionId: 42 };

        expect(factory().find('[data-testid="template-default-hint"]').exists()).toBe(false);

        const leader = factory({}, { ...onDefault, canEditTemplates: true });
        expect(leader.get('[data-testid="template-default-hint"]').text()).toContain('only a starting point');
        expect(leader.get('[data-testid="template-default-link"]').attributes('href')).toBe('/settings/templates?section=42');

        const reader = factory({}, onDefault);
        expect(reader.find('[data-testid="template-default-link"]').exists()).toBe(false);
        expect(reader.get('[data-testid="template-default-hint"]').text()).toContain('company command can make one');
    });

    it('shows the hint when a leader picked the regiment default by name', () => {
        const wrapper = factory({ picked: 5 }, { template: { name: 'Regiment default', source: 'picked' } });

        expect(wrapper.find('[data-testid="template-default-hint"]').exists()).toBe(true);
    });

    it('tells a moved platoon which template it now uses when the company switched its copy off', () => {
        const wrapper = factory({ moved: { from: 'A/1-7', copy: 'Training (from A/1-7)', using: 'Bravo standard' } });
        const notice = wrapper.get('[data-testid="template-moved"]');

        expect(notice.attributes('role')).toBe('status');
        expect(notice.text()).toContain('moved here from A/1-7');
        expect(notice.text()).toContain('came along as Training (from A/1-7), which is switched off here. The post now uses Bravo standard.');
        expect(notice.text()).not.toContain('battalion');
    });

    it('says nothing about a move when the platoon never moved', () => {
        expect(factory().find('[data-testid="template-moved"]').exists()).toBe(false);
    });

    it('is disabled with the reason when the viewer may not pick', () => {
        const select = factory({}, { disabledReason: 'Read-only while viewing as 1/1/A/1-7' }).get('[data-testid="template-pick-select"]');

        expect(select.attributes('disabled')).toBeDefined();
        expect(select.attributes('title')).toBe('Read-only while viewing as 1/1/A/1-7');
    });
});
