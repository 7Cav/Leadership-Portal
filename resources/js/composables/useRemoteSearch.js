import { onScopeDispose, ref, watch } from 'vue';
import { DEBOUNCE_MS, MAX_CHARS, MIN_CHARS } from '@/composables/useTrooperSearch';
import { reloadPage, sessionEnded } from '@/lib/postJson';

// Characters as the server counts them (`mb_strlen`, one per code point), not as `String.length` does (UTF-16 units,
// two for an emoji), so only the searches the server accepts are sent.
const charCount = (text) => [...text].length;

/**
 * A search box backed by a JSON endpoint, as every trooper picker has one: it waits for a pause in typing, sends the
 * trimmed text only when it is 2 to 64 characters, aborts the request a newer search replaces, and keeps only the
 * newest answer, so a slow answer for "sm" can never replace the one for "smith".
 *
 * `urlFor(q)` gets the text already URL-encoded. `map(body)` turns the answer into the list to show (the answer's
 * `troopers` by default). `status` is one of idle | loading | ready | error | throttled | tooLong: a 429 from the
 * shared search limit is `throttled`, not an empty list, and the server refusing the length (422) is `tooLong`, not a
 * broken connection. A 401 or 419 reloads the page into sign-in, as the other JSON fetches do.
 *
 * `fill(text)` puts a picked name in the box without searching for it, as a combobox does.
 */
export function useRemoteSearch(urlFor, { map = (body) => body.troopers } = {}) {
    const query = ref('');
    const status = ref('idle');
    const results = ref([]);
    const more = ref(false);

    let timer = null;
    let controller = null;
    let latest = 0;
    let filled = null;

    function clearResults(next) {
        results.value = [];
        more.value = false;
        status.value = next;
    }

    // Drops a search waiting on the pause and a request still out, so no answer from either can land.
    function cancel() {
        clearTimeout(timer);
        controller?.abort();
        controller = null;
        latest++;
    }

    async function run(q) {
        const id = ++latest;
        controller = new AbortController();
        try {
            const response = await fetch(urlFor(encodeURIComponent(q)), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: controller.signal,
            });
            if (id !== latest) return;
            if (sessionEnded(response.status)) {
                reloadPage();
                return;
            }
            // The list from an earlier text is dropped too, so nobody picks from it under the notice.
            if (response.status === 429) {
                clearResults('throttled');
                return;
            }
            // Only a search counted in range is sent, so a refusal of its length means the server counted more, as for
            // a space PHP's trim keeps: say too long.
            if (response.status === 422) {
                clearResults(charCount(q) < MIN_CHARS ? 'idle' : 'tooLong');
                return;
            }
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const body = await response.json();
            if (id !== latest) return;
            results.value = map(body);
            more.value = Boolean(body.more);
            status.value = 'ready';
        } catch (error) {
            if (error?.name === 'AbortError' || id !== latest) return;
            status.value = 'error';
        }
    }

    watch(query, (value) => {
        cancel();
        const silent = value === filled;
        filled = null;
        const q = value.trim();
        const length = charCount(q);
        if (silent || length < MIN_CHARS || length > MAX_CHARS) {
            clearResults(!silent && length > MAX_CHARS ? 'tooLong' : 'idle');
            return;
        }
        status.value = 'loading';
        timer = setTimeout(() => run(q), DEBOUNCE_MS);
    });

    // Try again shows the search under way, and drops a request still out (or a search waiting on the pause) first, so
    // only this one's answer can land.
    function retry() {
        cancel();
        status.value = 'loading';
        run(query.value.trim());
    }

    function fill(text) {
        cancel();
        clearResults('idle');
        if (query.value !== text) {
            filled = text;
            query.value = text;
        }
    }

    onScopeDispose(cancel);

    return { query, status, results, more, retry, fill };
}
