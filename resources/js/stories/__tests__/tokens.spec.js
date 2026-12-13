import { describe, expect, it } from 'vitest';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

// The Field manual tokens (Story 10.1) as app.css declares them, read straight from the file: the values the portal
// runs on, checked for what the design system promises rather than for how a page happens to use them.

// Vitest runs from the project root.
const appCss = readFileSync(join(process.cwd(), 'resources/css/app.css'), 'utf8');

const block = (selector) => appCss.match(new RegExp(`^${selector.replace('.', '\\.')} \\{([\\s\\S]*?)^\\}`, 'm'))[1];

const declarations = (css) => Object.fromEntries([...css.matchAll(/^\s*--([a-z0-9-]+):\s*([^;]+);/gm)].map(([, name, value]) => [name, value.trim()]));

const light = declarations(block(':root'));
const dark = { ...light, ...declarations(block('.dark')) };
// What Tailwind turns into utilities: a token missing here makes no class, silently.
const theme = declarations(block('@theme inline'));

// `hsl(75 8% 98.5%)` → sRGB 0–1.
const rgb = (value) => {
    const [, h, s, l] = value.match(/^hsl\(([\d.]+) ([\d.]+)% ([\d.]+)%\)$/).map(Number);
    const a = (s / 100) * Math.min(l / 100, 1 - l / 100);
    const f = (n) => {
        const k = (n + h / 30) % 12;

        return l / 100 - a * Math.max(-1, Math.min(k - 3, 9 - k, 1));
    };

    return [f(0), f(8), f(4)];
};

const luminance = (value) => {
    const [r, g, b] = rgb(value).map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

const contrast = (a, b) => {
    const [high, low] = [luminance(a), luminance(b)].sort((x, y) => y - x);

    return (high + 0.05) / (low + 0.05);
};

describe('Field manual tokens', () => {
    it.each([
        ['light', light],
        ['dark', dark],
    ])('keeps body and muted text at WCAG AA on every surface (%s)', (_, tokens) => {
        for (const text of ['foreground', 'muted-foreground']) {
            for (const surface of ['background', 'card', 'muted']) {
                expect(contrast(tokens[text], tokens[surface]), `${text} on ${surface}`).toBeGreaterThanOrEqual(4.5);
            }
        }
    });

    it('takes foundation A for the surfaces, with pure white cards in light', () => {
        expect(light).toMatchObject({
            background: 'hsl(75 8% 98.5%)',
            foreground: 'hsl(75 16% 10%)',
            card: 'hsl(0 0% 100%)',
            muted: 'hsl(75 8% 95.5%)',
            'muted-foreground': 'hsl(75 6% 36%)',
            accent: 'hsl(75 8% 94%)',
            border: 'hsl(75 7% 85%)',
            input: 'hsl(75 7% 72%)',
        });
        expect(dark).toMatchObject({
            background: 'hsl(75 6% 7%)',
            foreground: 'hsl(75 10% 92%)',
            card: 'hsl(75 6% 9.5%)',
            muted: 'hsl(75 5% 13%)',
            'muted-foreground': 'hsl(75 6% 64%)',
            accent: 'hsl(75 5% 15%)',
            border: 'hsl(75 5% 21%)',
            input: 'hsl(75 5% 32%)',
        });
    });

    it('gives the sidebar the page background and border, not a tint of its own', () => {
        for (const tokens of [light, dark]) {
            expect(tokens.sidebar).toBe(tokens.background);
            expect(tokens['sidebar-border']).toBe(tokens.border);
        }
    });

    it('keeps gold as the one accent, and the status, chart and alert colours, as they were', () => {
        expect(light).toMatchObject({
            primary: 'hsl(43 87% 55%)',
            ring: 'hsl(40 92% 38%)',
            'gold-ink': 'hsl(40 92% 30%)',
            success: 'hsl(148 52% 30%)',
            warning: 'hsl(32 92% 38%)',
            destructive: 'hsl(3 68% 46%)',
            info: 'hsl(206 64% 40%)',
            'chart-1': 'hsl(43 87% 50%)',
            'alert-critical': 'hsl(0 84% 52%)',
            'alert-high': 'hsl(25 98% 52%)',
            'alert-medium': 'hsl(48 98% 54%)',
        });
        expect(dark).toMatchObject({
            primary: 'hsl(43 90% 58%)',
            ring: 'hsl(43 90% 58%)',
            'gold-ink': 'hsl(43 90% 62%)',
            success: 'hsl(148 45% 52%)',
            warning: 'hsl(36 90% 58%)',
            destructive: 'hsl(3 78% 64%)',
            info: 'hsl(206 72% 64%)',
            'chart-1': 'hsl(43 90% 58%)',
        });
    });

    it('keeps one shadow, for floating surfaces only', () => {
        expect(appCss).not.toMatch(/--shadow-panel/);
        expect(light['shadow-floating']).toBe('0 8px 24px -8px hsl(75 20% 10% / 0.25)');
        expect(dark['shadow-floating']).toMatch(/^0 8px 24px -8px hsl\(/);
        expect(dark['shadow-floating']).not.toBe(light['shadow-floating']);
        expect(theme['shadow-floating']).toBe('var(--shadow-floating)');
    });

    it('rounds controls and panels at 6px, including the lg and xl steps shadcn reaches for', () => {
        expect(light.radius).toBe('6px');
        expect(theme).toMatchObject({ 'radius-md': 'var(--radius)', 'radius-lg': 'var(--radius)', 'radius-xl': 'var(--radius)' });
    });

    it('sets the body in the system font at the body step, without Geist Variable', () => {
        expect(theme['font-sans']).toBe("-apple-system, BlinkMacSystemFont, 'Segoe UI', 'Noto Sans', Helvetica, Arial, sans-serif");
        expect(appCss).not.toMatch(/'Geist Variable'/);
        expect(appCss).not.toMatch(/'ss01'/);

        const body = appCss.match(/^ {4}body \{([\s\S]*?)^ {4}\}/m)[1];

        expect(body).toMatch(/@apply [^;]*\btext-body\b/);
        expect(body).toMatch(/font-feature-settings: normal;/);
    });

    it('declares the seven-step type scale, sizes only', () => {
        expect(theme).toEqual(
            expect.objectContaining({
                'text-page-title': '24px',
                'text-page-title--line-height': '32px',
                'text-heading': '18px',
                'text-heading--line-height': '27px',
                'text-section': '16px',
                'text-section--line-height': '24px',
                'text-body': '14px',
                // 1.5 is 21px at 14px, and still scales for text that sets its own size without a line height.
                'text-body--line-height': '1.5',
                'text-compact': '13px',
                'text-compact--line-height': '1.5',
                'text-caption': '12px',
                'text-caption--line-height': '18px',
                'text-micro': '11px',
                'text-micro--line-height': '1.5',
            }),
        );
        // The weight is the element's own: a step never makes text bold.
        expect(Object.keys(theme).filter((key) => key.endsWith('--font-weight'))).toEqual([]);
    });

    it('gives figures tabular digits through `num`', () => {
        expect(appCss).toMatch(/@utility num \{\s*font-variant-numeric: tabular-nums;\s*\}/);
    });
});
