// Guidon designs for the Guidons stories (#889): the regiment's own units as the generator starts them, and one per
// format with short, long and no text. Colours are what a leader picks, so they are plain strings here.
export const NAVY = '#1f2a44';
export const WHITE = '#ffffff';
export const RED = '#b22234';
export const YELLOW = '#ffc72c';
export const GREEN = '#2e5e3e';

const base = { format: 'diagonal', primary: NAVY, secondary: WHITE, topLeft: '', bottomRight: '', topAlign: 'left', bottomAlign: 'left', large: '' };
export const design = (over) => ({ ...base, ...over });

// The texts each format is shown with: short (a company), long (six characters, the most a text may hold) and none.
export const TEXTS = [
    { key: 'short', label: 'Short text', topLeft: '2/7', bottomRight: 'A' },
    { key: 'long', label: 'Long text', topLeft: '1-7CAV', bottomRight: 'HQ.HHC' },
    { key: 'none', label: 'No text', topLeft: '', bottomRight: '' },
];

export const FORMAT_COLOURS = {
    diagonal: { primary: NAVY, secondary: WHITE },
    horizontal: { primary: RED, secondary: WHITE },
    quartered: { primary: YELLOW, secondary: NAVY },
    solid: { primary: GREEN, secondary: WHITE },
};

// Units as the portal lists them, each with its saved guidon or none.
export const UNITS = [
    { id: 1, designation: '7Cav', name: '7th Cavalry Regiment', type: 'regiment', depth: 0, guidon: design({ format: 'horizontal', primary: YELLOW, secondary: NAVY, topLeft: '7', bottomRight: 'CAV', bottomAlign: 'center', large: '' }) },
    { id: 2, designation: '1-7', name: '1st Battalion', type: 'battalion', depth: 1, guidon: design({ topLeft: '1/7', large: '1' }) },
    { id: 3, designation: 'A/1-7', name: 'Alpha Company', type: 'company', depth: 2, guidon: design({ topLeft: '1/7', bottomRight: 'A' }) },
    { id: 4, designation: '1/A/1-7', name: '1st Platoon', type: 'platoon', depth: 3, guidon: design({ format: 'quartered', primary: NAVY, secondary: WHITE, topLeft: '1', bottomRight: 'A', topAlign: 'center', bottomAlign: 'center' }) },
    { id: 5, designation: '2/A/1-7', name: '2nd Platoon', type: 'platoon', depth: 3, guidon: null },
    { id: 6, designation: 'B/1-7', name: 'Bravo Company', type: 'company', depth: 2, guidon: design({ format: 'solid', primary: RED, topLeft: 'B', topAlign: 'center', large: 'B' }) },
    { id: 7, designation: 'ACD', name: 'Academy', type: 'battalion', depth: 1, guidon: null },
];
export const SAVED = UNITS[2];
export const UNSAVED = UNITS[4];
