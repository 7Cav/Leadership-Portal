<script setup>
import { ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { PhThumbsDown, PhThumbsUp } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { forumZulu } from '@/lib/forumDate';

// "Did this answer your question?" (#410). Each answer is logged with who gave it (POST {guide}/feedback; the same answer twice in a row is logged once); No also
// sends the reader to the forum thread or mailto link S6 set (DOCS_FEEDBACK_URL), so what was missing reaches a person.
// Admins see how readers answered: each answer's share of the people who answered, and every press.
const props = defineProps({
    // The guide's URL, `/docs/{section}/{slug}`: the press is posted to `{guideUrl}/feedback`.
    guideUrl: { type: String, required: true },
    // Where No sends the reader, or null when none is set.
    url: { type: String, default: null },
    // For an Admin only, else null: `{ total, yes: { count, percent }, no: { count, percent }, log: [{ id, user, answer, at }] }`.
    ratings: { type: Object, default: null },
});

const answer = ref(null);
const page = usePage();

function press(value) {
    answer.value = value;
    if (value === 'no' && props.url) window.open(props.url, '_blank', 'noopener');
    // A view as is a read-only preview: the press is not logged. Nothing on screen waits on the post: the reader sees
    // "Thanks." at once, and an Admin's figures refresh when it lands.
    if (page.props.viewAs) return;
    router.post(`${props.guideUrl}/feedback`, { answer: value }, { preserveScroll: true, preserveState: true, only: ['ratings'] });
}

const share = (part) => `${part.percent}% (${part.count})`;
</script>

<template>
    <div class="mt-7">
        <div class="flex flex-wrap items-center gap-2.5 text-compact text-muted-foreground" data-testid="guide-feedback">
            <template v-if="answer === null">
                <span>Did this answer your question?</span>
                <Button variant="secondary" @click="press('yes')"><PhThumbsUp />Yes</Button>
                <Button variant="secondary" @click="press('no')"><PhThumbsDown />No</Button>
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

        <section v-if="ratings" class="mt-3 rounded-md border border-border bg-card px-3.5 py-3 text-compact" aria-labelledby="guide-ratings-title" data-testid="guide-ratings">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <h2 id="guide-ratings-title" class="font-semibold">Answers</h2>
                <Badge>Admin only</Badge>
                <template v-if="ratings.total > 0">
                    <span class="inline-flex items-center gap-1.5" data-testid="guide-ratings-yes"><PhThumbsUp aria-hidden="true" class="text-success" /><span class="text-muted-foreground">Yes</span>{{ share(ratings.yes) }}</span>
                    <span class="inline-flex items-center gap-1.5" data-testid="guide-ratings-no"><PhThumbsDown aria-hidden="true" class="text-destructive" /><span class="text-muted-foreground">No</span>{{ share(ratings.no) }}</span>
                </template>
                <span v-else class="text-muted-foreground">Nobody has answered yet.</span>
            </div>

            <details v-if="ratings.log.length" class="mt-2.5 group">
                <summary class="cursor-pointer text-muted-foreground hover:text-foreground">Who answered</summary>
                <p class="mt-2 text-caption text-muted-foreground">Each person counts once, by their latest answer. The list shows each answer and each change, newest first.</p>
                <table class="mt-2 w-full text-left tabular-nums" data-testid="guide-ratings-log">
                    <thead class="text-caption text-muted-foreground">
                        <tr>
                            <th class="py-1 pr-3 font-medium">Name</th>
                            <th class="py-1 pr-3 font-medium">Answer</th>
                            <th class="py-1 font-medium">Time (UTC)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in ratings.log" :key="row.id" class="border-t border-border">
                            <td class="py-1.5 pr-3">{{ row.user }}</td>
                            <td class="py-1.5 pr-3">{{ row.answer === 'yes' ? 'Yes' : 'No' }}</td>
                            <td class="py-1.5 text-muted-foreground">{{ forumZulu(row.at) }}</td>
                        </tr>
                    </tbody>
                </table>
            </details>
        </section>
    </div>
</template>
