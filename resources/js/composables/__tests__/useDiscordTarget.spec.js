import { afterEach, describe, expect, it, vi } from 'vitest';
import { DISCORD_TARGET_STORAGE_KEY, useDiscordTarget } from '../useDiscordTarget';

// Where the viewer's Discord links open (#1228), kept on this device like the theme.

// An in-memory storage of the page's own, so the spec does not depend on which `localStorage` the runtime provides.
const memory = new Map();
const fakeStorage = {
    getItem: (key) => (memory.has(key) ? memory.get(key) : null),
    setItem: (key, value) => memory.set(key, String(value)),
    removeItem: (key) => memory.delete(key),
    clear: () => memory.clear(),
};
Object.defineProperty(window, 'localStorage', { value: fakeStorage, configurable: true });

afterEach(() => {
    vi.restoreAllMocks();
    window.localStorage.clear();
    useDiscordTarget().syncFromStorage();
});

describe('useDiscordTarget', () => {
    it('starts with no choice, so the first Discord link asks', () => {
        expect(useDiscordTarget().target.value).toBeNull();
    });

    it('remembers a choice on this device, and forgets it when set back to ask', () => {
        const { target, setTarget } = useDiscordTarget();

        setTarget('app');
        expect(target.value).toBe('app');
        expect(window.localStorage.getItem(DISCORD_TARGET_STORAGE_KEY)).toBe('app');

        setTarget(null);
        expect(target.value).toBeNull();
        expect(window.localStorage.getItem(DISCORD_TARGET_STORAGE_KEY)).toBeNull();
    });

    it('reads a stored choice, and ignores a stored value it does not know', () => {
        window.localStorage.setItem(DISCORD_TARGET_STORAGE_KEY, 'browser');
        useDiscordTarget().syncFromStorage();
        expect(useDiscordTarget().target.value).toBe('browser');

        window.localStorage.setItem(DISCORD_TARGET_STORAGE_KEY, 'elsewhere');
        useDiscordTarget().syncFromStorage();
        expect(useDiscordTarget().target.value).toBeNull();
    });

    it('asks when storage cannot even be read', () => {
        vi.spyOn(fakeStorage, 'getItem').mockImplementation(() => {
            throw new Error('blocked');
        });
        useDiscordTarget().syncFromStorage();

        expect(useDiscordTarget().target.value).toBeNull();
    });

    it('keeps the choice for this visit when storage is blocked', () => {
        vi.spyOn(fakeStorage, 'setItem').mockImplementation(() => {
            throw new Error('blocked');
        });
        const { target, setTarget } = useDiscordTarget();

        setTarget('browser');
        expect(target.value).toBe('browser');
    });
});
