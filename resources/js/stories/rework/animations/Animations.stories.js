import Animations from './Animations.vue';

// UI rework: animation variants for the roll call's moments, to pick one per moment before any goes live (11 December
// 2026). Each story is the real Sign and mark list; press the buttons yourself or use Replay. With motion reduced
// (the OS setting), every variant shows its end state with no movement.
const variant = (moment, key, hint) => ({
    render: () => ({
        components: { Animations },
        setup: () => ({ moment, v: key, hint }),
        template: '<Animations :moment="moment" :variant="v"><template #hint>{{ hint }}</template></Animations>',
    }),
});

const MARK = 'Press Attended at SP on any trooper.';
const ALL = 'Press Attended at SP for PV2 S. Haines, the last trooper not on leave.';
const DONE = 'Press Attended at SP for PV2 S. Haines: every trooper then has both choices and Next opens.';
const CLOSE = 'Press Close and send report.';

export default {
    title: 'Rework/Animations/Roll call',
    parameters: {
        layout: 'fullscreen',
        docs: {
            description: {
                component:
                    'Animation variants for the roll call, one moment per group: one trooper marked Attended, everyone attended, every choice made, and the roll call closed. Pick one per moment (or none).',
            },
        },
    },
};

export const MarkA = { name: 'Mark Attended · A Pop (the v1 roll call, gone since 10.12) (picked)', ...variant('mark', 'a', MARK) };
export const MarkB = { name: 'Mark Attended · B Fill sweep', ...variant('mark', 'b', MARK) };
export const MarkC = { name: 'Mark Attended · C Row glow', ...variant('mark', 'c', MARK) };
export const MarkD = { name: 'Mark Attended · D None (live today)', ...variant('mark', 'd', MARK) };

export const AllA = { name: 'Everyone attended · A Wave (live today, hidden in the fold)', ...variant('all', 'a', ALL) };
export const AllB = { name: 'Everyone attended · B Sweep', ...variant('all', 'b', ALL) };
export const AllC = { name: 'Everyone attended · C Spark badge and glint (picked)', ...variant('all', 'c', ALL) };
export const AllD = { name: 'Everyone attended · D Sparks', ...variant('all', 'd', ALL) };
export const AllE = { name: 'Everyone attended · E Wave, fixed', ...variant('all', 'e', ALL) };

export const DoneA = { name: 'Every choice made · A Next pulses, Ready to close rises (picked)', ...variant('done', 'a', DONE) };
export const DoneB = { name: 'Every choice made · B Check and Ready', ...variant('done', 'b', DONE) };
export const DoneC = { name: 'Every choice made · C None (live today)', ...variant('done', 'c', DONE) };

export const CloseA = { name: 'Closed · A Stamp', ...variant('close', 'a', CLOSE) };
export const CloseB = { name: 'Closed · B Ring and count', ...variant('close', 'b', CLOSE) };
export const CloseC = { name: 'Closed · C Settle and seal', ...variant('close', 'c', CLOSE) };
