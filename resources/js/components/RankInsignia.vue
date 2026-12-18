<script setup>
import { computed } from 'vue';
import { INSIGNIA_BOX, rankInsigniaPlacement, rankInsigniaUrl } from '@/lib/rankInsignia';
import { RANK_NAMES } from '@/lib/roster';

// The small rank insignia the rollcall post prints before a name, drawn the way the post preview draws it: a fixed
// square with the insignia optically centred, so every rank carries the same weight and nothing shifts as it loads.
// Nothing at all for a rank without one.
const props = defineProps({
    rank: { type: String, default: null },
    // '' when the rank is written right next to it (the default); null to name the rank instead.
    alt: { type: String, default: '' },
});

// In running text the square's middle sits on the middle of the capitals (Inter's are 0.727em tall), measured from the
// baseline, so it lines up however the platform places text in its line. `middle` would use the lower-case middle,
// a pixel or two low. In a flex row, which centres the square on the line box instead, vertical-align does nothing.
const CAP_MIDDLE = `calc(0.364em - ${INSIGNIA_BOX / 2}px)`;
const src = computed(() => rankInsigniaUrl(props.rank));
const place = computed(() => rankInsigniaPlacement(props.rank));
const altText = computed(() => props.alt ?? (RANK_NAMES[String(props.rank ?? '').toUpperCase()] || props.rank || ''));
</script>

<template>
    <span
        v-if="src && place"
        class="relative inline-block shrink-0 overflow-hidden"
        :style="{ width: `${INSIGNIA_BOX}px`, height: `${INSIGNIA_BOX}px`, verticalAlign: CAP_MIDDLE }"
        data-testid="rank-insignia"
    >
        <img
            :src="src"
            :alt="altText"
            class="absolute max-w-none"
            :style="{ width: `${place.width}px`, height: `${place.height}px`, left: `${place.left}px`, top: `${place.top}px` }"
            loading="lazy"
            decoding="async"
        />
    </span>
</template>
