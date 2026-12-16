<script setup>
import { ref } from 'vue';
import { PhThumbsDown, PhThumbsUp } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';

// "Did this answer your question?" (#410). Nothing is stored: No sends the reader to the forum thread or mailto link
// S6 set (DOCS_FEEDBACK_URL), so what was missing reaches a person.
const props = defineProps({
    // Where No sends the reader, or null when none is set.
    url: { type: String, default: null },
});

const answer = ref(null);

function no() {
    answer.value = 'no';
    if (props.url) window.open(props.url, '_blank', 'noopener');
}
</script>

<template>
    <div class="mt-7 flex flex-wrap items-center gap-2.5 text-compact text-muted-foreground" data-testid="guide-feedback">
        <template v-if="answer === null">
            <span>Did this answer your question?</span>
            <Button variant="secondary" @click="answer = 'yes'"><PhThumbsUp />Yes</Button>
            <Button variant="secondary" @click="no"><PhThumbsDown />No</Button>
        </template>
        <p v-else-if="answer === 'yes'" role="status">Thanks.</p>
        <p v-else role="status">
            Thanks.
            <template v-if="url">
                Say what was missing on the
                <a :href="url" target="_blank" rel="noopener" class="underline underline-offset-2">page that just opened</a>.
            </template>
            <template v-else>For a technical issue, a question or a concern, open a ticket with S6.</template>
        </p>
    </div>
</template>
