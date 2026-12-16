<script setup>
import { computed } from 'vue';
import { PhArrowSquareOut, PhWarning } from '@phosphor-icons/vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { confirmedLine, evidenceOf, sourceLine } from '@/lib/makeups';

// What a make-up stands for, on its trooper's row (#661): "Make-up: Operation Paper Trail", the event's page when the
// calendar gave one, how a class was confirmed, and what the game servers saw. A make-up they did not show reads so
// (13DEC26: the hint is visible; a leader's word still stands). Nothing for any other mark.
const props = defineProps({
    // The row's `makeupSource` (`Rollcall\MakeupEvidence::forMark()`), or null.
    source: { type: Object, default: null },
});

const line = computed(() => sourceLine(props.source));
const evidence = computed(() => evidenceOf(props.source));
const confirmed = computed(() => confirmedLine(props.source));
const hint = computed(() =>
    props.source?.evidence === 'not_seen'
        ? 'The portal read the game servers for it and did not see them there. The make-up still counts.'
        : props.source?.evidence === 'seen'
          ? 'The game server saw them there.'
          : null,
);
</script>

<template>
    <span v-if="line" class="inline-flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-1" data-testid="makeup-source">
        <span class="min-w-0 truncate" :class="!source.kind && 'italic'" data-testid="makeup-source-label">{{ line }}</span>
        <a v-if="source.url" :href="source.url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center text-foreground" :aria-label="`Open ${source.label} on the forum`">
            <PhArrowSquareOut class="size-3" aria-hidden="true" />
        </a>
        <template v-if="confirmed">
            ·
            <a v-if="source.link" :href="source.link" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2" data-testid="makeup-source-confirmed">{{ confirmed }}</a>
            <span v-else data-testid="makeup-source-confirmed">{{ confirmed }}</span>
        </template>
        <StatusLabel
            v-if="evidence"
            :tone="evidence.tone"
            :icon="source.evidence === 'not_seen' ? PhWarning : null"
            :hint="hint"
            :data-evidence="source.evidence"
            testid="makeup-evidence"
        >
            {{ evidence.label }}
        </StatusLabel>
    </span>
</template>
