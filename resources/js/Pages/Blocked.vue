<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { PhLockSimple } from '@phosphor-icons/vue';
import { toast } from 'vue-sonner';
import EmptyState from '@/components/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { useViewAs } from '@/composables/useViewAs';
import { onPreviewHttpException } from '@/lib/httpError';

// A page the previewed or acted-as identity may not open (403 or 404 for them), while view as or act as is on. The
// server sends only who is previewed or acted as, never the page's data. It sits in the shell as an empty state, with
// the way out beside the words as well as in the bar above (Story 10.5).
const props = defineProps({
    mode: { type: String, required: true },
    kind: { type: String, required: true },
});

const noun = computed(() => ({ unit: 'unit', billet: 'billet' })[props.kind] ?? 'trooper');
const verb = computed(() => (props.mode === 'actAs' ? 'acting as' : 'viewing as'));
const message = computed(() => `The ${noun.value} you are ${verb.value} does not have permission to see this page.`);
const way = computed(() => (props.mode === 'actAs' ? 'Stop acting' : 'Exit view'));

const { exit: exitViewAs } = useViewAs();
const leaving = ref(false);

function leave() {
    leaving.value = true;
    const options = {
        onHttpException: onPreviewHttpException(props.mode === 'actAs' ? 'Acting did not stop' : 'View as did not end', (text) => toast.error(text)),
        onFinish: () => (leaving.value = false),
    };
    if (props.mode === 'actAs') router.delete('/act-as', options);
    else exitViewAs(options);
}
</script>

<template>
    <Head title="No access · 7Cav Leadership Portal" />

    <EmptyState :icon="PhLockSimple" :title="message" data-testid="blocked-page">
        Use {{ way }} in the bar above to see it as yourself.
        <template #action>
            <Button variant="secondary" size="sm" :disabled="leaving" data-testid="blocked-exit" @click="leave">{{ way }}</Button>
        </template>
    </EmptyState>
</template>
