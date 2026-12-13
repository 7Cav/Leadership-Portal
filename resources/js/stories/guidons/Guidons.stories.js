import Guidon from '@/components/Guidon.vue';
import GuidonGenerator from '@/components/roster/GuidonGenerator.vue';
import { FORMATS, TEXTLESS_BELOW } from '@/lib/guidon';
import GuidonPlaces from './GuidonPlaces.vue';
import { FORMAT_COLOURS, SAVED, TEXTS, UNSAVED, design } from './fixtures';

// Guidons (#889): every format the generator offers, with short, long and no text, with and without the large
// character, each placement; every height the portal draws one at; every place it shows; and the generator itself.
// All of it is the portal's own Guidon component and lib/guidon.js, so a change to the drawing shows here first.

export default {
    title: 'Guidons',
    parameters: { layout: 'fullscreen' },
};

const SIZES = [
    { height: 144, where: 'Generator preview' },
    { height: 28, where: 'Home, weekly report and roll-up titles' },
    { height: 24, where: "Generator's format buttons" },
    { height: 23, where: 'Sidebar crest (in a 32px square)' },
    { height: 20, where: 'Roster title' },
    { height: 18, where: 'Home, units under command' },
    { height: 16, where: 'Roster Admin tab' },
    { height: 14, where: 'Staff reports group heading' },
    { height: 12, where: 'Unit menus, Org structure, attendance grid' },
];

const formatStory = (format) => ({
    name: FORMATS.find((f) => f.value === format).label,
    render: () => ({
        components: { Guidon },
        setup() {
            const colours = FORMAT_COLOURS[format];
            const rows = TEXTS.map((text) => ({
                ...text,
                cells: [
                    { label: 'Left', d: design({ format, ...colours, topLeft: text.topLeft, bottomRight: text.bottomRight }) },
                    { label: 'Centered', d: design({ format, ...colours, topLeft: text.topLeft, bottomRight: text.bottomRight, topAlign: 'center', bottomAlign: 'center' }) },
                    { label: 'Large character', d: design({ format, ...colours, topLeft: text.topLeft, bottomRight: text.bottomRight, large: '7' }) },
                    { label: 'Two-character large', d: design({ format, ...colours, topLeft: text.topLeft, bottomRight: text.bottomRight, large: 'HQ' }) },
                ],
            }));

            return { rows, format };
        },
        template: `
            <div class="grid gap-6 p-6 text-body" :data-format="format">
                <p v-if="format === 'diagonal'" class="max-w-[70ch] text-caption text-muted-foreground">The diagonal keeps its texts in fixed spots, so Left and Centered draw the same.</p>
                <p v-if="format === 'solid'" class="max-w-[70ch] text-caption text-muted-foreground">A solid guidon has one colour; the second is kept for a switch back to another format.</p>
                <div v-for="row in rows" :key="row.key" class="grid gap-2">
                    <h2 class="text-section font-semibold">{{ row.label }} <span class="font-mono text-caption font-normal text-muted-foreground">{{ row.topLeft || '–' }} · {{ row.bottomRight || '–' }}</span></h2>
                    <div class="flex flex-wrap gap-6">
                        <figure v-for="cell in row.cells" :key="cell.label" class="grid justify-items-start gap-1.5">
                            <Guidon :design="cell.d" :height="96" :alt="row.label + ', ' + cell.label" />
                            <figcaption class="text-caption text-muted-foreground">{{ cell.label }}</figcaption>
                        </figure>
                    </div>
                </div>
            </div>`,
    }),
});

export const Diagonal = formatStory('diagonal');
export const TopAndBottom = formatStory('horizontal');
export const Quartered = formatStory('quartered');
export const Solid = formatStory('solid');

export const Sizes = {
    name: 'Every size',
    render: () => ({
        components: { Guidon },
        setup: () => ({ SIZES, saved: SAVED.guidon, TEXTLESS_BELOW }),
        template: `
            <div class="grid gap-3 p-6 text-body">
                <p class="max-w-[70ch] text-caption text-muted-foreground">Below {{ TEXTLESS_BELOW }}px tall a guidon is drawn plain: its colours and split, no text. A unit with no saved guidon shows nothing at any size.</p>
                <div class="grid grid-cols-[4rem_16rem_10rem_10rem] items-center gap-x-6 gap-y-3">
                    <span class="text-caption font-semibold text-muted-foreground">Height</span>
                    <span class="text-caption font-semibold text-muted-foreground">Where</span>
                    <span class="text-caption font-semibold text-muted-foreground">Saved guidon</span>
                    <span class="text-caption font-semibold text-muted-foreground">No guidon</span>
                    <template v-for="size in SIZES" :key="size.height">
                        <span class="font-mono text-caption tabular-nums">{{ size.height }}px</span>
                        <span class="text-compact">{{ size.where }}</span>
                        <span><Guidon :design="saved" :height="size.height" :alt="'Saved guidon at ' + size.height + 'px'" /></span>
                        <span class="text-caption text-muted-foreground"><Guidon :design="null" :height="size.height" />nothing shown</span>
                    </template>
                </div>
            </div>`,
    }),
};

export const InThePortal = {
    name: 'In the portal',
    render: () => ({ components: { GuidonPlaces }, template: '<GuidonPlaces />' }),
};

export const InThePortalNone = {
    name: 'In the portal · no guidons saved',
    render: () => ({ components: { GuidonPlaces }, template: '<GuidonPlaces :saved="false" />' }),
};

// The generator as the roster's Edit guidon dialog shows it (sm:max-w-md). Save shows in the Actions panel.
const generator = (unit, intro) => ({
    render: () => ({
        components: { GuidonGenerator },
        setup: () => ({ unit, intro }),
        template: `
            <div class="p-6">
                <div class="grid max-w-md gap-4 rounded-md border border-border bg-background p-6 shadow-floating">
                    <div class="grid gap-2">
                        <h2 class="text-section font-semibold">Guidon of {{ unit.designation }}</h2>
                        <p class="text-body text-muted-foreground">Pick a format, the colors and the text, then save. The saved guidon shows next to the unit in the portal.</p>
                    </div>
                    <GuidonGenerator :unit="unit" />
                </div>
            </div>`,
    }),
});

export const GeneratorSaved = { name: 'Generator · saved guidon', ...generator({ ...SAVED, callsign: SAVED.designation }) };
export const GeneratorNew = { name: 'Generator · no guidon yet', ...generator({ ...UNSAVED, callsign: UNSAVED.designation }) };
export const GeneratorTooClose = {
    name: 'Generator · colours too close',
    ...generator({ ...SAVED, callsign: SAVED.designation, guidon: design({ primary: '#1f2a44', secondary: '#2b3550', topLeft: '1/7', bottomRight: 'A' }) }),
};
