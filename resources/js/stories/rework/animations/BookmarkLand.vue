<script setup>
import { computed, nextTick, ref } from 'vue';
import { PhArrowClockwise, PhBookmarkSimple, PhFileText, PhUsersThree } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import MotionSparks from '@/components/motion/MotionSparks.vue';
import { replay, useMotion } from '@/composables/useMotion';
import AppShell from '../foundation/AppShell.vue';
import './animations.css';

// Bookmarking a page (asked for 11 December 2026: "bookmarking should have a satisfying animation in the navbar"). The
// bookmark button at the end of the trail fills, and the page takes its place in the sidebar's Bookmarks group. The
// row's room opens while something travels there, and it lands with a squash and a gold flash. Variants:
//   a  Fly in an arc   the filled bookmark leaves the button, arcs over to the sidebar and lands in the new row
//   b  Drop in         no flight: the row opens and drops into the list from above, past its place and back
//   c  Page flies in   a copy of the page's row (icon and title) lifts off the title, shrinks on the way and becomes
//                      the new row where it lands
//   d  Arc and sparks  a, with a small burst where it lands
//   e  Pop only        as built today: the button's icon pops, the row is simply there
//   f  Drop and sparks b, with d's burst as it lands (picked 11DEC26; what the portal does)
// "First bookmark" starts with an empty group: the Bookmarks label opens with the row. Remove plays the way out (the
// row closes). With motion reduced every variant shows the end state at once.
const props = defineProps({
    variant: { type: String, required: true },
    first: { type: Boolean, default: false },
});

const BASE = [{ id: 1, label: 'Weekly report', icon: PhFileText }];
const PAGE = { id: 9, label: 'Alpha Company', icon: PhUsersThree };

const { reduced } = useMotion();
const items = ref(props.first ? [] : [...BASE]);
const bookmarked = ref(false);
// The new row is in the list but still empty while something travels to it (`arriving`), then shows (`landed`).
const arriving = ref(false);
const sparks = ref(false);
const groupOpening = ref(false);

const button = ref(null);
const titleChip = ref(null);
const list = ref(null);
const sparkAt = ref(null);

const flies = computed(() => ['a', 'c', 'd'].includes(props.variant));

// Story-only keyframes (animations.css) are played inline, the way `replay` plays the motion system's own.
function play(el, animation) {
    if (!el || reduced.value) return;
    el.style.animation = 'none';
    void el.offsetWidth;
    el.style.animation = animation;
    el.addEventListener('animationend', (event) => event.target === el && (el.style.animation = ''), { once: true });
}

// The new row's room opens (pushing anything below down) with nothing in it yet.
function open(row) {
    row.style.overflow = 'hidden';
    replay(row, 'animate-motion-slide-down');
    row.addEventListener('animationend', () => (row.style.overflow = ''), { once: true });
}

const rowOf = (id) => list.value?.querySelector(`[data-bookmark="${id}"]`);

// A flight from one element's centre to another's: the outer layer moves across with a soft in-out, the inner one
// moves down with a curve that first goes up (a negative control point), so together they draw an arc. The innermost
// layer carries the scale: a dip before take-off, bigger at the top of the arc, back to size on landing.
function fly(from, to, content, { duration = 720, lift = 1 } = {}) {
    const a = from.getBoundingClientRect();
    const b = to.getBoundingClientRect();
    const dx = b.left + b.width / 2 - (a.left + a.width / 2);
    const dy = b.top + b.height / 2 - (a.top + a.height / 2);

    const outer = document.createElement('div');
    Object.assign(outer.style, { position: 'fixed', left: `${a.left}px`, top: `${a.top}px`, width: `${a.width}px`, height: `${a.height}px`, zIndex: '80', pointerEvents: 'none' });
    outer.setAttribute('aria-hidden', 'true');
    outer.dataset.bookmarkGhost = '';
    const inner = document.createElement('div');
    inner.style.width = inner.style.height = '100%';
    const body = document.createElement('div');
    Object.assign(body.style, { width: '100%', height: '100%', display: 'grid', placeItems: 'center' });
    body.append(content);
    inner.append(body);
    outer.append(inner);
    document.body.append(outer);

    const across = outer.animate([{ transform: 'translateX(0)' }, { transform: `translateX(${dx}px)` }], { duration, easing: 'cubic-bezier(0.45, 0, 0.25, 1)', fill: 'forwards' });
    inner.animate([{ transform: 'translateY(0)' }, { transform: `translateY(${dy}px)` }], { duration, easing: `cubic-bezier(0.3, ${-1.4 * lift}, 0.7, 1)`, fill: 'forwards' });
    body.animate(
        [
            { transform: 'scale(1)', easing: 'cubic-bezier(0.5, 0, 0.75, 0)' },
            { transform: 'scale(0.8)', offset: 0.12, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)' },
            { transform: 'scale(1.35) rotate(-10deg)', offset: 0.5, easing: 'cubic-bezier(0.4, 0, 0.2, 1)' },
            { transform: 'scale(1) rotate(0)', offset: 1 },
        ],
        { duration, fill: 'forwards' },
    );

    return across.finished.then(() => outer.remove());
}

function icon() {
    const span = document.createElement('span');
    span.innerHTML = button.value.querySelector('svg').outerHTML;
    Object.assign(span.style, { color: 'var(--primary)', display: 'grid', placeItems: 'center' });
    span.firstElementChild.style.width = span.firstElementChild.style.height = '16px';

    return span;
}

function chip() {
    const copy = titleChip.value.cloneNode(true);
    copy.removeAttribute('data-testid');
    Object.assign(copy.style, { opacity: '1', boxShadow: 'var(--shadow-floating)', background: 'var(--sidebar)' });

    return copy;
}

async function bookmark() {
    if (bookmarked.value) return remove();
    bookmarked.value = true;
    const iconEl = button.value.querySelector('svg');
    if (!reduced.value) replay(iconEl, 'animate-motion-pop');

    groupOpening.value = items.value.length === 0;
    arriving.value = flies.value && !reduced.value;
    items.value = [...items.value, PAGE];
    await nextTick();
    const row = rowOf(PAGE.id);
    if (reduced.value || props.variant === 'e') return settle(row, false);
    if (groupOpening.value) play(row.closest('[data-testid="nav-group-bookmarks"]'), 'bm-group 360ms cubic-bezier(0.2, 0.8, 0.2, 1) both');
    if (props.variant === 'b' || props.variant === 'f') {
        open(row);
        replay(row.querySelector('[data-bookmark-body]'), 'animate-motion-drop');
        if (props.variant === 'f') burst();
        return settle(row, true, 300);
    }
    open(row);
    const target = row.querySelector('[data-bookmark-icon]');
    const from = props.variant === 'c' ? titleChip.value : button.value;
    const to = props.variant === 'c' ? row.querySelector('[data-bookmark-body]') : target;
    await fly(from, to, props.variant === 'c' ? chip() : icon(), { duration: props.variant === 'c' ? 760 : 700, lift: props.variant === 'c' ? 0.6 : 1 });
    arriving.value = false;
    play(target, 'bm-land 440ms linear');
    if (props.variant === 'd') burst();
    settle(row, true);
}

// A small burst at the row's icon (in F it waits for the drop to land: MotionSparks' delay).
function burst() {
    sparkAt.value = PAGE.id;
    sparks.value = false;
    window.requestAnimationFrame(() => (sparks.value = true));
    window.setTimeout(() => (sparks.value = false), 1300);
}

function settle(row, flash, delay = 0) {
    arriving.value = false;
    groupOpening.value = false;
    if (flash) window.setTimeout(() => replay(row.querySelector('[data-bookmark-body]'), 'animate-motion-highlight'), delay);
}

async function remove() {
    bookmarked.value = false;
    const row = rowOf(PAGE.id);
    if (!row || reduced.value || props.variant === 'e') {
        items.value = items.value.filter((item) => item.id !== PAGE.id);
        return;
    }
    replay(row, 'animate-motion-collapse');
    row.addEventListener(
        'animationend',
        () => {
            items.value = items.value.filter((item) => item.id !== PAGE.id);
        },
        { once: true },
    );
}

function reset() {
    document.querySelectorAll('[data-bookmark-ghost]').forEach((el) => el.remove());
    items.value = props.first ? [] : [...BASE];
    bookmarked.value = false;
    arriving.value = false;
    sparks.value = false;
}
</script>

<template>
    <AppShell active="roster" :crumbs="['Roster', 'Alpha Company']" title="Alpha Company" :style="{ '--motion-tone': 'var(--primary)' }">
        <template #crumb-after>
            <button
                ref="button"
                type="button"
                class="ml-1 grid size-6 place-items-center rounded-md hover:bg-muted"
                :class="bookmarked ? 'text-primary' : 'text-muted-foreground'"
                :aria-pressed="bookmarked"
                :aria-label="bookmarked ? 'Remove bookmark' : 'Bookmark this page'"
                data-testid="bookmark-toggle"
                @click="bookmark"
            >
                <PhBookmarkSimple class="size-4" :weight="bookmarked ? 'fill' : 'regular'" />
            </button>
        </template>

        <template #after-operations>
            <div v-if="items.length" class="mt-4" data-testid="nav-group-bookmarks">
                <p class="mb-1 px-2 text-caption font-semibold text-muted-foreground">Bookmarks</p>
                <ul ref="list" class="space-y-0.5">
                    <li
                        v-for="item in items"
                        :key="item.id"
                        :data-bookmark="item.id"
                        class="relative"
                        :style="item.id === PAGE.id ? { '--motion-height': '2rem' } : null"
                    >
                        <a
                            href="#"
                            data-bookmark-body
                            class="flex h-8 items-center gap-2.5 rounded-md px-2 hover:bg-muted"
                            :class="[item.id === PAGE.id && 'bg-muted font-semibold', item.id === PAGE.id && arriving && 'opacity-0']"
                            @click.prevent
                        >
                            <span data-bookmark-icon class="grid size-4 place-items-center">
                                <PhBookmarkSimple class="size-4" :class="item.id === PAGE.id ? 'text-primary' : 'text-muted-foreground'" :weight="item.id === PAGE.id ? 'fill' : 'regular'" aria-hidden="true" />
                            </span>
                            <span class="truncate">{{ item.label }}</span>
                        </a>
                        <span v-if="sparkAt === item.id" class="pointer-events-none absolute top-4 left-4"><MotionSparks :play="sparks" :count="8" :reach="26" :delay="variant === 'f' ? 260 : 0" /></span>
                    </li>
                </ul>
            </div>
        </template>

        <template #actions>
            <Button size="sm" variant="secondary" data-testid="replay" @click="reset"><PhArrowClockwise class="size-4" aria-hidden="true" />Reset</Button>
        </template>

        <p class="text-muted-foreground">
            Press the bookmark after "Alpha Company" in the trail, then again to remove it.
            <template v-if="first"> This one starts with no bookmarks, so the group opens too.</template>
        </p>
        <!-- What travels in "Page flies in": the page as a sidebar row would draw it. Hidden; only its copy is seen. -->
        <div ref="titleChip" class="pointer-events-none mt-4 flex h-8 w-[216px] items-center gap-2.5 rounded-md px-2 font-semibold opacity-0" aria-hidden="true" data-testid="title-chip">
            <PhBookmarkSimple class="size-4 text-primary" weight="fill" />
            <span class="truncate">Alpha Company</span>
        </div>
        <div class="mt-2 grid gap-3">
            <div v-for="i in 5" :key="i" class="h-10 rounded-md border border-border bg-card" />
        </div>
    </AppShell>
</template>
