<script setup>
import { PhArrowSquareOut, PhGraduationCap } from '@phosphor-icons/vue';

// The S7 classes the game servers saw a trooper at this week (#891), on their row while the mark is open. A class is
// never a make-up on the servers' word alone (decided 13DEC26): the leader confirms with S7 or checks the graduation
// post, then accepts it, which opens the make-up dialog on that class and asks how it was confirmed.
defineProps({
    // The row's `classesSeen` (`Rollcall\MakeupEvidence::classesSeen()`).
    classes: { type: Array, default: () => [] },
    editable: { type: Boolean, default: false },
    name: { type: String, default: '' },
});

const emit = defineEmits(['accept']);
</script>

<template>
    <span v-for="item in classes" :key="item.eventId" class="inline-flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1" data-testid="class-seen">
        <PhGraduationCap class="size-3.5 shrink-0" aria-hidden="true" />
        <span class="min-w-0">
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
            data-testid="class-seen-accept"
            @click="emit('accept', item.eventId)"
        >
            Accept make-up
        </button>
    </span>
</template>
