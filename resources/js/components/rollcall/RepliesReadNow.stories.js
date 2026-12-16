import RepliesReadNow from './RepliesReadNow.vue';

// "Read replies now" under the Sign and mark intro, as a leader sees it and as an Admin with the test signer set.
const TROOPERS = [
    { id: 1, name: 'PFC Alpha.A' },
    { id: 2, name: 'SPC Bravo.B' },
    { id: 3, name: 'CPL Charlie.C' },
];

const inHeader = (replies) => ({
    render: () => ({
        components: { RepliesReadNow },
        setup: () => ({ replies, TROOPERS }),
        template: `
            <div class="max-w-[960px] p-6 text-compact">
                <h2 class="text-heading font-semibold">2 troopers still need a choice</h2>
                <p class="mt-1 max-w-[70ch] text-muted-foreground">Signings come from the thread and SP from the server. Change any that are wrong.</p>
                <RepliesReadNow class="mt-2" :section-id="7" week="2026-10-03" :replies="replies" :troopers="TROOPERS" />
            </div>`,
    }),
});

export default {
    title: 'Roll call/Read replies now',
    component: RepliesReadNow,
};

export const Leader = {
    name: 'Leader',
    ...inHeader({ canRead: true, canTestSign: false, testSigner: null }),
};
export const AdminOff = {
    name: 'Admin · test signer off',
    ...inHeader({ canRead: true, canTestSign: true, testSigner: null }),
};
export const AdminOn = {
    name: 'Admin · test signer set',
    ...inHeader({
        canRead: true,
        canTestSign: true,
        testSigner: {
            trooperId: 2,
            until: '2026-12-13T09:30:00+00:00',
            mine: true,
        },
    }),
};
export const DemoMode = {
    name: 'Leader · demo mode on',
    ...inHeader({ canRead: true, autoRead: true, canTestSign: true, testSigner: { trooperId: 2, until: '2026-12-13T09:30:00+00:00', mine: true } }),
};
