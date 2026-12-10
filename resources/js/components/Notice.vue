<script setup>
import { computed } from 'vue';
import { PhCheckCircle, PhInfo, PhWarning, PhWarningOctagon } from '@phosphor-icons/vue';

// The page message (Story 10.3, the picked rework/foundation/FNotice.vue). Where several page-level messages can show at
// once, put them in a NoticeStack so only the most urgent shows and the rest fold into a count. `critical` blocks the week
// or is already late, `warning` breaks something until fixed, `info` and `success` only tell. `critical` and `warning` are
// announced (role=alert); `info` and `success` are polite (role=status). `live="status"` keeps a warning polite where it
// comes and goes while the user works (a template preview error as they type), so it does not break in each time.
//
// The title is the message's first line; a one-line message leaves it out and says everything in the body. `icon` swaps
// the tone's glyph for one that says what the notice is about (a lock for read-only). `quiet` draws an info notice
// without the tint, for a plain state such as departed or on LOA. `mild` turns a warning's glyph yellow (`--alert-medium`)
// instead of amber, for something that is no longer pressing but still worth a look (a clock change already confirmed).
const props = defineProps({
    tone: { type: String, default: 'info', validator: (value) => ['critical', 'warning', 'info', 'success'].includes(value) },
    title: { type: String, default: null },
    icon: { type: [Object, Function], default: null },
    quiet: { type: Boolean, default: false },
    mild: { type: Boolean, default: false },
    live: { type: String, default: null, validator: (value) => ['alert', 'status'].includes(value) },
});

const TONES = {
    critical: { box: 'border-destructive/40 bg-destructive/6', icon: PhWarningOctagon, glyph: 'text-destructive' },
    warning: { box: 'border-warning/45 bg-warning/8', icon: PhWarning, glyph: 'text-warning' },
    info: { box: 'border-info/35 bg-info/6', icon: PhInfo, glyph: 'text-info' },
    success: { box: 'border-success/40 bg-success/6', icon: PhCheckCircle, glyph: 'text-success' },
};

const look = computed(() => {
    const tone = TONES[props.tone];
    if (props.quiet && props.tone === 'info') return { ...tone, box: 'border-border', glyph: 'text-muted-foreground' };
    if (props.mild && props.tone === 'warning') return { ...tone, glyph: 'text-alert-medium' };

    return tone;
});
const role = computed(() => props.live ?? (props.tone === 'critical' || props.tone === 'warning' ? 'alert' : 'status'));
</script>

<template>
    <div :role="role" :data-tone="tone" class="flex flex-wrap items-start gap-x-3 gap-y-2 rounded-md border px-4 py-3 text-[14px]" :class="look.box">
        <component :is="icon ?? look.icon" class="mt-0.5 size-4 shrink-0" :class="look.glyph" weight="fill" aria-hidden="true" />
        <div class="min-w-0 flex-1 basis-[14rem]">
            <p v-if="title" class="font-semibold">{{ title }}</p>
            <div v-if="$slots.default" :class="title ? 'mt-0.5 text-foreground/80' : null"><slot /></div>
        </div>
        <div v-if="$slots.action" class="flex shrink-0 flex-wrap items-center gap-2 self-center"><slot name="action" /></div>
    </div>
</template>
