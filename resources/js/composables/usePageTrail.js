import { onBeforeUnmount, ref, watchEffect } from 'vue';

// The steps a page adds to the shell's breadcrumb after its nav item (Story 10.7): the roster's unit trail, so the page
// shows one breadcrumb, "Roster › Alpha Company › 1st Platoon", rather than a second path of its own under the shell's.
// `[{ label, href }]`; the last step is where you are. The layout persists across visits, so a page's steps are dropped
// when it unmounts.
export const pageTrail = ref([]);

export function usePageTrail(steps) {
    watchEffect(() => (pageTrail.value = steps.value ?? []));
    onBeforeUnmount(() => (pageTrail.value = []));
}
