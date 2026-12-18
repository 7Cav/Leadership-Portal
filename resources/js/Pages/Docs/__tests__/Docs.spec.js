import { describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';
import { mount } from '@vue/test-utils';
import Index from '../Index.vue';
import Show from '../Show.vue';
import DocsTree from '@/components/docs/DocsTree.vue';

const page = reactive({ url: '/docs', props: {} });
const post = vi.fn();

vi.mock('@inertiajs/vue3', async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: '<head></head>' },
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    usePage: () => page,
    router: { post: (...args) => post(...args) },
}));

const link = (title, url, audience = 'leader', weekly = false) => ({ title, summary: `${title} summary`, url, audience, weekly });

const CONTENTS = [
    { key: 'basics', title: 'The basics', guides: [link('Read the roster', '/docs/basics/roster', 'everyone')] },
    {
        key: 'weekly-rollcall',
        title: 'Weekly rollcall',
        guides: [link('Run this week\'s rollcall', '/docs/weekly-rollcall/run', 'leader', true), link('Add a guest', '/docs/weekly-rollcall/guests')],
    },
];

const GUIDE = {
    title: 'Run this week\'s rollcall',
    summary: 'Mark attendance, confirm, post.',
    url: '/docs/weekly-rollcall/run',
    section: { key: 'weekly-rollcall', title: 'Weekly rollcall' },
    audience: 'leader',
    page: '/rollcall',
    weekly: true,
    minutes: 5,
    html: '<blockquote class="callout callout-why"><p><strong>Why this matters.</strong> It feeds the report.</p></blockquote><h2 id="open-rollcall">Open Rollcall</h2><p>Text.</p><h2 id="mark-each-trooper">Mark each trooper</h2>',
    headings: [
        { id: 'open-rollcall', text: 'Open Rollcall' },
        { id: 'mark-each-trooper', text: 'Mark each trooper' },
    ],
};

const show = (props = {}) =>
    mount(Show, {
        props: { audience: 'leader', contents: CONTENTS, search: [], feedbackUrl: null, guide: GUIDE, previous: CONTENTS[0].guides[0], next: CONTENTS[1].guides[1], ...props },
    });

describe('Docs home video walkthrough', () => {
    it('shows the video to a reader who leads a unit', () => {
        const home = mount(Index, { props: { audience: 'leader', contents: CONTENTS, search: [] } });

        expect(home.find('[data-testid="docs-walkthrough"]').exists()).toBe(true);
    });

    it('leaves the video out for a reader who leads nothing, since it follows a section leader', () => {
        const home = mount(Index, { props: { audience: 'everyone', contents: [CONTENTS[0]], search: [] } });

        expect(home.find('[data-testid="docs-walkthrough"]').exists()).toBe(false);
    });
});

describe('DocsTree', () => {
    it('lists each section and its guides, highlighting the open guide and opening its section', () => {
        const tree = mount(DocsTree, { props: { contents: CONTENTS, current: '/docs/weekly-rollcall/guests' } });
        const sections = tree.findAll('details');

        expect(sections.map((s) => s.find('summary').text())).toEqual(['The basics', 'Weekly rollcall']);
        expect(sections[0].attributes('open')).toBeUndefined();
        expect(sections[1].attributes('open')).toBeDefined();
        expect(tree.find('[aria-current="page"]').text()).toBe('Add a guest');
    });

    it('opens every section and marks docs home current on docs home', () => {
        const tree = mount(DocsTree, { props: { contents: CONTENTS, current: null } });

        expect(tree.findAll('details').every((s) => s.attributes('open') !== undefined)).toBe(true);
        expect(tree.find('[aria-current="page"]').text()).toBe('Docs home');
    });
});

describe('Docs home', () => {
    it('asks what the reader needs to do, names their role and groups their guides', () => {
        const home = mount(Index, { props: { audience: 'leader', contents: CONTENTS, search: [] } });

        expect(home.find('h1').text()).toBe('What do you need to do?');
        expect(home.get('[data-testid="docs-role"]').text()).toBe('Leadership billet');
        expect(home.findAll('[data-testid^="docs-group-"]').map((g) => g.find('h3').text())).toEqual(['Every week', 'When it comes up', 'For everyone']);
        expect(home.get('[data-testid="docs-group-weekly"]').text()).toContain('Run this week\'s rollcall summary');
    });

    it('shows one search box on docs home, not a second one above the contents', () => {
        const home = mount(Index, { props: { audience: 'leader', contents: CONTENTS, search: [] } });
        expect(home.findAll('[data-testid="docs-search-trigger"]')).toHaveLength(1);
    });

    it('points to S6 for help and shows no Start here list beside the tutorial', () => {
        const home = mount(Index, { props: { audience: 'leader', contents: CONTENTS, search: [] } });

        expect(home.get('[data-testid="docs-help"]').text()).toContain('open a ticket with S6');
        expect(home.find('[data-testid="start-here"]').exists()).toBe(false);
        expect(home.text()).not.toContain('Start here');
    });

    it('shows a trooper only For everyone, and no Admin group', () => {
        const home = mount(Index, { props: { audience: 'everyone', contents: [CONTENTS[0]], search: [] } });

        expect(home.get('[data-testid="docs-role"]').text()).toBe('Trooper');
        expect(home.findAll('[data-testid^="docs-group-"]').map((g) => g.find('h3').text())).toEqual(['For everyone']);
    });
});

describe('Guide page', () => {
    it('shows the title, summary, tags, body and the steps under "On this page"', () => {
        page.url = '/docs/weekly-rollcall/run';
        const guide = show();

        expect(guide.find('h1').text()).toBe('Run this week\'s rollcall');
        expect(guide.text()).toContain('Mark attendance, confirm, post.');
        expect(guide.get('[data-testid="guide-audience"]').text()).toBe('Every leadership billet');
        expect(guide.text()).toContain('Task takes about 5 minutes');
        expect(guide.text()).toContain('Once a week');
        expect(guide.get('[data-testid="guide-body"]').html()).toContain('<strong>Why this matters.</strong>');
        expect(guide.get('[data-testid="on-this-page"]').findAll('a[href^="#"]').map((a) => a.text())).toEqual(['Open Rollcall', 'Mark each trooper']);
    });

    it('opens the screen the guide explains, and links the previous and next guides', () => {
        const guide = show();

        expect(guide.get('[data-testid="open-in-portal"]').attributes('href')).toBe('/rollcall');
        expect(guide.get('[data-testid="open-in-portal"]').text()).toBe('Open Roll call');
        expect(guide.find('a[rel="prev"]').attributes('href')).toBe('/docs/basics/roster');
        expect(guide.get('[data-testid="next-guide"]').attributes('href')).toBe('/docs/weekly-rollcall/guests');
    });

    it('offers no "Open in portal" for a page with parts that depend on the reader', () => {
        const guide = show({ guide: { ...GUIDE, page: '/reports/{unit}/{week}' } });

        expect(guide.find('[data-testid="open-in-portal"]').exists()).toBe(false);
    });

    it('says where the reader came from when the "?" help opened it', () => {
        page.url = '/docs/weekly-rollcall/run?from=/rollcall';
        const guide = show();

        expect(guide.get('[data-testid="came-from"]').text()).toContain('You opened this from Roll call.');
        expect(guide.get('[data-testid="came-from"] a').attributes('href')).toBe('/rollcall');

        page.url = '/docs/weekly-rollcall/run';
        expect(show().find('[data-testid="came-from"]').exists()).toBe(false);
    });

    it('thanks a Yes, and sends a No to the feedback link when one is set', async () => {
        const open = vi.spyOn(window, 'open').mockImplementation(() => null);

        const yes = show();
        await yes.get('[data-testid="guide-feedback"]').findAll('button')[0].trigger('click');
        expect(yes.get('[data-testid="guide-feedback"]').text()).toBe('Thanks.');

        const no = show({ feedbackUrl: 'https://7cav.us/threads/portal-docs.1/' });
        await no.get('[data-testid="guide-feedback"]').findAll('button')[1].trigger('click');
        expect(open).toHaveBeenCalledWith('https://7cav.us/threads/portal-docs.1/', '_blank', 'noopener');

        open.mockClear();
        const unset = show();
        await unset.get('[data-testid="guide-feedback"]').findAll('button')[1].trigger('click');
        expect(open).not.toHaveBeenCalled();
        expect(unset.get('[data-testid="guide-feedback"]').text()).toContain('open a ticket with S6');
        open.mockRestore();
    });

    it('logs each press against the guide', async () => {
        post.mockClear();
        vi.spyOn(window, 'open').mockImplementation(() => null);

        await show().get('[data-testid="guide-feedback"]').findAll('button')[0].trigger('click');
        await show().get('[data-testid="guide-feedback"]').findAll('button')[1].trigger('click');

        expect(post.mock.calls.map(([url, data]) => [url, data])).toEqual([
            ['/docs/weekly-rollcall/run/feedback', { answer: 'yes' }],
            ['/docs/weekly-rollcall/run/feedback', { answer: 'no' }],
        ]);
        window.open.mockRestore();
    });

    it('shows an Admin each answer as a share with its count, and who pressed what', async () => {
        const ratings = {
            total: 10,
            yes: { count: 9, percent: 90 },
            no: { count: 1, percent: 10 },
            log: [{ id: 3, user: 'Taylor.C', answer: 'no', at: '2026-12-18T14:05:00+00:00' }],
        };
        const guide = show({ ratings });

        expect(guide.get('[data-testid="guide-ratings"]').text()).toContain('Admin only');
        expect(guide.get('[data-testid="guide-ratings-yes"]').text()).toBe('Yes90% (9)');
        expect(guide.get('[data-testid="guide-ratings-no"]').text()).toBe('No10% (1)');
        expect(guide.get('[data-testid="guide-ratings-log"] tbody').text()).toContain('Taylor.C');
        expect(guide.get('[data-testid="guide-ratings-log"] tbody').text()).toContain('18DEC26');

        // Pressing keeps the figures on screen; the server sends the new ones.
        await guide.get('[data-testid="guide-feedback"]').findAll('button')[0].trigger('click');
        expect(guide.find('[data-testid="guide-ratings"]').exists()).toBe(true);
    });

    it('does not log a press during a view as, which is read only', async () => {
        post.mockClear();
        page.props = { viewAs: { label: 'Taylor.C' } };

        const guide = show();
        await guide.get('[data-testid="guide-feedback"]').findAll('button')[0].trigger('click');

        expect(guide.get('[data-testid="guide-feedback"]').text()).toBe('Thanks.');
        expect(post).not.toHaveBeenCalled();
        page.props = {};
    });

    it('shows readers who are not Admins no answers', () => {
        expect(show().find('[data-testid="guide-ratings"]').exists()).toBe(false);
    });

    it('says so when nobody has answered yet', () => {
        const guide = show({ ratings: { total: 0, yes: { count: 0, percent: 0 }, no: { count: 0, percent: 0 }, log: [] } });

        expect(guide.get('[data-testid="guide-ratings"]').text()).toContain('Nobody has answered yet.');
        expect(guide.find('[data-testid="guide-ratings-log"]').exists()).toBe(false);
    });
});
