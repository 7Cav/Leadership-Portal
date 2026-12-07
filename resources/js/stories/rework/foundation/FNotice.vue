<script setup>
import { computed } from 'vue';
import { PhCheckCircle, PhInfo, PhWarning, PhWarningOctagon } from '@phosphor-icons/vue';

// Foundation A notice: the one component that replaces WarningBanner, InlineNotice, ReportDueBanner, the changelog
// bar, the degraded-mode alert and MissingIdentityNotice. At most one per page; more than one collapses into a count.
// `critical` and `warning` are announced (role=alert); `info` and `success` are polite (role=status).
const props = defineProps({
    tone: { type: String, default: 'info', validator: (value) => ['critical', 'warning', 'info', 'success'].includes(value) },
    title: { type: String, required: true },
});

const TONES = {
    critical: { box: 'border-destructive/40 bg-destructive/6', icon: PhWarningOctagon, glyph: 'text-destructive' },
    warning: { box: 'border-warning/45 bg-warning/8', icon: PhWarning, glyph: 'text-warning' },
    info: { box: 'border-info/35 bg-info/6', icon: PhInfo, glyph: 'text-info' },
    success: { box: 'border-success/40 bg-success/6', icon: PhCheckCircle, glyph: 'text-success' },
};
const look = computed(() => TONES[props.tone]);
const role = computed(() => (props.tone === 'critical' || props.tone === 'warning' ? 'alert' : 'status'));
</script>

<template>
    <div :role="role" class="flex items-start gap-3 rounded-md border px-4 py-3 text-[14px]" :class="look.box">
        <component :is="look.icon" class="mt-0.5 size-4 shrink-0" :class="look.glyph" weight="fill" aria-hidden="true" />
        <div class="min-w-0 flex-1">
            <p class="font-semibold">{{ title }}</p>
            <div v-if="$slots.default" class="text-foreground/80"><slot /></div>
        </div>
        <div v-if="$slots.action" class="shrink-0 self-center"><slot name="action" /></div>
    </div>
</template>
