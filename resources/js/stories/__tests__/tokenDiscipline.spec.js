import { describe, expect, it } from 'vitest';
import { readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';

// Every font, colour and shadow comes from the Field manual tokens (Story 10.25): a scan of resources/js that runs with
// the unit tests, and so in CI. It looks at styling, not data: a guidon's or a BBCode palette's colours are what a
// user picks, so a hex value as a plain string is fine; a hex inside a class (`bg-[#fff]`) or a style is not.

const ROOT = join(process.cwd(), 'resources/js');

function files(dir) {
    return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const path = join(dir, entry.name);
        if (entry.isDirectory()) return ['__tests__', '__scratch__', 'node_modules'].includes(entry.name) ? [] : files(path);

        return /\.(vue|js|ts|css)$/.test(entry.name) ? [path] : [];
    });
}

const sources = files(ROOT).map((path) => ({ path: relative(process.cwd(), path), text: readFileSync(path, 'utf8') }));

// `[line] text` for each match, so a failure says where to look.
function offences(pattern) {
    return sources.flatMap(({ path, text }) =>
        text.split('\n').flatMap((line, index) => (pattern.test(line) ? [`${path}:${index + 1} ${line.trim().slice(0, 140)}`] : [])),
    );
}

describe('token discipline', () => {
    it('uses no hex colour in a class or a style', () => {
        // An arbitrary Tailwind value with a hex in it, or a CSS colour property set to one.
        expect(offences(/-\[[^\]\s]*#[0-9a-fA-F]{3,8}[^\]\s]*\]|(?:^|[\s;{"'])(?:color|background(?:-color)?|border(?:-color)?|fill|stroke)\s*:\s*#[0-9a-fA-F]{3,8}\b/)).toEqual([]);
    });

    it('uses no shadow but the floating one and hairline rings', () => {
        // Tailwind's own shadow scale, and any arbitrary shadow with a blur. A ring drawn with a zero-blur shadow
        // (`shadow-[0_0_0_1px_var(--border)]`, an inset rule) is a border, so it passes.
        const scale = offences(/(?:^|[\s:"'`])shadow-(?:2xs|xs|sm|md|lg|xl|2xl)(?![\w-])/);
        const blurred = offences(/shadow-\[(?!inset)-?\d+(?:px)?_-?\d+(?:px)?_[1-9]/);

        expect([...scale, ...blurred]).toEqual([]);
    });

    it('imports no Geist sans; Geist Mono is the one font loaded', () => {
        expect(offences(/@fontsource(?:-variable)?\/geist(?!-mono)|'Geist Variable'|"Geist Variable"/)).toEqual([]);
    });
    it('sizes text only with the type scale', () => {
        // One scale of seven steps (app.css @theme, Storybook Foundations, 0.11.0): no arbitrary size and none of
        // Tailwind's own. The System directions stories show the other systems as they were, so they are left out.
        // `node scripts/type-scale.mjs` moves what this lists onto the nearest step.
        const sized = offences(/(?:^|[\s"'`:!(\[,{])text-(?:\[\d[^\]]*(?:px|rem|em)\]|xs|sm|base|lg|xl|[2-9]xl)(?=[\s"'`),\]}]|$)/).filter(
            (line) => !/stories\/rework\/(?:systems\.js|SystemDirections|SystemSpecimen)/.test(line),
        );
        // A size in a component's own <style> is a step's variable, never a number.
        const styled = offences(/^\s*font-size:\s*\d/).filter((line) => line.includes('.vue:'));

        expect([...sized, ...styled]).toEqual([]);
    });
});
