<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

// The graph of one `animate-motion-*` utility, read from the CSS itself: a probe element gets the class, its
// animations are paused and stepped through with the Web Animations API, and every property that changes is
// plotted over time, each on its own scale (opacity-like ones from 0; scale, rotation and moves round their range). Ticks on the time axis are the keyframes;
// `marks` adds named moments (when the sparks leave). While `playing`, a playhead runs across in real time.
const props = defineProps({
    utility: { type: String, required: true },
    // What the probe is: a box (most), an SVG path (draw), or a bar inside a track (progress).
    probe: { type: String, default: 'box' },
    marks: { type: Array, default: () => [] },
    playing: { type: Number, default: 0 },
});

const W = 260;
const H = 84;
const PAD = 6;
const series = ref([]);
const ticks = ref([]);
const total = ref(0);
const host = ref(null);
const head = ref(null);
let frame = 0;

const COLORS = ['var(--primary)', 'var(--success)', 'var(--info)', 'var(--muted-foreground)'];
const LABELS = { scale: 'scale', x: 'x', y: 'y', rotate: 'rotate', opacity: 'opacity', size: 'size', border: 'border', fill: 'fill', clip: 'reveal', shadow: 'ring', tint: 'tint', bright: 'brightness', stroke: 'drawn' };

function read(el) {
    const cs = getComputedStyle(el);
    const out = {};
    const m = cs.transform && cs.transform !== 'none' ? new DOMMatrixReadOnly(cs.transform) : new DOMMatrixReadOnly();
    out.scale = Math.hypot(m.a, m.b);
    out.rotate = (Math.atan2(m.b, m.a) * 180) / Math.PI;
    out.x = m.e;
    out.y = m.f;
    out.opacity = Number(cs.opacity);
    out.size = props.probe === 'bar' ? parseFloat(cs.width) : parseFloat(cs.height);
    out.border = parseFloat(cs.borderTopWidth) || 0;
    out.fill = parseFloat(cs.backgroundSize) || 0;
    const clip = cs.clipPath.match(/inset\(([^)]*)\)/);
    out.clip = clip ? 100 - (parseFloat(clip[1].split(' ')[1] ?? clip[1]) || 0) : 100;
    const nums = cs.boxShadow === 'none' ? [] : [...cs.boxShadow.matchAll(/(-?[\d.]+)px/g)].map((x) => Number(x[1]));
    out.shadow = nums.length >= 4 ? Math.max(nums[3], nums[2] / 4) : 0;
    const bg = cs.backgroundColor.match(/[\d.]+/g)?.map(Number) ?? [0, 0, 0, 0];
    // Premultiplied, so a fade to transparent reads as a fade and not a jump in colour.
    const a = bg[3] ?? 1;
    out.tint = [bg[0] * a, bg[1] * a, bg[2] * a, a * 255];
    const bright = cs.filter.match(/brightness\(([\d.]+)\)/);
    out.bright = bright ? Number(bright[1]) : 1;
    if (props.probe === 'path') out.stroke = -parseFloat(cs.strokeDashoffset) || 0;

    return out;
}

function sample() {
    const box = host.value;
    if (!box) return;
    box.innerHTML = '';
    let el;
    if (props.probe === 'path') {
        box.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24"><path d="M5 12.5l4.5 4.5L19 7.5" stroke="currentColor" fill="none" style="stroke-dasharray:24;--motion-length:24" /></svg>';
        el = box.querySelector('path');
    } else if (props.probe === 'bar') {
        box.innerHTML = '<div style="width:100px;height:6px"><div style="height:6px;background:var(--primary)"></div></div>';
        el = box.firstChild.firstChild;
    } else {
        el = document.createElement('div');
        el.style.cssText = 'width:40px;height:20px;border:0 solid var(--border);background:var(--card);background-image:linear-gradient(var(--primary),var(--primary));background-repeat:no-repeat;--motion-height:20px';
        box.appendChild(el);
    }
    el.classList.add(props.utility);
    const anims = el.getAnimations();
    if (!anims.length) return;
    anims.forEach((a) => a.pause());
    const end = Math.max(...anims.map((a) => a.effect.getComputedTiming().endTime));
    total.value = end;
    const main = anims[0].effect.getComputedTiming();
    ticks.value = anims[0].effect.getKeyframes().map((k) => (main.delay ?? 0) + k.computedOffset * main.duration);

    const steps = 90;
    const rows = [];
    for (let i = 0; i <= steps; i++) {
        const t = Math.min((end * i) / steps, end - 0.5);
        anims.forEach((a) => (a.currentTime = t));
        rows.push(read(el));
    }
    // Colour: how far each frame's background is from the last frame's, so a wash that fades reads as one curve.
    const last = rows[rows.length - 1].tint;
    for (const r of rows) r.tint = Math.hypot(...r.tint.map((v, i) => v - last[i]));

    const keys = Object.keys(LABELS).filter((k) => rows.some((r) => r[k] !== undefined) && Math.max(...rows.map((r) => r[k] ?? 0)) - Math.min(...rows.map((r) => r[k] ?? 0)) > 0.01);
    series.value = keys.slice(0, 4).map((key, n) => {
        const values = rows.map((r) => r[key]);
        // Opacity and the like run from 0; scale, brightness and rotation are drawn round their own range (with room), so a
        // 7% dip shows as a dip.
        const tight = ['scale', 'bright', 'rotate', 'x', 'y'].includes(key);
        const min = Math.min(...values);
        const max = Math.max(...values);
        const room = (max - min) * 0.15;
        const lo = tight ? min - room : Math.min(0, min);
        const hi = tight ? max + room : max;
        const span = hi - lo || 1;
        const points = values.map((v, i) => `${PAD + ((W - 2 * PAD) * i) / steps},${H - PAD - ((H - 2 * PAD) * (v - lo)) / span}`).join(' ');
        // Where 1 sits on this property's scale (full size, full opacity): drawn as a guide.
        const one = (key === 'scale' || key === 'opacity' || key === 'bright') && hi >= 1 && lo <= 1 ? H - PAD - ((H - 2 * PAD) * (1 - lo)) / span : null;

        return { key, label: LABELS[key], color: COLORS[n], points, one, peak: Math.round(hi * 100) / 100 };
    });
    box.innerHTML = '';
}

const xOf = (t) => PAD + ((W - 2 * PAD) * t) / (total.value || 1);

onMounted(() => nextTick(sample));
onBeforeUnmount(() => window.cancelAnimationFrame(frame));

watch(
    () => props.playing,
    (at) => {
        if (!at) return;
        window.cancelAnimationFrame(frame);
        const step = () => {
            const t = performance.now() - at;
            if (head.value) head.value.setAttribute('transform', `translate(${xOf(Math.min(t, total.value))},0)`);
            if (t < total.value) frame = window.requestAnimationFrame(step);
            else if (head.value) head.value.setAttribute('transform', 'translate(-10,0)');
        };
        step();
    },
);
</script>

<template>
    <div data-slot="motion-graph">
        <div ref="host" class="pointer-events-none invisible absolute -z-10" aria-hidden="true" />
        <svg :viewBox="`0 0 ${W} ${H + 14}`" class="w-full" role="img" :aria-label="`Graph of ${utility}`">
            <rect :x="PAD" :y="PAD" :width="W - 2 * PAD" :height="H - 2 * PAD" fill="none" stroke="var(--border)" />
            <line v-for="(t, i) in ticks" :key="i" :x1="xOf(t)" :x2="xOf(t)" :y1="H - PAD" :y2="H - PAD + 4" stroke="var(--muted-foreground)" />
            <g v-for="mark in marks" :key="mark.label">
                <line :x1="xOf(mark.at)" :x2="xOf(mark.at)" :y1="PAD" :y2="H - PAD" stroke="var(--muted-foreground)" stroke-dasharray="2 2" />
                <text :x="xOf(mark.at) + 3" :y="PAD + 9" font-size="8" fill="var(--muted-foreground)">{{ mark.label }}</text>
            </g>
            <template v-for="s in series" :key="s.key">
                <line v-if="s.one !== null" :x1="PAD" :x2="W - PAD" :y1="s.one" :y2="s.one" :stroke="s.color" stroke-opacity="0.35" stroke-dasharray="3 3" />
                <polyline :points="s.points" fill="none" :stroke="s.color" stroke-width="1.75" stroke-linejoin="round" />
            </template>
            <g ref="head" transform="translate(-10,0)"><line :y1="PAD" :y2="H - PAD" stroke="var(--foreground)" stroke-width="1.5" /></g>
            <text :x="PAD" :y="H + 11" font-size="8" fill="var(--muted-foreground)">0</text>
            <text :x="W - PAD" :y="H + 11" font-size="8" text-anchor="end" fill="var(--muted-foreground)">{{ Math.round(total) }}ms</text>
        </svg>
        <p class="mt-1 flex flex-wrap gap-x-3 text-[11px] text-muted-foreground">
            <span v-for="s in series" :key="s.key" class="inline-flex items-center gap-1"><i class="inline-block h-0.5 w-3" :style="{ background: s.color }" />{{ s.label }}</span>
        </p>
    </div>
</template>
