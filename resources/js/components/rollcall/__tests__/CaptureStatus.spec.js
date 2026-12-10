import { afterEach, describe, expect, it } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import CaptureStatus from '../CaptureStatus.vue';

enableAutoUnmount(afterEach);
const LinkStub = { props: ['href'], template: '<a :href="href"><slot /></a>' };
const factory = (props) => mount(CaptureStatus, { props, global: { stubs: { Link: LinkStub } } });

describe('CaptureStatus', () => {
    it('says where the capture came from and how many players matched, with the window in the tooltip', () => {
        const wrapper = factory({
            capture: { source: 'crcon', capturedAt: '2026-10-08T21:05:00+00:00', seen: 11, matched: 9 },
            windowStart: '2026-10-08T19:00:00+00:00',
            windowEnd: '2026-10-08T21:00:00+00:00',
        });

        const line = wrapper.get('[data-testid="capture-banner"]');
        expect(line.text()).toContain('Read from');
        expect(wrapper.get('[data-testid="capture-matched"]').text()).toBe('· 9 of 11 players matched');
        expect(line.attributes('title')).toContain('window');
        expect(line.attributes('title')).toContain('read ');
    });

    it('names the server by its display name when one is stored, as picked, else the source (Story 10.13 story match)', () => {
        const capture = { source: 'crcon', capturedAt: '2026-10-08T21:05:00+00:00', seen: 6, matched: 4 };

        expect(factory({ capture: { ...capture, serverName: '7Cav HLL #2' } }).get('[data-testid="capture-banner"]').text()).toContain('Read from 7Cav HLL #2');
        expect(factory({ capture: { ...capture, serverName: null } }).get('[data-testid="capture-banner"]').text()).not.toContain('7Cav HLL #2');
    });

    it('says the server could not be read, when it was last tried, and offers Try now', async () => {
        const wrapper = factory({
            telemetry: { state: 'failed', detail: 'unreachable', canRetry: true, lastAttemptAt: '2026-10-08T21:05:00+00:00', platformLabel: 'Hell Let Loose', source: 'crcon' },
            editable: true,
        });

        expect(wrapper.get('[data-testid="telemetry-banner"]').text()).toContain('The server could not be read');
        expect(wrapper.text()).toContain('last tried');
        await wrapper.get('[data-testid="telemetry-retry"]').trigger('click');
        expect(wrapper.emitted('retry')).toHaveLength(1);
    });

    it('holds Try now while it runs or the page is read only', () => {
        const telemetry = { state: 'failed', detail: 'unreachable', canRetry: true, lastAttemptAt: null, platformLabel: 'Hell Let Loose' };

        expect(factory({ telemetry, editable: false }).get('[data-testid="telemetry-retry"]').attributes('disabled')).toBeDefined();
        expect(factory({ telemetry, editable: true, retrying: true }).get('[data-testid="telemetry-retry"]').text()).toBe('Trying');
    });

    it('names the error when the portal itself failed', () => {
        const wrapper = factory({ telemetry: { state: 'failed', detail: 'internal_error', canRetry: false, platformLabel: 'Hell Let Loose' } });

        expect(wrapper.get('[data-testid="telemetry-reason"]').text()).toBe('The portal hit an error capturing this practice. Nothing was pre-filled.');
        expect(wrapper.find('[data-testid="telemetry-retry"]').exists()).toBe(false);
    });

    it('says when no server is set up, linking to Games and servers', () => {
        const wrapper = factory({ telemetry: { state: 'unavailable', detail: 'no_server', platformLabel: 'Hell Let Loose' } });

        expect(wrapper.get('[data-testid="telemetry-banner"]').text()).toContain('No server set up for this section');
        expect(wrapper.get('[data-testid="telemetry-games"]').attributes('href')).toBe('/settings/games');
    });

    it('says when the game cannot be read at all', () => {
        const wrapper = factory({ telemetry: { state: 'unavailable', detail: 'impossible', platformLabel: 'DCS' } });

        expect(wrapper.text()).toContain("Server data can't be read automatically for DCS");
    });
});
