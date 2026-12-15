import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { guidonSvg } from '../guidon';
import { guidonFixtureDesigns } from '../../../../scripts/guidon-fixtures.mjs';

// #888: the server draws the public guidon image from a PHP copy of lib/guidon.js (GuidonDrawing), held to the SVGs
// in tests/Fixtures/guidon-svgs.json. When guidon.js draws differently, this fails: run
// `node scripts/guidon-fixtures.mjs`, then change GuidonDrawing.php until GuidonDrawingTest passes.
describe('the guidon fixtures the server is held to', () => {
    it('are what guidon.js draws today', () => {
        const stored = JSON.parse(readFileSync(resolve(process.cwd(), 'tests/Fixtures/guidon-svgs.json'), 'utf8'));

        const drawn = guidonFixtureDesigns().flatMap((design) => [
            { design, width: 300, plain: false, svg: guidonSvg(design, { width: 300 }) },
            { design, width: 16, plain: true, svg: guidonSvg(design, { width: 16, plain: true }) },
        ]);

        expect(JSON.parse(JSON.stringify(drawn))).toEqual(stored);
    });
});
