import { describe, expect, it } from 'vitest';
import { setupGapPostMessage, setupGapView } from '../setupGaps';

const gap = (code, replaces = null) => ({ code, short: code, title: `Title ${code}`, message: `Contact S6 with code ${code}.`, replaces, fix: null });

describe('setupGapView', () => {
    it('shows nothing for a section with no gaps', () => {
        expect(setupGapView([], null)).toEqual({ notices: [], slot: null, coversTelemetry: false, post: null });
        expect(setupGapView(undefined, null).notices).toEqual([]);
    });

    it('gives every gap a notice of its own except the practice slot, which the slot notice carries', () => {
        const view = setupGapView([gap('RC-101'), gap('RC-106', 'slot'), gap('RC-107', 'post')], null);

        expect(view.notices.map((g) => g.code)).toEqual(['RC-101', 'RC-107']);
        expect(view.slot.code).toBe('RC-106');
        expect(view.post.code).toBe('RC-107');
    });

    it('covers the capture notice only while it says capture is not set up', () => {
        const gaps = [gap('RC-104', 'telemetry')];

        expect(setupGapView(gaps, { state: 'not_configured', detail: 'no_server' }).coversTelemetry).toBe(true);
        expect(setupGapView(gaps, { state: 'failed', detail: null }).coversTelemetry).toBe(false);
        expect(setupGapView(gaps, null).coversTelemetry).toBe(false);
        expect(setupGapView([gap('RC-101')], { state: 'not_configured', detail: null }).coversTelemetry).toBe(false);
    });
});

describe('setupGapPostMessage', () => {
    it('reads the title and the message, with the code', () => {
        expect(setupGapPostMessage(gap('RC-108', 'post'))).toBe('Title RC-108. Contact S6 with code RC-108.');
    });
});
