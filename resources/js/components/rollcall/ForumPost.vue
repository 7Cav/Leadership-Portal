<script setup>
import { ref } from 'vue';
import { PhWarning } from '@phosphor-icons/vue';
import BbcodePreview from '@/components/BbcodePreview.vue';

// The rollcall's forum post (Stories 3.10, 3.11; Story 10.12 look): the BBCode the company's active template makes of
// this week's marks, re-rendered on every change to them. `post` is `rollcallPost()`'s answer. It opens on the post as
// the forum will show it; "Show BBCode" swaps in the text that is copied. Both stay in the page while hidden, so the
// BBCode is always there to select by hand. Copying and posting happen outside this component. The preview draws
// `post.preview` when there is one: the same post with an empty nickname shown as a red note linking to `nicknameHref`.
// With no template to write the post, a dashed empty state says so; marking does not wait on it.
defineProps({
    post: { type: Object, required: true },
    nicknameHref: { type: String, default: null },
});

const view = ref('preview');
</script>

<template>
    <section v-if="post.state === 'ready'" aria-labelledby="forum-post-title" class="rounded-md border border-border bg-card" data-testid="forum-post">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-b border-border px-5 py-2.5 text-caption">
            <h3 id="forum-post-title" class="text-muted-foreground">
                {{ view === 'preview' ? 'As the forum will show it' : 'BBCode' }}
                <span class="ml-1" data-testid="template-version">· template version {{ post.version }}</span>
            </h3>
            <button
                type="button"
                class="underline underline-offset-2 hover:decoration-2"
                :aria-pressed="view === 'bbcode'"
                :data-testid="view === 'preview' ? 'forum-view-bbcode' : 'forum-view-preview'"
                @click="view = view === 'preview' ? 'bbcode' : 'preview'"
            >
                {{ view === 'preview' ? 'Show BBCode' : 'Show the preview' }}
            </button>
        </div>
        <div v-show="view === 'preview'" class="max-h-[32rem] overflow-auto px-5 py-4" data-testid="forum-preview">
            <BbcodePreview :source="post.preview ?? post.text" :nickname-href="nicknameHref" />
        </div>
        <pre
            v-show="view === 'bbcode'"
            class="max-h-[22rem] overflow-auto bg-muted/60 px-5 py-4 font-mono text-caption leading-relaxed whitespace-pre-wrap wrap-anywhere"
            tabindex="0"
            aria-label="BBCode"
            data-testid="forum-bbcode"
        >{{ post.text }}</pre>
    </section>
    <div v-else class="rounded-md border border-dashed border-border px-8 py-10 text-center" data-testid="forum-post-unavailable">
        <PhWarning class="mx-auto size-7 text-warning" weight="fill" aria-hidden="true" />
        <h3 class="mt-3 text-section font-semibold">There is no post to copy yet</h3>
        <p class="mx-auto mt-1 max-w-[460px] text-muted-foreground">{{ post.message }}</p>
        <p class="mx-auto mt-3 max-w-[460px] text-caption text-muted-foreground" data-testid="forum-post-marking-note">SP marks do not wait on it: you can mark the section meanwhile.</p>
    </div>
</template>
