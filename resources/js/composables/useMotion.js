import { onBeforeUnmount, ref, watch } from 'vue';

// The motion system's script side (resources/css/motion.css holds the tokens and the `animate-motion-*` utilities).
//
// `reduced`    true while the reader's OS asks for reduced motion, or the portal's html carries data-motion="off".
// `replay`     plays an `animate-motion-*` class on an element again from the start, even mid-play (a second press),
//              and takes it off when it ends so the next press can play it.
// `stagger`    the style for item i of a list that animates in turn (`--motion-i`, capped at 20).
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
    if (!element) return;
    element.classList.remove(className);
    void element.offsetWidth;
    element.classList.add(className);
    const done = (event) => {
        if (event.target !== element) return;
        element.classList.remove(className);
        element.removeEventListener('animationend', done);
    };
    element.addEventListener('animationend', done);
}

export function stagger(index) {
    return { '--motion-i': Math.min(index, 20) };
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

    return { reduced, replay, stagger, moment, onTurnsTrue };
}
