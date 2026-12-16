<script setup>
import { computed, ref } from 'vue';
import { PhCaretRight, PhPlay } from '@phosphor-icons/vue';
import film from '@/lib/walkthrough.json';

// The video walkthrough of a section leader's week (#890) on docs home: the film, recorded on the hands-on tutorial's
// practice data by tests/walkthrough, its chapters to jump to, and every caption as text below it. The captions are
// drawn into the picture, so the text here is what a screen reader, a search or a muted reader gets.
const video = ref(null);
const current = ref(0);

const minutes = computed(() => Math.max(1, Math.round(film.seconds / 60)));

/** `75` as `1:15`, the way a video player writes a time. */
function clock(seconds) {
    const whole = Math.floor(seconds);

    return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, '0')}`;
}

function jump(chapter) {
    const player = video.value;
    if (!player) return;
    const seek = () => {
        player.currentTime = chapter.start;
        player.play()?.catch(() => {
            // Playing was refused (no gesture the browser counts): the player still sits at the chapter.
        });
    };
    // With nothing loaded yet (preload="none"), a time set now is dropped: load first, then seek.
    if (player.readyState >= 1) {
        seek();
    } else {
        player.addEventListener('loadedmetadata', seek, { once: true });
        player.load();
    }
}

// The chapter playing now, for the list's highlight.
function follow() {
    const at = video.value?.currentTime ?? 0;
    current.value = Math.max(0, film.chapters.findLastIndex((chapter) => chapter.start <= at + 0.25));
}
</script>

<template>
    <section id="walkthrough" class="scroll-mt-20 rounded-md border border-border bg-card" aria-labelledby="docs-walkthrough-title" data-testid="docs-walkthrough">
        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-6 pt-5 pb-4">
            <h2 id="docs-walkthrough-title" class="text-section leading-6 font-semibold">Watch a leader's week</h2>
            <p class="text-compact text-muted-foreground" data-testid="docs-walkthrough-length">Video, about {{ minutes }} {{ minutes === 1 ? 'minute' : 'minutes' }}</p>
            <p class="w-full text-muted-foreground">
                One section leader's week from Home to the sent weekly report, on practice data. It has no sound: the captions are in the picture and written out below.
            </p>
        </div>

        <video
            ref="video"
            class="aspect-[8/5] w-full border-y border-border bg-muted"
            :poster="film.poster"
            controls
            preload="none"
            playsinline
            aria-describedby="docs-walkthrough-title"
            data-testid="docs-walkthrough-video"
            @timeupdate="follow"
        >
            <source :src="film.video" type="video/webm" />
        </video>

        <div class="px-6 py-4">
            <h3 class="mb-2 text-compact font-semibold text-muted-foreground">Chapters</h3>
            <ol data-testid="docs-walkthrough-chapters">
                <li v-for="(chapter, index) in film.chapters" :key="chapter.title">
                    <button
                        type="button"
                        class="flex h-8 w-full items-center gap-2.5 rounded-md px-1.5 text-left text-compact hover:bg-muted focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none"
                        :class="index === current ? 'font-semibold' : ''"
                        :aria-label="`Play from ${clock(chapter.start)}: ${chapter.title}`"
                        @click="jump(chapter)"
                    >
                        <PhPlay v-if="index === current" weight="fill" class="size-3.5 flex-none text-primary" aria-hidden="true" />
                        <span v-else class="size-3.5 flex-none" aria-hidden="true" />
                        <span class="w-9 flex-none text-muted-foreground tabular-nums">{{ clock(chapter.start) }}</span>
                        <span class="min-w-0 truncate">{{ chapter.title }}</span>
                    </button>
                </li>
            </ol>

            <details class="group mt-3" data-testid="docs-walkthrough-transcript">
                <summary
                    class="inline-flex cursor-pointer list-none items-center gap-1.5 rounded-sm text-compact font-semibold focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none [&::-webkit-details-marker]:hidden"
                >
                    <PhCaretRight class="size-3.5 transition-transform group-open:rotate-90" aria-hidden="true" />What the video says
                </summary>
                <div class="mt-2 space-y-3 text-compact">
                    <section v-for="chapter in film.chapters" :key="chapter.title">
                        <h4 class="font-semibold">{{ chapter.title }}</h4>
                        <p v-for="line in chapter.captions" :key="line" class="text-muted-foreground">{{ line }}</p>
                    </section>
                </div>
            </details>
        </div>
    </section>
</template>
