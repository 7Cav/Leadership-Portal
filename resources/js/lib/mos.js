// An MOS as the roster shows it (Story 10.7): the code, then its title where the code is a common one ("11B
// Infantryman"). The Cav roster sends the bare code; a value that already carries words, or a code not listed here,
// shows as sent.
const TITLES = {
    '11A': 'Infantry Officer',
    '11B': 'Infantryman',
    '11C': 'Indirect Fire Infantryman',
    '12B': 'Combat Engineer',
    '13F': 'Fire Support Specialist',
    '15T': 'UH-60 Helicopter Repairer',
    '15W': 'UAS Operator',
    '19D': 'Cavalry Scout',
    '19K': 'M1 Armor Crewman',
    '25U': 'Signal Support Specialist',
    '35F': 'Intelligence Analyst',
    '42A': 'Human Resources Specialist',
    '68W': 'Combat Medic',
    '153A': 'Rotary Wing Aviator',
    '255N': 'Network Management Technician',
};

// `{ code, title }`; `title` is null when the code is not a known one.
export function mosParts(value) {
    const code = (value ?? '').trim();

    return { code, title: TITLES[code.toUpperCase()] ?? null };
}

// "11B Infantryman", or the value as sent when its code is not a known one.
export function mosLabel(value) {
    const { code, title } = mosParts(value);

    return title ? `${code} ${title}` : code;
}
