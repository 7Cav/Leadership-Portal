import { onBeforeUnmount, onMounted, reactive } from 'vue';
import { tokenGroups as groups } from './tokens.js';

// The design tokens in resources/css/app.css, shown as they are (#795). Every swatch paints with the live CSS variable
// and prints the value the browser resolved, so changing a token in app.css changes this page with no edit here. A
// *new* token is added to tokens.js by hand; the story spec fails until it is.

// Foundation A's four type steps (Story 10.1), largest first.
const typeScale = [
    { className: 'text-page-title', use: 'Page title, 24/32 semibold' },
    { className: 'text-section', use: 'Section, 16/24 semibold' },
    { className: 'text-body', use: 'Body, controls and tables, 14/21' },
    { className: 'text-caption text-muted-foreground', use: 'Secondary, 12/18 muted' },
];

// The radius rule from app.css: 6px for controls and panels, 4px only for small marks, status labels round.
const radii = [
    { className: 'rounded-sm', use: 'Small marks, kbd (4px)' },
    { className: 'rounded-md', use: 'Controls and panels (6px, --radius)' },
    { className: 'rounded-full', use: 'Status labels, avatars' },
];

// The one density (no switch), in px.
const density = [
    { size: 28, use: 'Control, sm' },
    { size: 32, use: 'Control' },
    { size: 40, use: 'Control, lg · table header row' },
    { size: 44, use: 'Table row' },
];

const Foundations = {
    setup() {
        const values = reactive({});

        // Read back what each variable resolved to, and again whenever the theme toggle flips `.dark` on <html>.
        const read = () => {
            const style = getComputedStyle(document.documentElement);
            for (const name of [...groups.flatMap((group) => group.tokens), 'radius', 'shadow-floating']) {
                values[name] = style.getPropertyValue(`--${name}`).trim();
            }
        };
        const observer = new MutationObserver(read);
        onMounted(() => {
            read();
            observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        });
        onBeforeUnmount(() => observer.disconnect());

        return { groups, typeScale, radii, density, values };
    },
    template: `
        <div class="grid max-w-5xl gap-10 text-foreground">
            <section v-for="group in groups" :key="group.title">
                <h2 class="mb-3 text-section">{{ group.title }}</h2>
                <div class="grid grid-cols-[repeat(auto-fill,minmax(11rem,1fr))] gap-3">
                    <figure v-for="token in group.tokens" :key="token" class="m-0 overflow-hidden rounded-lg border bg-card">
                        <div class="h-14 border-b" :style="{ background: 'var(--' + token + ')' }" />
                        <figcaption class="grid gap-0.5 p-2">
                            <code class="font-mono text-caption">--{{ token }}</code>
                            <span class="truncate font-mono text-[11px] text-muted-foreground">{{ values[token] }}</span>
                        </figcaption>
                    </figure>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-section">Type scale</h2>
                <p class="mb-3 text-caption text-muted-foreground">The system font (nothing to load), with Geist Mono for codes and figures. Figures take <code class="font-mono">num</code> (tabular digits).</p>
                <div class="grid gap-2">
                    <div v-for="step in typeScale" :key="step.className" class="grid grid-cols-[14rem_1fr] items-baseline gap-4 border-b pb-2">
                        <code class="font-mono text-caption text-muted-foreground">{{ step.className }}</code>
                        <span :class="step.className">{{ step.use }} — 1st Squad, week ending Saturday</span>
                    </div>
                    <div class="grid grid-cols-[14rem_1fr] items-baseline gap-4">
                        <code class="font-mono text-caption text-muted-foreground">font-mono</code>
                        <span class="font-mono">1/1/A/1-7 · 92% · 2026-12-05</span>
                    </div>
                    <div class="grid grid-cols-[14rem_1fr] items-baseline gap-4">
                        <code class="font-mono text-caption text-muted-foreground">num</code>
                        <span class="num">1,184 · 92% · 30 · 7</span>
                    </div>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-section">Radius</h2>
                <div class="flex flex-wrap gap-4">
                    <div v-for="radius in radii" :key="radius.className" class="grid justify-items-center gap-2">
                        <div class="size-16 border bg-muted" :class="radius.className" />
                        <code class="font-mono text-caption">{{ radius.className }}</code>
                        <span class="text-caption text-muted-foreground">{{ radius.use }}</span>
                    </div>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-section">Density</h2>
                <p class="mb-3 text-caption text-muted-foreground">One density, no switch. Spacing on a 4px grid: 32px between sections, 16px inside a group.</p>
                <div class="flex flex-wrap items-end gap-4">
                    <div v-for="step in density" :key="step.size" class="grid justify-items-center gap-2">
                        <div class="w-24 rounded-md border bg-card" :style="{ height: step.size + 'px' }" />
                        <code class="font-mono text-caption">{{ step.size }}px</code>
                        <span class="text-caption text-muted-foreground">{{ step.use }}</span>
                    </div>
                </div>
            </section>

            <section>
                <h2 class="mb-3 text-section">Shadow</h2>
                <p class="mb-3 text-caption text-muted-foreground">Borders, not shadows: a panel is a hairline box. The one shadow is for what floats over the page (popovers, menus, dialogs, sheets).</p>
                <div class="flex flex-wrap gap-6">
                    <div class="grid gap-2">
                        <div class="size-32 rounded-md border bg-card" />
                        <code class="font-mono text-caption text-muted-foreground">panel: border, no shadow</code>
                    </div>
                    <div class="grid gap-2">
                        <div class="size-32 rounded-md border bg-card shadow-floating" />
                        <code class="font-mono text-caption text-muted-foreground">shadow-floating</code>
                    </div>
                </div>
            </section>
        </div>`,
};

export default {
    title: 'Foundations/Tokens',
};

export const Tokens = {
    render: () => Foundations,
};
