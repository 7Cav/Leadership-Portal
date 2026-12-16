import { describe, expect, it } from 'vitest';
import { EMOJI_GROUPS, emojiGroups, moveInGrid, splitEmoji } from '../forumEmoji';

// The emoji the forum takes (#1121): the picker's groups and search, and how the preview finds a code in text, as
// XenForo does: a smilie's text anywhere, then a `:shortname:`.

const codes = (group) => group.entries.map((entry) => entry.code);

describe('the picker groups', () => {
    it('lists the smilies first, then the standard categories in the forum menu order', () => {
        expect(EMOJI_GROUPS.map((group) => group.title)).toEqual(['Smilies', 'People', 'Nature', 'Food', 'Activity', 'Travel', 'Objects', 'Symbols', 'Flags']);
        expect(codes(EMOJI_GROUPS[0])).toHaveLength(35);
        expect(codes(EMOJI_GROUPS[0])).toEqual(expect.arrayContaining([':)', '(y)', ':arma3:', ':squad:', ':cavdab:']));
    });

    it('lists a shortname that is also a smilie once, as the smilie', () => {
        const all = EMOJI_GROUPS.flatMap(codes);
        for (const code of [':confused:', ':cry:', ':poop:', ':ninja:', ':alien:', ':coffee:', ':cool:']) {
            expect(all.filter((each) => each === code)).toHaveLength(1);
        }
        expect(EMOJI_GROUPS[0].entries.find((entry) => entry.code === ':cool:').char).toBe('😎');
    });

    it('gives every entry a name and something to show', () => {
        for (const entry of EMOJI_GROUPS.flatMap((group) => group.entries)) {
            expect(entry.name).not.toBe('');
            expect(entry.char ?? entry.image).toBeTruthy();
        }
    });

    it('gives the custom smilies their image in the portal, not on the forum', () => {
        const cavdab = EMOJI_GROUPS[0].entries.find((entry) => entry.code === ':cavdab:');

        expect(cavdab.image).toBe('/assets/smilies/cavdab.png');
        expect(cavdab.char).toBeUndefined();
    });
});

describe('searching', () => {
    it('finds an entry by its name or its code, in any case, and leaves out empty groups', () => {
        const found = emojiGroups('THUMBS');

        expect(found.map((group) => group.key)).toEqual(['smilies', 'people']);
        expect(codes(found[0])).toEqual(['(y)', '(n)']);
        expect(emojiGroups(':grinning:').flatMap(codes)).toContain(':grinning:');
    });

    it('finds a smilie by any text that writes it', () => {
        expect(emojiGroups(':-)').flatMap(codes)).toEqual([':)']);
    });

    it('gives every group back for an empty search, and none for a search nothing matches', () => {
        expect(emojiGroups('  ')).toEqual(EMOJI_GROUPS);
        expect(emojiGroups('no such emoji anywhere')).toEqual([]);
    });
});

describe('finding codes in text', () => {
    it('turns a known shortname into its emoji and leaves the text around it', () => {
        expect(splitEmoji('Good :grinning: job')).toEqual(['Good ', expect.objectContaining({ code: ':grinning:', char: '😀' }), ' job']);
    });

    it('reads an alternate shortname the forum takes too', () => {
        expect(splitEmoji(':grinning_face:')).toEqual([expect.objectContaining({ code: ':grinning_face:', char: '😀', name: 'Grinning face' })]);
    });

    it('leaves an unknown :word: as text', () => {
        expect(splitEmoji('Time :notanemoji: here')).toEqual(['Time :notanemoji: here']);
    });

    it('reads every code the picker offers as that one emoji', () => {
        for (const entry of EMOJI_GROUPS.flatMap((group) => group.entries)) {
            const pieces = splitEmoji(entry.code);

            expect(pieces, entry.code).toHaveLength(1);
            expect(pieces[0].char ?? pieces[0].image, entry.code).toBe(entry.char ?? entry.image);
        }
    });

    it('reads a shortname whole, before the smilies, so :pray: is not :p and "ray:"', () => {
        expect(splitEmoji('Use :pray: and :ok_hand: here')).toEqual([
            'Use ',
            expect.objectContaining({ code: ':pray:', char: '🙏' }),
            ' and ',
            expect.objectContaining({ code: ':ok_hand:', char: '👌' }),
            ' here',
        ]);
    });

    it('reads a shortname in any case, as the forum does on save', () => {
        expect(splitEmoji(':Grinning:')).toEqual([expect.objectContaining({ char: '😀' })]);
    });

    it('leaves a shortname against a letter or digit as text, as the forum does', () => {
        expect(splitEmoji('Good:grinning:')).toEqual(['Good:grinning:']);
        expect(splitEmoji(':grinning:2')).toEqual([':grinning:2']);
        expect(splitEmoji('(:grinning:)')).toEqual(['(', expect.objectContaining({ char: '😀' }), ')']);
    });

    it('reads :cool: as the smilie, not the Symbols emoji', () => {
        expect(splitEmoji(':cool:')).toEqual([expect.objectContaining({ char: '😎' })]);
    });

    it('reads a custom smilie as its image', () => {
        expect(splitEmoji('Dab :cavdab:')).toEqual(['Dab ', expect.objectContaining({ code: ':cavdab:', image: '/assets/smilies/cavdab.png' })]);
    });

    it('reads every text of a smilie, anywhere, as the forum does', () => {
        expect(splitEmoji('ok (y):-)8-)')).toEqual([
            'ok ',
            expect.objectContaining({ code: '(y)', char: '👍' }),
            expect.objectContaining({ code: ':-)', char: '🙂' }),
            expect.objectContaining({ code: '8-)', char: '😎' }),
        ]);
    });

    it('takes the longest smilie text at a place, as the forum does', () => {
        // ">:(" is Mad; ":(" alone would be Frown.
        expect(splitEmoji('>:(')).toEqual([expect.objectContaining({ code: '>:(', name: 'Mad' })]);
    });

    it('gives plain text back as it is', () => {
        expect(splitEmoji('')).toEqual([]);
        expect(splitEmoji('No emoji at 12:30.')).toEqual(['No emoji at 12:30.']);
    });
});

describe('moving through the grid', () => {
    // Two groups: five entries, then three, in rows of four.
    const sizes = [5, 3];

    it('moves along a row and on into the next group', () => {
        expect(moveInGrid(sizes, 4, { group: 0, index: 0 }, 'ArrowRight')).toEqual({ group: 0, index: 1 });
        expect(moveInGrid(sizes, 4, { group: 0, index: 4 }, 'ArrowRight')).toEqual({ group: 1, index: 0 });
        expect(moveInGrid(sizes, 4, { group: 1, index: 0 }, 'ArrowLeft')).toEqual({ group: 0, index: 4 });
    });

    it('moves down and up a column to the next row, its own or the next group\'s, at the nearest place in it', () => {
        expect(moveInGrid(sizes, 4, { group: 0, index: 1 }, 'ArrowDown')).toEqual({ group: 0, index: 4 });
        expect(moveInGrid(sizes, 4, { group: 0, index: 3 }, 'ArrowDown')).toEqual({ group: 0, index: 4 });
        expect(moveInGrid(sizes, 4, { group: 0, index: 4 }, 'ArrowDown')).toEqual({ group: 1, index: 0 });
        expect(moveInGrid(sizes, 4, { group: 1, index: 2 }, 'ArrowUp')).toEqual({ group: 0, index: 4 });
        expect(moveInGrid(sizes, 4, { group: 0, index: 4 }, 'ArrowUp')).toEqual({ group: 0, index: 0 });
    });

    it('gives null for up from the first row (back to the search), stays at the ends, and Home and End go to them', () => {
        expect(moveInGrid(sizes, 4, { group: 0, index: 0 }, 'ArrowLeft')).toEqual({ group: 0, index: 0 });
        expect(moveInGrid(sizes, 4, { group: 0, index: 0 }, 'ArrowUp')).toBeNull();
        expect(moveInGrid(sizes, 4, { group: 1, index: 2 }, 'ArrowRight')).toEqual({ group: 1, index: 2 });
        expect(moveInGrid(sizes, 4, { group: 1, index: 1 }, 'ArrowDown')).toEqual({ group: 1, index: 1 });
        expect(moveInGrid(sizes, 4, { group: 1, index: 1 }, 'Home')).toEqual({ group: 0, index: 0 });
        expect(moveInGrid(sizes, 4, { group: 0, index: 1 }, 'End')).toEqual({ group: 1, index: 2 });
    });

    it('ignores any other key', () => {
        expect(moveInGrid(sizes, 4, { group: 0, index: 0 }, 'a')).toBeUndefined();
    });
});
