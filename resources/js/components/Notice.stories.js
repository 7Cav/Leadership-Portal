import { PhLock } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import Notice from './Notice.vue';
import NoticeStack from './NoticeStack.vue';

const tones = ['critical', 'warning', 'info', 'success'];

export default {
    title: 'Patterns/Notice',
    component: Notice,
    argTypes: { tone: { control: 'select', options: tones } },
    args: { tone: 'warning', title: 'Roster · last sync failed' },
};

export const Playground = {
    render: (args) => ({
        components: { Notice, Button },
        setup: () => ({ args }),
        template: `
            <Notice v-bind="args">
                The Cav roster could not be read at 06:00Z. Placements may be a day old.
                <template #action><Button variant="secondary" size="sm">Sync now</Button></template>
            </Notice>`,
    }),
};

// critical blocks the week or is late, warning breaks something until fixed, info and success only tell.
export const Tones = {
    render: () => ({
        components: { Notice },
        setup: () => ({
            tones,
            words: {
                critical: ['This section has no practice slot set', 'Without a slot, its practices are not captured automatically.'],
                warning: ['LOA stale', 'The LOA thread was last read 3 days ago.'],
                info: ['Changelog outdated', 'A new version is live with no entry for it.'],
                success: ['Report sent', 'It is frozen as sent and shows in the history.'],
            },
        }),
        template: `
            <div class="space-y-3">
                <Notice v-for="tone in tones" :key="tone" :tone="tone" :title="words[tone][0]">{{ words[tone][1] }}</Notice>
            </div>`,
    }),
};

// The plain states (departed, on LOA) drop the tint; a heads-up warning keeps the yellow glyph; a one-line message has no title.
export const Variations = {
    render: () => ({
        components: { Notice },
        setup: () => ({ PhLock }),
        template: `
            <div class="space-y-3">
                <Notice quiet :icon="PhLock" title="On LOA this week">LOA weeks are left out of RC and SP, and never count as a miss.</Notice>
                <Notice tone="warning" mild title="Clocks changed on 2 Nov">Practice at 20:00Z is now 21:00 in New York.</Notice>
                <Notice tone="warning">This trooper's roster data is 2 days old.</Notice>
            </div>`,
    }),
};

// A page shows one notice: four fold into the most urgent and "3 more".
export const FourFoldedIntoOne = {
    render: () => ({
        components: { Notice, NoticeStack },
        template: `
            <NoticeStack>
                <Notice tone="info" title="Changelog outdated">A new version is live with no entry for it.</Notice>
                <Notice tone="warning" title="2 troopers have no Hell Let Loose identity">Their attendance is not read from the server.</Notice>
                <Notice tone="critical" title="This section has no practice slot set">Without a slot, its practices are not captured automatically.</Notice>
                <Notice tone="warning" title="LOA stale">The LOA thread was last read 3 days ago.</Notice>
            </NoticeStack>`,
    }),
};
