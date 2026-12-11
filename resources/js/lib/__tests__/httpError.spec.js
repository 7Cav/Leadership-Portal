import { describe, expect, it, vi } from 'vitest';
import { httpErrorMessage, onHttpException, onPreviewHttpException, quietHttpException } from '../httpError';

describe('httpError', () => {
    it.each([
        [403, 'The unit was not saved. You are not allowed to do that; reload the page, or exit view as first.'],
        [419, 'The unit was not saved. Your session expired; reload the page and try again.'],
        [429, 'The unit was not saved. Too many requests; wait a minute and try again.'],
        [500, 'The unit was not saved (error 500). Try again.'],
    ])('says what to do after a %i', (status, expected) => {
        expect(httpErrorMessage({ status }, 'The unit was not saved')).toBe(expected);
    });

    it('hands the message on and stops Inertia showing its own error dialog', () => {
        const show = vi.fn();

        expect(onHttpException('The unit was not saved', show)({ status: 503 })).toBe(false);
        expect(show).toHaveBeenCalledWith('The unit was not saved (error 503). Try again.');
    });

    it('lets the blocked page through after a preview switch, and treats any other refusal as a failure', () => {
        const show = vi.fn();
        const handler = onPreviewHttpException('The preview did not start', show);

        expect(handler({ status: 403, data: { component: 'Blocked', props: {} } })).toBe(true);
        expect(show).not.toHaveBeenCalled();
        expect(handler({ status: 403, data: { component: 'Roster', props: {} } })).toBe(false);
        expect(show).toHaveBeenCalledWith('The preview did not start. You are not allowed to do that; reload the page, or exit view as first.');
    });
});

describe('quietHttpException', () => {
    it('turns a plain error page into one short message and stops the full-screen dialog', () => {
        const show = vi.fn();

        expect(quietHttpException({ status: 403, headers: {}, data: '<html>View as is a read-only preview.</html>' }, show)).toBe(false);
        expect(show).toHaveBeenCalledWith('Read-only while viewing as someone. Exit view to make changes.');

        show.mockClear();
        expect(quietHttpException({ status: 500, headers: {}, data: '<html></html>' }, show)).toBe(false);
        expect(show.mock.calls[0][0]).toContain('That did not go through (error 500)');
    });

    it('leaves a page of this app to render', () => {
        const show = vi.fn();

        expect(quietHttpException({ status: 403, headers: { 'x-inertia': 'true' }, data: {} }, show)).toBeUndefined();
        expect(show).not.toHaveBeenCalled();
    });
});
