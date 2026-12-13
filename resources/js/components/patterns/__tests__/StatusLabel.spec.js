import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import { PhWarning } from '@phosphor-icons/vue';
import StatusLabel from '../StatusLabel.vue';
import { rankStatus } from '@/lib/roster';
import { statusLabel } from '@/lib/reportRollup';

const label = (props = {}, word = 'Sent') => mount(StatusLabel, { props, slots: { default: word } });

// One status label for a report, a leave and a rank (Story 10.4); the LOA states are in StatusLabelLoa.spec.js.
describe('StatusLabel', () => {
    it('draws the word in its tone, with an icon hidden from a screen reader', () => {
        const wrapper = label({ tone: 'good', icon: PhWarning });

        expect(wrapper.text()).toBe('Sent');
        expect(wrapper.classes()).toContain('text-success');
        expect(wrapper.get('svg').attributes('aria-hidden')).toBe('true');
    });

    it('dashes an unsettled state and names the hint on hover', () => {
        const wrapper = label({ dashed: true, hint: 'Nothing started yet' });

        expect(wrapper.classes()).toContain('border-dashed');
        expect(wrapper.attributes('title')).toBe('Nothing started yet');
        expect(wrapper.element.tagName).not.toBe('BUTTON');
    });

    it('anchors the details popover to the label itself, not the tooltip around it', async () => {
        const wrapper = mount(StatusLabel, {
            props: { tone: 'warn', hint: 'LOA until 20OCT26', details: ['LOA from 05OCT26 to 20OCT26'], testid: 'loa' },
            slots: { default: 'LOA ends in 2d' },
            attachTo: document.body,
        });

        await wrapper.get('button').trigger('click');
        await new Promise((resolve) => setTimeout(resolve, 0));

        const content = wrapper.findComponent({ name: 'PopperContent' });
        expect(content.exists()).toBe(true);
        expect(content.props('reference')).toBe(wrapper.get('button').element);
        wrapper.unmount();
    });

    it('passes attributes through to the label', () => {
        expect(mount(StatusLabel, { attrs: { 'data-status': 'sent', class: 'w-12' } }).attributes()).toMatchObject({ 'data-status': 'sent', class: expect.stringContaining('w-12') });
    });

    describe('a rank (was RankBadge)', () => {
        const rank = (r, title) => label(rankStatus(r, title), r);

        it('fills commissioned officers solid', () => {
            expect(rank('CPT').classes()).toContain('bg-foreground');
            expect(rank('2LT').classes()).toContain('bg-foreground');
        });

        it('outlines warrant officers like NCOs, strong, instead of filling them', () => {
            for (const r of ['WO1', 'CW2', 'CW3', 'CW4', 'CW5', 'SGT']) {
                expect(rank(r).classes()).not.toContain('bg-foreground');
                expect(rank(r).classes()).toEqual(expect.arrayContaining(['border-foreground/30', 'text-foreground']));
            }
        });

        it('mutes enlisted ranks', () => {
            expect(rank('PFC').classes()).toContain('text-muted-foreground');
        });

        it('names the rank in full on hover, or the title given', () => {
            expect(rank('SGT').attributes('title')).toBe('Sergeant');
            expect(rank('SGT', 'Sergeant (acting)').attributes('title')).toBe('Sergeant (acting)');
            expect(rankStatus(null).hint).toBe('Rank unknown');
        });
    });

    describe('a report status (was Reports/StatusPill)', () => {
        it.each([
            ['sent', 'text-success', false],
            // The picked Epic 5 briefing's tones (Story 10.16): a draft is work in hand, holding waits on the chain below.
            ['draft', 'text-info', false],
            ['holding', 'text-warning', false],
            ['not_started', 'text-muted-foreground', false],
        ])('draws %s in its tone with an icon', (status, tone, dashed) => {
            const wrapper = label(statusLabel(status));

            expect(wrapper.classes()).toContain(tone);
            expect(wrapper.classes().includes('border-dashed')).toBe(dashed);
            expect(wrapper.find('svg').exists()).toBe(true);
        });
    });
});
