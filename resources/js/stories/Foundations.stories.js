import { onBeforeUnmount, onMounted, reactive } from 'vue';

// The design tokens in resources/css/app.css, shown as they are (#795). Every swatch paints with the live CSS variable
// and prints the value the browser resolved, so changing a token in app.css changes this page with no edit here. A
// *new* token has to be added to the lists below by hand.

const groups = [
    {
        title: 'Surfaces and text',
        tokens: [
            'background', 'foreground', 'card', 'card-foreground', 'popover', 'popover-foreground',
            'secondary', 'secondary-foreground', 'muted', 'muted-foreground', 'accent', 'accent-foreground',
            'border', 'input',
        ],
    },
    {
        title: 'Accent (cavalry gold — primary actions, active nav, focus ring, chart-1, today only)',
        tokens: ['primary', 'primary-foreground', 'ring', 'gold-ink', 'nav-active-icon'],
    },
    {
        title: 'Status (attendance and report state, never decoration)',
        tokens: ['success', 'warning', 'destructive', 'info'],
    },
    {
        title: 'Alert banners and the changelog bar',
        tokens: ['alert-critical', 'alert-high', 'alert-medium', 'changelog'],
    },
    {
        title: 'Sidebar',
        tokens: [
            'sidebar', 'sidebar-foreground', 'sidebar-primary', 'sidebar-primary-foreground',
            'sidebar-accent', 'sidebar-accent-foreground', 'sidebar-border', 'sidebar-ring',
        ],
    },
    {
        title: 'Charts',
        tokens: ['chart-1', 'chart-2', 'chart-3', 'chart-4', 'chart-5'],
    },
];

// Type sizes as the components write them today, smallest first.
const typeScale = [
    { className: 'text-[10px]', use: 'Micro labels' },
    { className: 'text-[11px]', use: 'Badges, kbd hints' },
    { className: 'text-xs', use: 'Secondary text, small controls' },
    { className: 'text-[13px]', use: 'Body, controls, tables' },
    { className: 'text-sm', use: 'Larger body' },
    { className: 'text-[15px]', use: 'Panel titles' },
    { className: 'text-base', use: 'Section headings' },
    { className: 'text-lg', use: 'Page sub-headings' },
    { className: 'text-xl', use: 'Page headings' },
    { className: 'text-[22px]', use: 'KPI figures' },
];

// The radius rule from app.css: badges 4px, controls 6px, panels / sheets / menus 10px, avatars round.
const radii = [
    { className: 'rounded-sm', use: 'Badges (4px)' },
    { className: 'rounded-md', use: 'Controls (6px, --radius)' },
    { className: 'rounded-lg', use: 'Panels, sheets, menus (10px)' },
    { className: 'rounded-full', use: 'Avatars' },
];

const Foundations = {
    setup() {
        const values = reactive({});

        // Read back what each variable resolved to, and again whenever the theme toggle flips `.dark` on <html>.
        const read = () => {
            const style = getComputedStyle(document.documentElement);
            for (const name of [...groups.flatMap((group) => group.tokens), 'radius', 'shadow-panel']) {
                values[name] = style.getPropertyValue(`--${name}`).trim();
            }
        };
        const observer = new MutationObserver(read);
        onMounted(() => {
            read();
            observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        });
        onBeforeUnmount(() => observer.disconnect());

        return { groups, typeScale, radii, values };
    },
    template: `
        <div class="grid max-w-5xl gap-10 text-foreground">
            <section v-for="group in groups" :key="group.title">
                <h2 class="mb-3 text-[15px] font-semibold">{{ group.title }}</h2>
                <div class="grid grid-cols-[repeat(auto-fill,minmax(11rem,1fr))] gap-3">
                    <figure v-for="token in group.tokens" :key="token" class="m-0 overflow-hidden rounded-lg border bg-card">
                        <div class="h-14 border-b" :style="{ background: 'var(--' + token + ')' }" />
                        <figcaption class="grid gap-0.5 p-2">
                            <code class="font-mono text-xs">--{{ token }}</code>
                            <span class="truncate font-mono text-[11px] text-muted-foreground">{{ values[token] }}</span>
                        </figcaption>
                    </figure>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-[15px] font-semibold">Type scale</h2>
                <p class="mb-3 text-xs text-muted-foreground">Geist Variable, with Geist Mono Variable for codes and figures.</p>
                <div class="grid gap-2">
                    <div v-for="step in typeScale" :key="step.className" class="grid grid-cols-[8rem_1fr] items-baseline gap-4 border-b pb-2">
                        <code class="font-mono text-xs text-muted-foreground">{{ step.className }}</code>
                        <span :class="step.className">{{ step.use }} — 1st Squad, week ending Saturday</span>
                    </div>
                    <div class="grid grid-cols-[8rem_1fr] items-baseline gap-4">
                        <code class="font-mono text-xs text-muted-foreground">font-mono</code>
                        <span class="font-mono text-[13px]">1/1/A/1-7 · 92% · 2026-12-05</span>
                    </div>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-[15px] font-semibold">Radius</h2>
                <div class="flex flex-wrap gap-4">
                    <div v-for="radius in radii" :key="radius.className" class="grid justify-items-center gap-2">
                        <div class="size-16 border bg-muted" :class="radius.className" />
                        <code class="font-mono text-[11px]">{{ radius.className }}</code>
                        <span class="text-[11px] text-muted-foreground">{{ radius.use }}</span>
                    </div>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-[15px] font-semibold">Panel shadow</h2>
                <div class="size-32 rounded-lg bg-card" :style="{ boxShadow: 'var(--shadow-panel)' }" />
                <code class="mt-2 block font-mono text-[11px] text-muted-foreground">--shadow-panel</code>
            </section>
        </div>`,
};

export default {
    title: 'Foundations/Tokens',
};

export const Tokens = {
    render: () => Foundations,
};
