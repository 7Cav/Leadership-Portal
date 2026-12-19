import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import WalkthroughVideo from '../WalkthroughVideo.vue';
import film from '@/lib/walkthrough.json';

describe('WalkthroughVideo', () => {
    it('shows the film with its poster, one chapter button per chapter and every caption as text', () => {
        const card = mount(WalkthroughVideo);
        const video = card.get('[data-testid="docs-walkthrough-video"]');

        expect(video.attributes('poster')).toBe(film.poster);
        expect(video.attributes('preload')).toBe('none');
        expect(video.get('source').attributes('src')).toBe(film.video);
        expect(card.findAll('[data-testid="docs-walkthrough-chapters"] button')).toHaveLength(film.chapters.length);
        const transcript = card.get('[data-testid="docs-walkthrough-transcript"]').text();
        for (const line of film.chapters.flatMap((chapter) => chapter.captions)) {
            expect(transcript).toContain(line);
        }
        expect(card.get('[data-testid="docs-walkthrough-length"]').text()).toBe(`Video, about ${Math.round(film.seconds / 60)} minutes`);
    });

    // The files are served as immutable for a year, behind a CDN too, so a re-film must change their addresses
    // (18DEC26): each carries its file's hash, which the filming script writes. A file swapped by hand fails here.
    it("gives the film and its poster addresses that carry each file's hash", () => {
        const hash = (url) => createHash('sha256').update(readFileSync(`public${url.split('?')[0]}`)).digest('hex').slice(0, 12);

        expect(film.video).toBe(`/guide-img/walkthrough/leaders-week.webm?v=${hash(film.video)}`);
        expect(film.poster).toBe(`/guide-img/walkthrough/leaders-week.png?v=${hash(film.poster)}`);
    });

    it('names each chapter button with the time it plays from', () => {
        const card = mount(WalkthroughVideo);
        const second = film.chapters[1];
        const label = card.findAll('[data-testid="docs-walkthrough-chapters"] button')[1].attributes('aria-label');

        expect(label).toBe(`Play from ${Math.floor(second.start / 60)}:${String(Math.floor(second.start) % 60).padStart(2, '0')}: ${second.title}`);
    });

    it('seeks a loaded film to the chapter and plays it', async () => {
        const card = mount(WalkthroughVideo, { attachTo: document.body });
        const video = card.get('video').element;
        Object.defineProperty(video, 'readyState', { value: 1 });
        video.play = vi.fn(() => Promise.resolve());

        await card.findAll('[data-testid="docs-walkthrough-chapters"] button')[2].trigger('click');

        expect(video.currentTime).toBe(film.chapters[2].start);
        expect(video.play).toHaveBeenCalled();
        card.unmount();
    });

    it('loads a film that has not loaded yet before seeking, since a time set first is dropped', async () => {
        const card = mount(WalkthroughVideo, { attachTo: document.body });
        const video = card.get('video').element;
        Object.defineProperty(video, 'readyState', { value: 0 });
        video.load = vi.fn();
        video.play = vi.fn(() => Promise.resolve());

        await card.findAll('[data-testid="docs-walkthrough-chapters"] button')[3].trigger('click');
        expect(video.load).toHaveBeenCalled();
        expect(video.play).not.toHaveBeenCalled();

        video.dispatchEvent(new Event('loadedmetadata'));
        expect(video.currentTime).toBe(film.chapters[3].start);
        expect(video.play).toHaveBeenCalled();
        card.unmount();
    });
});
