import { readonly, ref } from 'vue';
import { DISCORD_TARGETS } from '@/lib/contactLinks';

// Where the viewer's Discord links open (#1228): 'browser', 'app', or null while they have not chosen, so the first
// Discord link they click asks. One module-level ref, like the theme (`useTheme`), so the account menu's control and
// every link on the page agree. Kept on this device only.
export const DISCORD_TARGET_STORAGE_KEY = 'portal-discord-target';

// The page's storage: `window`'s, which in a test is the DOM's rather than Node's own global.
const storage = () => (typeof window === 'undefined' ? undefined : window.localStorage);

function stored() {
    try {
        const value = storage()?.getItem(DISCORD_TARGET_STORAGE_KEY);
        return DISCORD_TARGETS.includes(value) ? value : null;
    } catch {
        return null;
    }
}

const target = ref(stored());

export function useDiscordTarget() {
    // 'browser' or 'app' saves the choice; anything else clears it, so the next Discord link asks again.
    function setTarget(value) {
        const next = DISCORD_TARGETS.includes(value) ? value : null;
        target.value = next;

        // Storage can be blocked (private mode, disabled site data). The choice still holds for this visit, as the
        // theme's does; the next visit asks again.
        try {
            if (next) storage()?.setItem(DISCORD_TARGET_STORAGE_KEY, next);
            else storage()?.removeItem(DISCORD_TARGET_STORAGE_KEY);
        } catch {
            // Intentionally ignored: see above.
        }
    }

    // Re-read storage, for tests and for a choice made in another tab.
    function syncFromStorage() {
        target.value = stored();
    }

    return { target: readonly(target), setTarget, syncFromStorage };
}
