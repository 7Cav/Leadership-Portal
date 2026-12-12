import { onBeforeUnmount, ref, watch } from 'vue';

// The motion system's script side (resources/css/motion.css holds the tokens and the `animate-motion-*` utilities).
//
// `reduced`    true while the reader's OS asks for reduced motion, or the portal's html carries data-motion="off".
// `replay`     plays an `animate-motion-*` animation on an element again from the start, even mid-play (a second
//              press), and clears it when it ends so the next press can play it. Nothing plays with motion reduced.
// `stagger`    the style for item i of a list that animates in turn (`--motion-i`, capped at 20).
// `ripple`     a circle that grows from where the pointer pressed (`animate-motion-ripple`), inside `element`.
// `countTo`    runs a number from one value to another on the motion curve, calling `set` each frame.
// `onTurnsTrue` runs only when a condition changes from false to true while the page is open, never on load: a
//              celebration is for the press that finished the job, not for opening a page where it was done already.
const query = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
const reduced = ref(isReduced());

function isReduced() {
    if (typeof document !== 'undefined' && document.documentElement.dataset.motion === 'off') return true;

    return Boolean(query?.matches);
}

query?.addEventListener?.('change', () => (reduced.value = isReduced()));

export function replay(element, className) {
    if (!element || reduced.value) return;
    // Played as an inline animation, not by adding the class: Vue rewrites an element's class list whenever its bound
    // classes change (a choice turning chosen on the same press), which would wipe a class added here. The utility's
    // value is read from its theme variable, so `animate-motion-pop` and `var(--animate-motion-pop)` are the same.
    const name = className.replace(/^animate-/, '');
    element.style.animation = 'none';
    void element.offsetWidth;
    element.style.animation = `var(--animate-${name})`;
    const done = (event) => {
        if (event.target !== element) return;
        element.style.animation = '';
        element.removeEventListener('animationend', done);
    };
    element.addEventListener('animationend', done);
}

export function stagger(index) {
    return { '--motion-i': Math.min(index, 20) };
}

export function ripple(event, element = event.currentTarget) {
    if (!element || reduced.value) return;
    const box = element.getBoundingClientRect();
    const size = Math.hypot(box.width, box.height) * 2;
    const dot = document.createElement('span');
    dot.setAttribute('aria-hidden', 'true');
    dot.className = 'pointer-events-none absolute rounded-full bg-current animate-motion-ripple';
    Object.assign(dot.style, {
        width: `${size}px`,
        height: `${size}px`,
        left: `${(event.clientX ?? box.left + box.width / 2) - box.left - size / 2}px`,
        top: `${(event.clientY ?? box.top + box.height / 2) - box.top - size / 2}px`,
    });
    if (getComputedStyle(element).position === 'static') element.style.position = 'relative';
    element.style.overflow = 'hidden';
    element.appendChild(dot);
    dot.addEventListener('animationend', () => dot.remove());
}

// ease-out-soft as a function, for numbers driven from script.
const easeOut = (t) => 1 - Math.pow(1 - t, 3);

export function countTo(from, to, set, ms = 700) {
    if (reduced.value || from === to) {
        set(to);
        return () => {};
    }
    const start = performance.now();
    let frame = 0;
    const step = (now) => {
        const t = Math.min(1, (now - start) / ms);
        set(Math.round(from + (to - from) * easeOut(t)));
        if (t < 1) frame = window.requestAnimationFrame(step);
    };
    frame = window.requestAnimationFrame(step);

    return () => window.cancelAnimationFrame(frame);
}

export function useMotion() {
    const timers = new Set();
    onBeforeUnmount(() => timers.forEach((id) => window.clearTimeout(id)));

    // A flag that is true for `ms` after each `play()`: bind it to the class that runs a one-off animation.
    function moment(ms = 1600) {
        const playing = ref(false);
        let id = null;
        const play = () => {
            window.clearTimeout(id);
            playing.value = false;
            // A frame apart, so a replay restarts the CSS animation rather than continuing it.
            window.requestAnimationFrame(() => {
                playing.value = true;
                id = window.setTimeout(() => (playing.value = false), ms);
                timers.add(id);
            });
        };

        return { playing, play };
    }

    function onTurnsTrue(source, callback) {
        watch(source, (now, before) => {
            if (now && before === false) callback();
        });
    }

    return { reduced, replay, stagger, ripple, countTo, moment, onTurnsTrue };
}
