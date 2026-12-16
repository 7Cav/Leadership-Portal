// Writes tests/Fixtures/guidon-svgs.json: SVGs resources/js/lib/guidon.js draws for a spread of designs, which the
// server's copy of the drawing (app/Commands/Units/GuidonDrawing.php) must write character for character (#888).
// Run it again after changing guidon.js, then make GuidonDrawingTest pass:
//
//     node scripts/guidon-fixtures.mjs
//
// `guidonFixtureDesigns()` is shared with the Vitest spec that fails when guidon.js stops writing these SVGs.
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');

export function guidonFixtureDesigns() {
    const texts = [
        ['2/7', 'A'],
        ['1/7', 'HQ'],
        ['ACD', 'C'],
        ['7', ''],
        ['', 'B'],
        ['RHQ', '3-7 HQ'],
        ['W.W/7', 'MM-1'],
        ['', ''],
    ];
    const colors = [
        ['#1f2a44', '#ffffff'],
        ['#ffc72c', '#000000'],
        ['#B22234', '#FFFFFF'],
        ['#0033a0', '#2e5e3e'],
    ];
    const designs = [];
    let i = 0;
    for (const format of ['diagonal', 'horizontal', 'quartered', 'solid', 'band', undefined]) {
        for (const large of ['', '7', '12', 'B']) {
            for (const [topAlign, bottomAlign] of [
                ['left', 'left'],
                ['center', 'left'],
                ['center', 'center'],
            ]) {
                const [topLeft, bottomRight] = texts[i % texts.length];
                const [primary, secondary] = colors[i % colors.length];
                i++;
                if (format === 'diagonal' && topAlign !== 'left' && large) continue;
                designs.push({ format, primary, secondary, topLeft, bottomRight, topAlign, bottomAlign, large });
            }
        }
    }
    // Lower case text, as saved before guidon text was capitals only, and a design with no placements at all.
    designs.push({ format: 'horizontal', primary: '#800000', secondary: '#ffffff', topLeft: 'b/1-7', bottomRight: 'hq', topAlign: 'center', bottomAlign: 'center', large: 'a' });
    designs.push({ primary: '#6b7280', secondary: '#e87722', topLeft: '2/7', bottomRight: 'D' });

    return designs;
}

// guidon.js imports './guidonGlyphs' without an extension, as Vite allows and Node does not.
export async function loadGuidon() {
    const lib = resolve(root, 'resources/js/lib');
    const source = readFileSync(resolve(lib, 'guidon.js'), 'utf8').replace("from './guidonGlyphs'", `from '${pathToFileURL(resolve(lib, 'guidonGlyphs.js')).href}'`);

    return import(`data:text/javascript;base64,${Buffer.from(source).toString('base64')}`);
}

export async function guidonFixtures() {
    const { guidonSvg } = await loadGuidon();

    return guidonFixtureDesigns().flatMap((design) => [
        { design, width: 300, plain: false, svg: guidonSvg(design, { width: 300 }) },
        { design, width: 16, plain: true, svg: guidonSvg(design, { width: 16, plain: true }) },
    ]);
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const fixtures = await guidonFixtures();
    writeFileSync(resolve(root, 'tests/Fixtures/guidon-svgs.json'), `${JSON.stringify(fixtures, null, 1)}\n`);
    console.log(`tests/Fixtures/guidon-svgs.json: ${fixtures.length} drawings`);
}
