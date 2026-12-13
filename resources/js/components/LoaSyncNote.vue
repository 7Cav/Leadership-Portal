<script setup>
import { computed } from 'vue';
import { PhCalendarBlank, PhWarning } from '@phosphor-icons/vue';
import { loaSyncText } from '@/lib/loaStatus';

// Where the leave data behind a screen's numbers comes from and when it last synced (Story 4.3, AD-20), for the
// screens whose figures move with leave (on LOA, at-risk, the LOA weeks) but that draw no LOA label per trooper.
// `sync` is `LoaSyncState::toArray()`, the same the badge's popover reads, so both say the same thing. A failed,
// overdue or missing sync is said in words, with a warning icon, so a stale on-LOA count is never read as current.
const props = defineProps({
    sync: { type: Object, required: true },
});

const problem = computed(() => props.sync.stale || props.sync.neverSynced);

const text = computed(() => loaSyncText(props.sync));
</script>

<template>
    <p
        class="flex items-center gap-1.5 text-caption"
        :class="problem ? 'text-warning' : 'text-muted-foreground'"
        :role="problem ? 'status' : undefined"
        :data-state="problem ? 'problem' : 'ok'"
        data-testid="loa-sync"
    >
        <component :is="problem ? PhWarning : PhCalendarBlank" class="size-3.5 shrink-0" aria-hidden="true" />
        {{ text }}
    </p>
</template>
