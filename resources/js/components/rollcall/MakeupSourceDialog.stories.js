import { onMounted, ref } from 'vue';
import MakeupSourceDialog from './MakeupSourceDialog.vue';
import { CONFIRMED_GRADUATION_POST } from '@/lib/makeups';

// "Make-up complete" on Sign and mark, with the long calendar names VCTS classes carry. The dialog has to fit them:
// no sideways scroll, and Cancel and Mark make-up complete always on screen.
const CHOICES = {
    game: 'Hell Let Loose Vietnam',
    kinds: [
        { kind: 'sp', label: "Another section's practice", allowed: true, reason: null },
        { kind: 'operation', label: 'Operation', allowed: true, reason: null },
        { kind: 'class', label: 'S7 class', allowed: true, reason: null },
        { kind: 'ftx', label: 'FTX', allowed: true, reason: null },
        { kind: 'event', label: 'Other official event', allowed: true, reason: null },
        { kind: 'server_hour', label: 'Server hour with a leader present', allowed: true, reason: null },
    ],
    practices: [{ sectionId: 21, designation: '1/2/B/2-7' }],
    events: [
        { id: 2, name: 'VCTS | Instructor-only Demo | Basic Leadership Course [BLC] | 1st Battalion Training Cadre', start: '2026-12-15T21:00:00Z', url: null, kind: 'class' },
        { id: 3, name: 'VCTS | Basic Rifleman Course [BRC] | Hell Let Loose Vietnam | Open to all recruits and troopers', start: '2026-12-16T01:00:00Z', url: null, kind: 'class' },
        { id: 4, name: 'Basic Rifleman', start: '2026-12-17T01:00:00Z', url: null, kind: 'class' },
    ],
};

const open = (preset) => ({
    render: () => ({
        components: { MakeupSourceDialog },
        // Opened after mount, as on the page, so the dialog starts from the preset.
        setup: () => {
            const isOpen = ref(false);
            onMounted(() => (isOpen.value = true));
            return { isOpen, choices: CHOICES, trooper: { id: 9 }, preset };
        },
        template: `<MakeupSourceDialog v-model:open="isOpen" :trooper="trooper" name="Lippincott.J" :choices="choices" :preset="preset" />`,
    }),
});

export default {
    title: 'Roll call/Make-up complete',
    component: MakeupSourceDialog,
};

export const Empty = { name: 'Nothing picked', ...open(null) };

export const LongClassName = {
    name: 'S7 class, graduation post',
    ...open({ kind: 'class', event_id: 2, confirmed: CONFIRMED_GRADUATION_POST }),
};
