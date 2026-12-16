<script setup>
import { onMounted, ref } from 'vue';

// The terminal surface, standing in for xterm.js in the mockup. It stays dark in both portal themes: an olive-black
// field (the portal's neutral hue, 75) with the gold of the portal's accent on the prompt and the cursor, and ANSI
// colours drawn from the portal's own status hues so `ERROR` here reads like Destructive everywhere else.
defineProps({
    // Each line: a list of [text, tone] segments.
    lines: { type: Array, required: true },
    cursor: { type: Boolean, default: true },
    // After the session closed: the scrollback stays readable but no longer takes input.
    closed: { type: Boolean, default: false },
});

// Like xterm.js, the newest line is in view: the pane opens scrolled to the bottom.
const pane = ref(null);
onMounted(() => {
    pane.value.scrollTop = pane.value.scrollHeight;
});

const TONES = {
    plain: 'text-[hsl(75_12%_86%)]',
    dim: 'text-[hsl(75_8%_56%)]',
    user: 'text-[hsl(43_90%_60%)] font-semibold',
    path: 'text-[hsl(206_70%_70%)]',
    ok: 'text-[hsl(148_45%_58%)]',
    warn: 'text-[hsl(36_90%_62%)]',
    err: 'text-[hsl(3_80%_68%)] font-semibold',
    badge: 'bg-[hsl(206_64%_40%)] text-white font-semibold',
};
</script>

<template>
    <div
        ref="pane"
        class="console-term h-full overflow-y-auto bg-[hsl(75_10%_7%)] px-4 py-3 font-mono text-compact leading-[20px] whitespace-pre-wrap break-all"
        role="log"
        aria-label="Terminal output"
        :aria-disabled="closed || undefined"
    >
        <div v-for="(line, index) in lines" :key="index" class="min-h-5" :class="closed ? 'opacity-70' : ''">
            <span v-for="(segment, part) in line" :key="part" :class="TONES[segment[1]]">{{ segment[0] }}</span>
            <span v-if="cursor && !closed && index === lines.length - 1" class="console-cursor inline-block h-[17px] w-[8px] translate-y-[3px] bg-[hsl(43_90%_60%)]" aria-hidden="true" />
        </div>
        <slot />
    </div>
</template>

<style scoped>
.console-term {
    font-family: ui-monospace, 'SF Mono', 'Cascadia Mono', Menlo, Consolas, monospace;
    scrollbar-color: hsl(75 6% 26%) transparent;
}
.console-cursor {
    animation: console-blink 1.1s steps(1) infinite;
}
@keyframes console-blink {
    50% {
        opacity: 0;
    }
}
@media (prefers-reduced-motion: reduce) {
    .console-cursor {
        animation: none;
    }
}
</style>
