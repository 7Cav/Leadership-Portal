import { describe, expect, it } from 'vitest';
import { postCheck } from '../postCheck';
import { HAIR_SPACE } from '../forumDate';

const AT = '2026-12-13T14:02:00+00:00';
const CHECKED = `13DEC26 14${HAIR_SPACE}02Z`;

describe('post check', () => {
    it('says nothing with no thread link', () => {
        expect(postCheck(null)).toBeNull();
    });

    it('says the post is not checked before the first read', () => {
        expect(postCheck({ status: null, detail: null, at: null })).toEqual({ state: 'pending', text: 'Not checked yet', checked: null });
    });

    it('says quietly when the post was found, and when', () => {
        expect(postCheck({ status: 'found', detail: null, at: AT })).toEqual({ state: 'found', text: `Post found in the thread, checked ${CHECKED}`, checked: CHECKED });
    });

    it('gives each flag its reason', () => {
        const text = (status, detail = null) => postCheck({ status, detail, at: AT }).text;

        expect(postCheck({ status: 'missing', detail: null, at: AT })).toMatchObject({ state: 'flagged', checked: CHECKED });
        expect(text('missing')).toBe('The thread has no opening post. Check the link points at the thread you started.');
        expect(text('hidden', 'deleted')).toBe('The opening post of the thread is deleted.');
        expect(text('hidden', 'moderated')).toBe('Your post in the thread is awaiting moderation.');
        expect(text('not_leader', 'Nextdoor.N')).toBe('The thread was started by Nextdoor.N, who leads neither this section nor a unit above it.');
        expect(text('shared', 'the roll call of 3/1/A/1-7 for the week ending 09OCT26')).toBe(
            'This thread is also linked as the roll call of 3/1/A/1-7 for the week ending 09OCT26. Each roll call needs its own thread.',
        );
        expect(text('unreadable', 'the thread has more than 20 pages of replies')).toBe('The portal could not read the thread: the thread has more than 20 pages of replies.');
    });

    it('still flags a result it has no words for', () => {
        expect(postCheck({ status: 'something_new', detail: null, at: AT }).state).toBe('flagged');
    });
});
