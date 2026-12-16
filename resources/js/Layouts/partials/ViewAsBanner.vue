<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useMediaQuery } from '@vueuse/core';
import { PhEye } from '@phosphor-icons/vue';
import { toast } from 'vue-sonner';
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { useViewAs } from '@/composables/useViewAs';
import { onPreviewHttpException } from '@/lib/httpError';
import ShellBar from './ShellBar.vue';

// The view-as bar (Story 1.13; the Enterprise console's gold impersonation bar since Story 10.5). It rides in the sticky
// top, above the header, so it stays on screen however far the page scrolls: a leader must never forget they are
// looking through someone else's eyes.
const { viewAs, subject, exit } = useViewAs();
const leaving = ref(false);

function leave() {
    leaving.value = true;
    exit({
        onHttpException: onPreviewHttpException('View as did not end', (message) => toast.error(message)),
        onFinish: () => (leaving.value = false),
    });
}

// Act as (#379): from a preview, an Admin can take over with its permissions, writes included. A person ("Act as them";
// another Admin is acted as without their Admin rights), or a unit's billet with no person behind it ("Act as this
// billet"). Only an Admin is offered either (`viewAs.actAs`: the real user is an Admin, whoever the preview shows); the
// server checks anyway.
// Someone on the roster who has never signed in has no account to act for, so acting as them is acting as the billet
// they hold; with none, there is nothing to act as.
const throughBillet = computed(() => viewAs.value?.kind === 'trooper');
const actsOnBillet = computed(() => viewAs.value?.kind === 'unit' || throughBillet.value);
const canActAs = computed(
    () => viewAs.value?.actAs === true && (viewAs.value?.kind === 'user' || viewAs.value?.kind === 'unit' || (throughBillet.value && Boolean(viewAs.value.designation))),
);
const actLabel = computed(() => (throughBillet.value ? 'Act as their billet' : actsOnBillet.value ? 'Act as this billet' : 'Act as them'));
// On a phone the bar's buttons say less, so the name beside them has room.
const phone = useMediaQuery('(max-width: 639px)');
const confirming = ref(false);
const starting = ref(false);
const actError = ref(null);

function actAs() {
    starting.value = true;
    actError.value = null;
    router.post(
        '/act-as',
        { kind: viewAs.value.kind, id: viewAs.value.id },
        {
            onSuccess: () => (confirming.value = false),
            onError: (errors) => (actError.value = errors.act_as ?? 'You cannot act as this person.'),
            onHttpException: onPreviewHttpException('Acting did not start', (message) => (actError.value = message)),
            onFinish: () => (starting.value = false),
        },
    );
}
</script>

<template>
    <ShellBar v-if="viewAs" :icon="PhEye" data-testid="view-as-banner">
        You are viewing as <strong class="font-semibold">{{ subject }}</strong>
        <!-- A person is named with their billet (Chief of Staff), or the callsign of the unit they lead without one. -->
        <template v-if="viewAs.kind !== 'unit' && (viewAs.billet || viewAs.designation)">
            <span class="max-sm:hidden" data-testid="view-as-billet"> ({{ viewAs.billet ?? viewAs.designation }})</span>
        </template>
        <template v-else-if="viewAs.kind === 'unit' && viewAs.unitName !== viewAs.designation">
            <span class="hidden sm:inline"> ({{ viewAs.unitName }})</span>
        </template>
        <span class="max-sm:hidden" data-testid="view-as-read-only">. Changes are disabled.</span>
        <template #actions>
            <button v-if="canActAs" type="button" data-testid="act-as-open" @click="confirming = true">{{ phone ? 'Act as' : actLabel }}</button>
            <button type="button" data-testid="view-as-exit" :disabled="leaving" @click="leave">{{ phone ? 'Exit' : 'Exit view' }}</button>
        </template>
    </ShellBar>

    <AlertDialog :open="confirming" @update:open="(open) => (confirming = open)">
        <AlertDialogContent class="sm:max-w-md" data-testid="act-as-dialog">
            <AlertDialogTitle class="text-section leading-snug font-semibold">
                {{ actsOnBillet ? `Act as the leader of ${viewAs?.designation}?` : `Act as ${viewAs?.label}?` }}
            </AlertDialogTitle>
            <AlertDialogDescription v-if="actsOnBillet" class="text-compact text-muted-foreground">
                <template v-if="throughBillet">{{ viewAs?.label }} has never signed in, so you act as the billet they hold.</template>
                You get exactly the permissions of that unit's leader, whoever holds the billet or if nobody does, and lose
                your Admin ones until you stop. Everything you change is real and is recorded in your name, as that billet.
            </AlertDialogDescription>
            <AlertDialogDescription v-else class="text-compact text-muted-foreground">
                You get exactly their permissions, never Admin ones (not even theirs), and lose your own Admin ones until
                you stop. Everything you change is real and the audit log records it as you acting for them.
            </AlertDialogDescription>
            <p v-if="actError" role="alert" class="text-caption text-destructive" data-testid="act-as-error">{{ actError }}</p>
            <AlertDialogFooter class="flex-row flex-wrap justify-end gap-2">
                <AlertDialogCancel :disabled="starting" class="mt-0">Cancel</AlertDialogCancel>
                <Button variant="danger" :disabled="starting" data-testid="act-as-confirm" @click="actAs">{{ actLabel }}</Button>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
