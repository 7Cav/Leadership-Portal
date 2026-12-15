import { afterEach, describe, expect, it } from 'vitest';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import PostCheck from '../PostCheck.vue';

enableAutoUnmount(afterEach);

const AT = '2026-12-13T14:02:00+00:00';
const factory = (check) => mount(PostCheck, { props: { check } });

describe('PostCheck', () => {
    it('shows nothing with no thread link', () => {
        expect(factory(null).find('[data-testid="post-check"]').exists()).toBe(false);
    });

    it('says quietly that the post is not checked yet, or was found', () => {
        const pending = factory({ status: null, detail: null, at: null }).get('[data-testid="post-check"]');
        expect(pending.element.tagName).toBe('P');
        expect(pending.text()).toBe('Not checked yet');

        const found = factory({ status: 'found', detail: null, at: AT }).get('[data-testid="post-check"]');
        expect(found.attributes('data-state')).toBe('found');
        expect(found.text()).toBe('Post found in the thread, checked 13DEC26 14 02Z');
    });

    it('warns with the reason and when it was checked', () => {
        const flagged = factory({ status: 'hidden', detail: 'deleted', at: AT }).get('[data-testid="post-check"]');

        expect(flagged.attributes('data-tone')).toBe('warning');
        expect(flagged.attributes('role')).toBe('alert');
        expect(flagged.text()).toBe('Check the roll call threadThe opening post of the thread is deleted. Checked 13DEC26 14 02Z.');
    });
});
