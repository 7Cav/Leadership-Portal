import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { onHttpException } from '@/lib/httpError';

// The sidebar's bookmarks, shared with every page as `bookmarks` (App\Bookmarks\SidebarBookmarks): the person's own
// list, the slot limit, and the page on screen when it can be bookmarked. Null during view as, act as and the tutorial,
// which hides the section and the button. Each write reloads the page's props, so the list follows the server.
// Set while a bookmark the person just added is on its way from the server: the sidebar plays its landing on the row
// that turns up, and only then (never for a list that changed for another reason, or on load).
const landing = ref(false);

export function useBookmarks() {
    const page = usePage();
    const bookmarks = computed(() => page.props.bookmarks ?? null);
    const items = computed(() => bookmarks.value?.items ?? []);
    const limit = computed(() => bookmarks.value?.limit ?? 10);
    const current = computed(() => bookmarks.value?.current ?? null);
    // Bookmarks to a page switched off for now (the docs, a guide's feature): not listed, but each holds a slot.
    const hidden = computed(() => bookmarks.value?.hidden ?? 0);
    const full = computed(() => items.value.length + hidden.value >= limit.value);

    const options = (failed) => ({
        preserveScroll: true,
        preserveState: true,
        onError: (errors) => toast.error(errors.bookmark ?? Object.values(errors)[0] ?? `${failed}. Try again.`),
        onHttpException: onHttpException(failed, (message) => toast.error(message)),
    });

    function add(target) {
        landing.value = true;
        router.post('/bookmarks', { route: target.route, params: target.params ?? {} }, { ...options('The page was not bookmarked'), onFinish: () => window.setTimeout(() => (landing.value = false), 0) });
    }

    function remove(id) {
        router.delete(`/bookmarks/${id}`, options('The bookmark was not removed'));
    }

    function move(id, direction) {
        router.patch(`/bookmarks/${id}`, { direction }, options('The bookmark was not moved'));
    }

    return { bookmarks, items, limit, hidden, current, full, landing, add, remove, move };
}
