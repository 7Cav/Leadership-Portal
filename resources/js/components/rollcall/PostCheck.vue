<script setup>
// The reply reader's check of the roll call post in its thread (`posted.check`), with the posted stamp: a quiet line
// while the post is found or not read yet, a warning with the reason when it is not as it should be. Nothing with no
// thread link, since nothing is read then. The wording is `postCheck()`'s.
import { computed } from 'vue';
import Notice from '@/components/Notice.vue';
import { postCheck } from '@/lib/postCheck';

const props = defineProps({
    // `{ status, detail, at }` from the server, or null with no thread link.
    check: { type: Object, default: null },
});

const result = computed(() => postCheck(props.check));
</script>

<template>
    <Notice v-if="result?.state === 'flagged'" tone="warning" title="Check the roll call thread" data-testid="post-check" data-state="flagged">
        {{ result.text }}<template v-if="result.checked"> Checked {{ result.checked }}.</template>
    </Notice>
    <p v-else-if="result" class="text-caption text-muted-foreground" data-testid="post-check" :data-state="result.state">{{ result.text }}</p>
</template>
