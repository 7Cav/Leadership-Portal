<script setup>
import { computed, useId, useTemplateRef } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';

// The one status label (Story 10.4; FBadge and the Epic 4 mockup's StatusPill): a word in a round outline, coloured by meaning,
// for a report's send status, a leave, a rank. It draws what it is given and decides nothing. The word goes in the
// default slot; `icon` adds a glyph (the caller's choice), so the state need not rest on colour alone; `dashed` marks a
// state that is not settled (not started, needs review).
//
// `hint` is the hover text. With `details` (lines of what the label cannot fit) the label becomes a button: a tap,
// click or Enter opens the details in a popover (a tooltip never opens on touch), the hint shows as a tooltip, and the
// details always describe the label for a screen reader. Without `details` the hint is the plain `title`.
//
// Tones are the Badge's, plus two for a rank's seniority: `solid` (officers) and `strong` (warrant officers and NCOs).
defineOptions({ inheritAttrs: false });

const props = defineProps({
    tone: { type: String, default: 'neutral', validator: (value) => ['good', 'neutral', 'info', 'bad', 'warn', 'gold', 'solid', 'strong'].includes(value) },
    icon: { type: [Object, Function], default: null },
    dashed: { type: Boolean, default: false },
    hint: { type: String, default: null },
    details: { type: Array, default: null },
    // Names the hover, popover and details for tests (`loa` gives `loa-tooltip`, `loa-popover`, `loa-details`).
    testid: { type: String, default: null },
});
const part = (name) => (props.testid ? `${props.testid}-${name}` : undefined);

const RANK_TONES = {
    solid: 'border-transparent bg-foreground text-background',
    strong: 'border-foreground/30 text-foreground',
};
const variant = (tone) => (RANK_TONES[tone] ? 'neutral' : tone);
const toneClass = (tone) => RANK_TONES[tone] ?? '';

const detailId = useId();

// The label the details hang from. The tooltip and the popover are both floating layers, and the popover's trigger sits
// inside the tooltip's, so it would register itself as the tooltip's anchor and leave the popover with none: open, it
// stayed in the top left corner, off screen. The popover is told its anchor outright instead.
const trigger = useTemplateRef('trigger');
const anchor = computed(() => trigger.value?.$el ?? undefined);
</script>

<template>
    <span v-if="details?.length" class="inline-flex" data-slot="status-label">
        <TooltipProvider :delay-duration="200">
            <Popover>
                <Tooltip>
                    <TooltipTrigger as-child>
                        <PopoverTrigger as-child>
                            <Badge
                                ref="trigger"
                                as="button"
                                type="button"
                                :variant="variant(props.tone)"
                                :class="[toneClass(props.tone), dashed ? 'border-dashed' : '', 'cursor-pointer']"
                                :aria-describedby="detailId"
                                v-bind="$attrs"
                            >
                                <component :is="icon" v-if="icon" weight="bold" aria-hidden="true" />
                                <slot />
                            </Badge>
                        </PopoverTrigger>
                    </TooltipTrigger>
                    <TooltipContent v-if="hint" data-slot="status-hint" :data-testid="part('tooltip')">{{ hint }}</TooltipContent>
                </Tooltip>
                <PopoverContent :reference="anchor" class="space-y-0.5 text-caption" data-slot="status-popover" :data-testid="part('popover')">
                    <p v-for="(line, index) in details" :key="index">{{ line }}</p>
                </PopoverContent>
            </Popover>
        </TooltipProvider>
        <span :id="detailId" class="sr-only" data-slot="status-details" :data-testid="part('details')">{{ details.join('. ') }}</span>
    </span>
    <Badge v-else :variant="variant(props.tone)" :class="[toneClass(props.tone), dashed ? 'border-dashed' : '']" :title="hint ?? undefined" data-slot="status-label" v-bind="$attrs">
        <component :is="icon" v-if="icon" weight="bold" aria-hidden="true" />
        <slot />
    </Badge>
</template>
