import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import MissingCallsigns from '../MissingCallsigns.vue';

const LinkStub = { props: ['href'], template: '<a :href="href"><slot /></a>' };
const mountWith = (groups) => mount(MissingCallsigns, { props: { groups }, global: { stubs: { Link: LinkStub } } });
const troopers = (n) => Array.from({ length: n }, (_, i) => ({ id: i + 1, name: `PVT Pilot${i + 1}.A` }));

describe('MissingCallsigns', () => {
    it('shows nothing when everyone with wings has a callsign', () => {
        expect(mountWith([]).find('[data-testid="missing-callsigns-banner"]').exists()).toBe(false);
    });

    it('names each AO, links each trooper to their page and says who gives callsigns', () => {
        const wrapper = mountWith([{ game: 'DCS World', staff: 'Company HQ', count: 1, troopers: troopers(1) }]);

        expect(wrapper.get('[data-testid="missing-callsign-group"]').text()).toContain('1 trooper has DCS World wings but no callsign');
        expect(wrapper.get('[data-testid="missing-callsign-trooper"]').attributes('href')).toBe('/troopers/1');
        expect(wrapper.text()).toContain('As Company HQ, give them a callsign on their trooper page, under Aviator callsign.');
    });

    it('folds a long list behind Show all', async () => {
        const wrapper = mountWith([{ game: 'DCS World', staff: 'Company HQ', count: 7, troopers: troopers(7) }]);

        expect(wrapper.findAll('[data-testid="missing-callsign-trooper"]')).toHaveLength(5);
        await wrapper.get('[data-testid="missing-callsign-toggle"]').trigger('click');
        expect(wrapper.findAll('[data-testid="missing-callsign-trooper"]')).toHaveLength(7);
    });
});
