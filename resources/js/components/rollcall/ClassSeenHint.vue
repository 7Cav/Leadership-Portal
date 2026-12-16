<script setup>
import { PhArrowSquareOut, PhGraduationCap, PhTent } from '@phosphor-icons/vue';

// What the game servers saw a trooper at this week that their leader decides on, on their row while the mark is open:
// S7 classes (#891) and platoon FTXs (13DEC26). A class is never a make-up on the servers' word alone (decided 13DEC26):
// the leader confirms with S7 or checks the graduation post, then accepts it, which opens the make-up dialog on that
// class and asks how it was confirmed. A platoon FTX gives its own platoon's troopers the make-up by itself; anyone
// else's leader accepts it here, which opens the dialog on that FTX.
defineProps({
    // The row's `classesSeen` (`Rollcall\MakeupEvidence::classesSeen()` and `ftxesSeen()`): `kind` is `class` or `ftx`.
    classes: { type: Array, default: () => [] },
    editable: { type: Boolean, default: false },
    name: { type: String, default: '' },
});

const emit = defineEmits(['accept']);
</script>

<template>
    <span
        v-for="item in classes"
        :key="item.eventId"
        class="inline-flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1"
        :data-testid="item.kind === 'ftx' ? 'ftx-seen' : 'class-seen'"
    >
        <PhTent v-if="item.kind === 'ftx'" class="size-3.5 shrink-0" aria-hidden="true" />
        <PhGraduationCap v-else class="size-3.5 shrink-0" aria-hidden="true" />
        <span v-if="item.kind === 'ftx'" class="min-w-0">
            Seen at platoon FTX: {{ item.name }}<template v-if="item.minutes !== null"> ({{ item.minutes }} min)</template>.
        </span>
        <span v-else class="min-w-0">
            Seen during S7 class: {{ item.name }}<template v-if="item.minutes !== null"> ({{ item.minutes }} min)</template>. Confirm with S7 or check the graduation post.
        </span>
        <a v-if="item.url" :href="item.url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center text-foreground" :aria-label="`Open ${item.name} on the forum`">
            <PhArrowSquareOut class="size-3" aria-hidden="true" />
        </a>
        <button
            v-if="editable"
            type="button"
            class="rounded-sm text-foreground underline underline-offset-2 outline-none focus-visible:ring-2 focus-visible:ring-ring"
            :aria-label="`Accept ${item.name} as a make-up for ${name}`"
            :data-testid="item.kind === 'ftx' ? 'ftx-seen-accept' : 'class-seen-accept'"
            @click="emit('accept', item.eventId)"
        >
            Accept make-up
        </button>
    </span>
</template>
