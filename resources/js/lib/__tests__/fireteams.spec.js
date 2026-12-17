import { describe, expect, it } from 'vitest';
import { ALPHABETS, bySeniority, fireteamLetters, fireteamNames, flightList, flightRoleLabel, leadsFlight, nextFireteamLetter, nextFlight, orderTroopers, roleLabel, seatLabel, shownRole } from '../fireteams';

// The order a section is listed in (the owner's order, 2026-10-16): SL, ASL, FTLs (when shown), then everyone, each by
// rank seniority then last name; shown fireteams named by letter in the order they appear.

const t = (id, name, rankShort, role = null, fireteamLeaderId = null, leadsFireteam = role === 'ftl') => ({
    id, cavId: 1000 + id, name, rankShort, rank: null, role, fireteamLeaderId, leadsFireteam,
});
const names = (rows) => rows.map((row) => row.name);

describe('bySeniority', () => {
    it('puts the senior rank first, officers above warrant officers above NCOs above enlisted', () => {
        const rows = [t(1, 'A', 'PVT'), t(2, 'B', '2LT'), t(3, 'C', 'SSG'), t(4, 'D', 'WO1'), t(5, 'E', 'SPC'), t(6, 'F', '1SG')];

        expect(names([...rows].sort(bySeniority))).toEqual(['B', 'D', 'F', 'C', 'E', 'A']);
    });

    it('breaks a tie of rank by last name A to Z, then the initial, ignoring case, then by id', () => {
        const rows = [t(5, 'laui.M', 'CPL'), t(3, 'Charlie.C', 'CPL'), t(1, 'Laui.A', 'CPL'), t(4, 'Adams.Z', 'CPL'), t(2, 'Adams.Z', 'CPL')];

        expect([...rows].sort(bySeniority).map((row) => row.id)).toEqual([2, 4, 3, 1, 5]);
    });

    it('reads the last name as everything before the last dot, so a two-part name sorts by its whole last name', () => {
        // "Van.Rooyen.J" is Van.Rooyen, J: after "Van.Allen.Q", before "Vance.A" ("." sorts before "c").
        const rows = [t(1, 'Vance.A', 'SPC'), t(2, 'Van.Rooyen.J', 'SPC'), t(3, 'Van.Allen.Q', 'SPC')];

        expect(names([...rows].sort(bySeniority))).toEqual(['Van.Allen.Q', 'Van.Rooyen.J', 'Vance.A']);
    });

    it('sorts an unknown or missing rank below every known one, and a trooper with no username after the named ones', () => {
        const rows = [t(1, 'Zed.Z', 'RCT'), t(2, 'Odd.O', 'XYZ'), t(3, 'Nil.N', null), t(4, null, 'RCT')];

        expect([...rows].sort(bySeniority).map((row) => row.id)).toEqual([1, 4, 3, 2]);
    });

    it('falls back to the full rank when there is no short one', () => {
        expect(bySeniority({ id: 1, name: 'A', rank: 'SGT' }, { id: 2, name: 'B', rankShort: 'PVT' })).toBeLessThan(0);
    });
});

describe('shownRole', () => {
    it('always names the SL and ASL, and an FTL only while FTLs are shown', () => {
        expect([shownRole({ role: 'sl' }, false), shownRole({ role: 'asl' }, false), shownRole({ role: 'ftl' }, false), shownRole({ role: 'ftl' }, true), shownRole({ role: null }, true)])
            .toEqual(['sl', 'asl', null, 'ftl', null]);
    });
});

describe('orderTroopers', () => {
    // Two FTLs with a fireteam each, one trooper in none, and a member whose leader is no FTL in the section.
    const SECTION = [
        t(1, 'Recruit.A', 'RCT'),
        t(2, 'TeamTwo.B', 'SPC', 'ftl'),
        t(3, 'Member2.C', 'PFC', null, 2),
        t(4, 'Asl.D', 'CPL', 'asl'),
        t(5, 'TeamOne.E', 'CPL', 'ftl'),
        t(6, 'Member1.F', 'PVT', null, 5),
        t(7, 'Sl.G', 'SGT', 'sl'),
        t(8, 'Senior.H', 'SGT'),
        t(9, 'Member1.I', 'SPC', null, 5),
        t(10, 'Orphan.J', 'PFC', null, 99),
    ];

    it('defaults to FTLs hidden: SL, ASL, then everyone by rank, FTLs among them', () => {
        expect(names(orderTroopers(SECTION))).toEqual(['Sl.G', 'Asl.D', 'Senior.H', 'TeamOne.E', 'Member1.I', 'TeamTwo.B', 'Member2.C', 'Orphan.J', 'Member1.F', 'Recruit.A']);
    });

    it('with FTLs shown and all above the rest: SL, ASL, FTLs by rank, then everyone by rank', () => {
        expect(names(orderTroopers(SECTION, { show: true, order: 'leaders_first' }))).toEqual([
            'Sl.G', 'Asl.D', 'TeamOne.E', 'TeamTwo.B', 'Senior.H', 'Member1.I', 'Member2.C', 'Orphan.J', 'Member1.F', 'Recruit.A',
        ]);
    });

    it('by fireteam: each FTL directly above their members by rank, troopers in no fireteam after the fireteams', () => {
        expect(names(orderTroopers(SECTION, { show: true, order: 'by_fireteam' }))).toEqual([
            'Sl.G', 'Asl.D', 'TeamOne.E', 'Member1.I', 'Member1.F', 'TeamTwo.B', 'Member2.C', 'Senior.H', 'Orphan.J', 'Recruit.A',
        ]);
    });

    it('by fireteam with the SL and ASL leading one: each above their own members, still first and second', () => {
        const rows = [
            t(1, 'Sl.A', 'SGT', 'sl', null, true),
            t(2, 'Asl.B', 'CPL', 'asl', null, true),
            t(3, 'Ftl.C', 'CPL', 'ftl'),
            t(4, 'SlMember.D', 'PVT', null, 1),
            t(5, 'AslMember.E', 'PFC', null, 2),
            t(6, 'FtlMember.F', 'SPC', null, 3),
            t(7, 'Loner.G', 'SPC'),
        ];

        expect(names(orderTroopers(rows, { show: true, order: 'by_fireteam' }))).toEqual(['Sl.A', 'SlMember.D', 'Asl.B', 'AslMember.E', 'Ftl.C', 'FtlMember.F', 'Loner.G']);
        expect(names(orderTroopers(rows, { show: true, order: 'leaders_first' }))).toEqual(['Sl.A', 'Asl.B', 'Ftl.C', 'FtlMember.F', 'Loner.G', 'AslMember.E', 'SlMember.D']);
    });

    it('treats members of an SL who does not lead a fireteam as in no fireteam', () => {
        const rows = [t(1, 'Sl.A', 'SGT', 'sl'), t(2, 'Member.B', 'SPC', null, 1), t(3, 'Ftl.C', 'PVT', 'ftl')];

        expect(names(orderTroopers(rows, { show: true, order: 'by_fireteam' }))).toEqual(['Sl.A', 'Ftl.C', 'Member.B']);
    });

    it('ignores the by-fireteam order while FTLs are hidden', () => {
        expect(names(orderTroopers(SECTION, { show: false, order: 'by_fireteam' }))).toEqual(names(orderTroopers(SECTION)));
    });

    it('keeps every trooper exactly once and leaves the input alone', () => {
        const input = [...SECTION];
        const out = orderTroopers(input, { show: true, order: 'by_fireteam' });

        expect(out).toHaveLength(SECTION.length);
        expect(new Set(out).size).toBe(SECTION.length);
        expect(input).toEqual(SECTION);
    });

    it('lists more than one ASL by rank, and a section with no SL starts at the ASL', () => {
        const rows = [t(1, 'Asl.A', 'CPL', 'asl'), t(2, 'Asl.B', 'SGT', 'asl'), t(3, 'Trooper.C', 'SSG')];

        expect(names(orderTroopers(rows))).toEqual(['Asl.B', 'Asl.A', 'Trooper.C']);
    });
});

describe('fireteam names and role labels', () => {
    const rows = [
        t(1, 'Sl.A', 'SGT', 'sl', null, true),
        t(2, 'Asl.B', 'CPL', 'asl'),
        t(3, 'Ftl.C', 'CPL', 'ftl'),
        t(4, 'Ftl.D', 'SPC', 'ftl'),
        t(5, 'Trooper.E', 'PVT'),
    ];

    it('names the fireteams by letter in the order their leaders appear, the SL\'s first', () => {
        const ordered = orderTroopers(rows, { show: true });

        expect([...fireteamNames(ordered, { show: true })]).toEqual([[1, 'Alpha'], [3, 'Bravo'], [4, 'Charlie']]);
        expect([...fireteamNames(ordered, { show: true, alphabet: 'ww2' })]).toEqual([[1, 'Able'], [3, 'Baker'], [4, 'Charlie']]);
        expect(fireteamNames(ordered, { show: false }).size).toBe(0);
    });

    it('labels the SL, ASL and FTLs as the post names them, and nobody else', () => {
        const ordered = orderTroopers(rows, { show: true });
        const teams = fireteamNames(ordered, { show: true });

        expect(ordered.map((row) => roleLabel(row, teams))).toEqual(['Section Leader (FTL Alpha)', 'Assistant Section Leader', 'FTL Bravo', 'FTL Charlie', '']);
        expect(ordered.map((row) => roleLabel(row, new Map()))).toEqual(['Section Leader', 'Assistant Section Leader', '', '', '']);
    });

    it('has two 26-letter alphabets, and numbers a fireteam beyond them', () => {
        expect(ALPHABETS.nato).toHaveLength(26);
        expect(ALPHABETS.ww2).toHaveLength(26);
        expect(ALPHABETS.ww2.slice(0, 6)).toEqual(['Able', 'Baker', 'Charlie', 'Dog', 'Easy', 'Fox']);

        const many = Array.from({ length: 27 }, (_, i) => t(i + 1, `Ftl${String(i).padStart(2, '0')}.A`, 'SPC', 'ftl'));
        expect(fireteamNames(orderTroopers(many, { show: true }), { show: true }).get(27)).toBe('Fireteam 27');
    });
});

describe('kept fireteam letters', () => {
    const lettered = (row, fireteam) => ({ ...row, fireteam });
    // Charlie's leader outranks Alpha's: the letters stay, and shown FTLs go by letter, not rank.
    const rows = [
        t(1, 'Sl.A', 'SGT', 'sl'),
        lettered(t(2, 'Junior.B', 'PVT', 'ftl'), 0),
        lettered(t(3, 'Senior.C', 'SGT', 'ftl'), 2),
        t(4, 'Member.D', 'PFC', null, 3),
        t(5, 'Old.E', 'CPL', 'ftl'),
    ];

    it('keeps each leader\'s letter, and gives a leader with none the free letters in post order', () => {
        expect([...fireteamLetters(orderTroopers(rows, { show: true }))]).toEqual([[2, 0], [3, 2], [5, 1]]);
        expect([...fireteamNames(orderTroopers(rows, { show: true }), { show: true })]).toEqual([[2, 'Alpha'], [3, 'Charlie'], [5, 'Bravo']]);
    });

    it('lists shown FTLs by letter, Alpha first, whatever their rank', () => {
        expect(names(orderTroopers(rows, { show: true, order: 'leaders_first' }))).toEqual(['Sl.A', 'Junior.B', 'Old.E', 'Senior.C', 'Member.D']);
        expect(names(orderTroopers(rows, { show: true, order: 'by_fireteam' }))).toEqual(['Sl.A', 'Junior.B', 'Old.E', 'Senior.C', 'Member.D']);
    });

    it('gives a letter two leaders claim to the first, and the next to the other', () => {
        const clash = [lettered(t(1, 'One.A', 'CPL', 'ftl'), 1), lettered(t(2, 'Two.B', 'SGT', 'ftl'), 1)];
        expect([...fireteamLetters(clash)]).toEqual([[1, 1], [2, 0]]);
    });

    it('starts the next fireteam on the first letter nobody has', () => {
        expect(nextFireteamLetter(rows)).toBe(3);
        expect(nextFireteamLetter([lettered(t(1, 'One.A', 'CPL', 'ftl'), 1)])).toBe(0);
        expect(nextFireteamLetter([])).toBe(0);
    });
});

describe('flights (17DEC26)', () => {
    const f = (id, name, rankShort, flight = null, seat = null, role = null) => ({ ...t(id, name, rankShort, role), flight, seat });
    const SECTION = [
        f(1, 'Pvt.A', 'PVT', 2, 2),
        f(2, 'Sl.B', 'SSG', 1, 1, 'sl'),
        f(3, 'Asl.C', 'SGT', null, null, 'asl'),
        f(4, 'Wing.D', 'CPL', 1, 2),
        f(5, 'Lead.E', 'SPC', 2, 1),
        f(6, 'Spare.F', 'PFC'),
        f(7, 'Late.G', 'CW2', 3, 3),
    ];
    const order = (options) => names(orderTroopers(SECTION, { flights: true, ...options }));

    it('lists the SL, the ASL, then everyone by rank while flights are hidden', () => {
        expect(order({ show: false })).toEqual(['Sl.B', 'Asl.C', 'Late.G', 'Wing.D', 'Lead.E', 'Spare.F', 'Pvt.A']);
    });

    it('puts the flight leads, by flight, between the SL and ASL and the rest', () => {
        expect(order({ show: true, order: 'leaders_first' })).toEqual(['Sl.B', 'Asl.C', 'Lead.E', 'Late.G', 'Wing.D', 'Spare.F', 'Pvt.A']);
    });

    it('lists every seat in flight order by flight, with the SL and ASL who have no seat first and the unseated last', () => {
        expect(order({ show: true, order: 'by_fireteam' })).toEqual(['Asl.C', 'Sl.B', 'Wing.D', 'Lead.E', 'Pvt.A', 'Late.G', 'Spare.F']);
    });

    it('writes seats as flight-seat and knows the leads, and a flight needs no lead', () => {
        expect(SECTION.map(seatLabel)).toEqual(['2-2', '1-1', '', '1-2', '2-1', '', '3-3']);
        expect(SECTION.filter(leadsFlight).map((row) => row.name)).toEqual(['Sl.B', 'Lead.E']);
        expect(flightList(SECTION).map(({ flight, seats }) => [flight, seats.map((seat) => seat?.name ?? null)])).toEqual([
            [1, ['Sl.B', 'Wing.D', null, null]],
            [2, ['Lead.E', 'Pvt.A', null, null]],
            [3, [null, null, 'Late.G', null]],
        ]);
        expect(nextFlight(SECTION)).toBe(4);
        expect(nextFlight([f(1, 'A.A', 'PVT', 2, 1)])).toBe(1);
    });

    it('names the flight lead in the role, and the SL as Section Leader (Flight Lead)', () => {
        expect(SECTION.map((row) => flightRoleLabel(row, true))).toEqual(['', 'Section Leader (Flight Lead)', 'Assistant Section Leader', '', 'Flight Lead', '', '']);
        expect(flightRoleLabel(SECTION[4], false)).toBe('');
    });
});
