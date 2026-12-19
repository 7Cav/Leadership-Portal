import { describe, expect, it } from 'vitest';
import { discordUrl, pmUrl } from '../contactLinks';

// The contact links beside a trooper's name (#1228) are only links: the portal never sends anything itself.

describe('pmUrl', () => {
    it('opens the forum\'s own conversation form addressed to the username, encoded', () => {
        expect(pmUrl('https://7cav.us', 'Ruiz.B')).toBe('https://7cav.us/conversations/add?to=Ruiz.B');
        expect(pmUrl('https://7cav.us/', 'O\'Neil & Co')).toBe('https://7cav.us/conversations/add?to=O\'Neil%20%26%20Co');
    });

    it.each([
        ['no username', 'https://7cav.us', null],
        ['a blank username', 'https://7cav.us', '  '],
        ['no forum address', null, 'Ruiz.B'],
        ['a forum address that is not http(s)', 'javascript:alert(1)', 'Ruiz.B'],
    ])('links nowhere with %s', (_label, base, username) => {
        expect(pmUrl(base, username)).toBeNull();
    });
});

describe('discordUrl', () => {
    it('opens the profile in the browser or in the Discord app, as chosen', () => {
        expect(discordUrl('100000000000000001', 'browser')).toBe('https://discord.com/users/100000000000000001');
        expect(discordUrl('100000000000000001', 'app')).toBe('discord://-/users/100000000000000001');
    });

    it.each([
        ['no id', null],
        ['a blank id', ''],
        ['too short an id', '1234567890123456'],
        ['an id that is not digits', '../channels/1'],
    ])('links nowhere with %s', (_label, id) => {
        expect(discordUrl(id, 'browser')).toBeNull();
    });

    it('links nowhere before a choice is made', () => {
        expect(discordUrl('100000000000000001', null)).toBeNull();
        expect(discordUrl('100000000000000001', 'elsewhere')).toBeNull();
    });
});
