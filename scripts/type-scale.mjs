#!/usr/bin/env node
// Moves text sizes in resources/js onto the type scale (resources/css/app.css @theme, Storybook Foundations): seven steps
// and no other size. The token scan (resources/js/stories/__tests__/tokenDiscipline.spec.js) refuses anything else, and
// this is the fix for what it lists.
//
//   node scripts/type-scale.mjs              rewrites the files and lists what moved
//   node scripts/type-scale.mjs --check      changes nothing; exits 1 when a size is off the scale
//   node scripts/type-scale.mjs <file ...>   only these files
//
// A size moves to the nearest step, so a size that is already a step keeps its exact size: 13px is `text-compact`,
// 15px becomes `text-section` (16). A step sets no weight, so the element keeps its own (`font-semibold` on a title).
// It reads a class wherever one is written (templates, class strings in scripts, variants such as `lg:` and
// `[&_dd]:`) and a number in a component's own `font-size`. It leaves alone what the scan leaves alone.

import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join, relative, sep } from 'node:path';

const ROOT = join(process.cwd(), 'resources/js');

// Largest size (px) each step takes in, smallest step first. Tailwind's own names follow their sizes, but for `xl`
// (20px): as a class it was only ever a page or sign-in title, while `text-[20px]` was a figure.
const STEPS = [
    [11.25, 'micro'],
    [12.5, 'caption'],
    [13.25, 'compact'],
    [14.5, 'body'],
    [16.5, 'section'],
    [20, 'heading'],
    [Infinity, 'page-title'],
];
const NAMED = { xs: 'caption', sm: 'body', base: 'section', lg: 'heading', xl: 'page-title' };

function stepFor(px) {
    return STEPS.find(([max]) => px <= max)[1];
}

// The same shapes the scan refuses: a size class after a quote, a space, a variant's colon and so on.
const SIZE_CLASS = /(^|[\s"'`:!(\[,{])text-(\[(\d*\.?\d+)(px|rem|em)\]|xs|sm|base|lg|xl|[2-9]xl)(?=[\s"'`),\]}]|$)/gm;
const STYLE_SIZE = /^(\s*font-size:\s*)(\d*\.?\d+)(px|rem)(\s*;)/gm;
// The System directions stories show the other systems at their own sizes.
const LEFT_ALONE = /stories\/rework\/(?:systems\.js|SystemDirections|SystemSpecimen)/;

function files(dir) {
    return readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
        const path = join(dir, entry.name);
        if (entry.isDirectory()) return ['__scratch__', 'node_modules'].includes(entry.name) ? [] : files(path);

        return /\.(vue|js|ts|css)$/.test(entry.name) ? [path] : [];
    });
}

function moved(path, text) {
    const notes = [];
    let out = text.replace(SIZE_CLASS, (whole, before, size, number, unit) => {
        if (unit === 'em') {
            notes.push(`text-${size}: an em size follows its parent, set a step by hand`);

            return whole;
        }
        const step = number === undefined ? (NAMED[size] ?? 'page-title') : stepFor(Number(number) * (unit === 'rem' ? 16 : 1));
        notes.push(`text-${size} -> text-${step}`);

        return `${before}text-${step}`;
    });
    if (path.endsWith('.vue')) {
        out = out.replace(STYLE_SIZE, (whole, before, number, unit, after) => {
            const step = stepFor(Number(number) * (unit === 'rem' ? 16 : 1));
            notes.push(`font-size: ${number}${unit} -> var(--text-${step})`);

            return `${before}var(--text-${step})${after}`;
        });
    }

    return { out, notes };
}

const args = process.argv.slice(2);
const check = args.includes('--check');
const named = args.filter((arg) => !arg.startsWith('--'));
const targets = (named.length ? named.map((path) => join(process.cwd(), path)) : files(ROOT)).filter(
    (path) => statSync(path, { throwIfNoEntry: false })?.isFile() && !LEFT_ALONE.test(path.split(sep).join('/')),
);

let total = 0;
let byHand = 0;
for (const path of targets) {
    const text = readFileSync(path, 'utf8');
    const { out, notes } = moved(path, text);
    if (notes.length === 0) continue;

    const counts = new Map();
    for (const note of notes) counts.set(note, (counts.get(note) ?? 0) + 1);
    console.log(relative(process.cwd(), path).split(sep).join('/'));
    for (const [note, count] of counts) console.log(`    ${note}${count > 1 ? ` (${count})` : ''}`);

    total += notes.filter((note) => note.includes('->')).length;
    byHand += notes.filter((note) => !note.includes('->')).length;
    if (!check && out !== text) writeFileSync(path, out);
}

if (total + byHand === 0) {
    console.log('Every text size is on the type scale.');
} else if (check) {
    console.log(`\n${total + byHand} off the type scale. Run node scripts/type-scale.mjs to move them.`);
} else {
    console.log(`\n${total} moved onto the type scale.${byHand ? ` ${byHand} left to set by hand.` : ''}`);
}
process.exit((check && total + byHand > 0) || byHand > 0 ? 1 : 0);
