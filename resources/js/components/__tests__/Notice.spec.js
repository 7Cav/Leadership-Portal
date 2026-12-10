import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import { PhLock } from '@phosphor-icons/vue';
import Notice from '../Notice.vue';

const notice = (props = {}, slots = { default: 'Body' }) => mount(Notice, { props, slots });

// FNotice (rework/foundation) as the one page message (Story 10.3): four tones, a title, a body and an action.
describe('Notice', () => {
    it.each([
        ['critical', 'alert', 'border-destructive/40'],
        ['warning', 'alert', 'border-warning/45'],
        ['info', 'status', 'border-info/35'],
        ['success', 'status', 'border-success/40'],
    ])('draws a %s notice as a %s in its tone', (tone, role, border) => {
        const wrapper = notice({ tone, title: 'Title' });

        expect(wrapper.attributes('role')).toBe(role);
        expect(wrapper.classes()).toContain(border);
        expect(wrapper.attributes('data-tone')).toBe(tone);
    });

    it('is an info status when no tone is given', () => {
        expect(notice().attributes('role')).toBe('status');
        expect(notice().attributes('data-tone')).toBe('info');
    });

    it('shows its title, its body and its action', () => {
        const wrapper = notice({ title: 'Roster · last sync failed' }, { default: 'Try again later.', action: '<button>Retry</button>' });

        expect(wrapper.get('p.font-semibold').text()).toBe('Roster · last sync failed');
        expect(wrapper.text()).toContain('Try again later.');
        expect(wrapper.get('button').text()).toBe('Retry');
    });

    it('may carry only a body, as a one-line message has no title', () => {
        const wrapper = notice({ tone: 'warning' }, { default: 'Data may be stale.' });

        expect(wrapper.find('p.font-semibold').exists()).toBe(false);
        expect(wrapper.text()).toBe('Data may be stale.');
    });

    it('hides its icon from a screen reader and takes another icon when given one', () => {
        expect(notice().get('svg').attributes('aria-hidden')).toBe('true');

        const custom = notice({ icon: PhLock });
        expect(custom.findComponent(PhLock).exists()).toBe(true);
    });

    it('drops the tint for a quiet info notice (a plain state, such as departed or on LOA)', () => {
        const wrapper = notice({ quiet: true });

        expect(wrapper.classes()).toContain('border-border');
        expect(wrapper.classes()).not.toContain('bg-info/6');
        expect(wrapper.get('svg').classes()).toContain('text-muted-foreground');
    });

    it('keeps the yellow heads-up icon for a mild warning', () => {
        const wrapper = notice({ tone: 'warning', mild: true });

        expect(wrapper.attributes('role')).toBe('alert');
        expect(wrapper.get('svg').classes()).toContain('text-alert-medium');
    });

    it('stays polite when asked, for a warning that comes and goes while the user types', () => {
        expect(notice({ tone: 'warning', live: 'status' }).attributes('role')).toBe('status');
    });

    it('passes attributes through to its box', () => {
        const wrapper = mount(Notice, { attrs: { 'data-testid': 'n', class: 'mt-3' } });

        expect(wrapper.attributes('data-testid')).toBe('n');
        expect(wrapper.classes()).toContain('mt-3');
    });
});
