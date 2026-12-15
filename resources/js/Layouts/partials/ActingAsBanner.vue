<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useMediaQuery } from '@vueuse/core';
import { PhWarningOctagon } from '@phosphor-icons/vue';
import { toast } from 'vue-sonner';
import { onPreviewHttpException } from '@/lib/httpError';
import ShellBar from './ShellBar.vue';

// The act-as bar (#379): red, not the view-as gold, because here every click is real. An Admin, or a leader acting as someone below them (#432), is acting with
// someone else's permissions and everything they change is recorded as them acting for that person. The same ShellBar as
// view as (Story 10.5), in the same place above the header, so it never scrolls away.
const page = usePage();
const actingAs = computed(() => page.props.actingAs ?? null);
// On a phone the bar's buttons say less, so the name beside them has room.
const phone = useMediaQuery('(max-width: 639px)');
const stopping = ref(false);

// An Admin can go back to viewing the same person or billet read only, without first going back to their own view.
const switching = ref(false);
function viewInstead() {
    switching.value = true;
    router.post(
        '/act-as/view',
        {},
        {
            onError: (errors) => toast.error(errors.act_as ?? 'Viewing did not start'),
            onHttpException: onPreviewHttpException('Viewing did not start', (message) => toast.error(message)),
            onFinish: () => (switching.value = false),
        },
    );
}

function stop() {
    stopping.value = true;
    router.delete('/act-as', {
        onHttpException: onPreviewHttpException('Acting did not stop', (message) => toast.error(message)),
        onFinish: () => (stopping.value = false),
    });
}
</script>

<template>
    <ShellBar v-if="actingAs" tone="red" :icon="PhWarningOctagon" data-testid="acting-as-banner">
        Acting as <strong class="font-semibold">{{ actingAs.label }}</strong>
        <span v-if="actingAs.kind === 'unit'" class="hidden md:inline">. Changes are real and recorded as {{ actingAs.admin }} acting as this billet.</span>
        <span v-else class="hidden md:inline">. Changes are real and recorded as {{ actingAs.admin }} acting for them.</span>
        <template #actions>
            <button v-if="actingAs.view" type="button" data-testid="acting-as-view" :disabled="stopping || switching" @click="viewInstead">{{ phone ? 'View' : 'View only' }}</button>
            <button type="button" data-testid="acting-as-stop" :disabled="stopping || switching" @click="stop">{{ phone ? 'Stop' : 'Stop acting' }}</button>
        </template>
    </ShellBar>
</template>
