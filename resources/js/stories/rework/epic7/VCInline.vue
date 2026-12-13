<script setup>
import { computed } from 'vue';
import { PhWarning, PhX } from '@phosphor-icons/vue';
import FButton from '../foundation/FButton.vue';
import { floating, input } from '../foundation/foundation.js';
import RollcallPicked from '../epic3/VPicked.vue';
import { capture, down, troopersDown, unmatched } from './data.js';

// Epic 7, the picked roll call capture from variant C "Inline" (the identities page is variant A's). On the picked
// roll call (Epic 3) the server is one status line above
// the rows, and a trooper with no identity for the section's game gets a warning icon beside their name: it opens a
// popup to link one, offering the players the server saw who match nobody (the suggested one first) or a typed ID.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['capture', 'unmatched-link', 'telemetry-down', 'not-configured'].includes(value) },
});

const linking = computed(() => props.screen === 'unmatched-link');
const tail = (id) => (id.length > 12 ? `…${id.slice(-6)}` : id);
const live = computed(() => props.screen === 'capture' || linking.value);
// Roll call troopers with no identity for the section's game (Epic 3 ids): PVT N. Ferreira.
const unlinked = [9];
</script>

<template>
    <!-- On the picked roll call (Epic 3) -->
    <RollcallPicked screen="mark" :rows-override="live ? null : troopersDown" :intro="live ? 'Signings come from the thread and SP from the server. Change any that are wrong.' : 'Signings come from the thread. Choose every SP mark by hand this week.'">
        <template #capture>
            <!-- One short line: what was read and how much of it matched. The source, window and time are in the tooltip. -->
            <p class="mt-4 flex items-center gap-2 text-compact" :title="live ? `${capture.source} · ${capture.window} · read ${capture.capturedAt}` : undefined">
                <span class="size-2 rounded-full" :class="live ? 'bg-success' : screen === 'telemetry-down' ? 'bg-warning' : 'bg-muted-foreground/50'" aria-hidden="true" />
                <template v-if="live">Read from {{ capture.server }}<span class="text-muted-foreground">· {{ capture.matched }} of {{ capture.seen }} players matched</span></template>
                <template v-else-if="screen === 'telemetry-down'">The server could not be read<span class="text-muted-foreground">· next try {{ down.next }}</span><a href="#" class="underline underline-offset-2">Try now</a></template>
                <template v-else>No server set up for this section<a href="#" class="text-muted-foreground underline underline-offset-2">Games and servers</a></template>
            </p>
        </template>

        <!-- A trooper the server cannot see: no identity for the section's game. The icon opens the link popup. -->
        <template #after-name="{ trooper }">
            <span v-if="unlinked.includes(trooper.id)" class="relative inline-flex font-normal">
                <button
                    type="button"
                    class="grid size-6 place-items-center rounded-md text-warning hover:bg-warning/10"
                    :class="linking ? 'bg-warning/10 outline-2 outline-warning/60' : ''"
                    :aria-label="`${trooper.rank} ${trooper.name} has no Hell Let Loose identity: link one`"
                    :aria-expanded="linking"
                    :title="live ? 'No HLL identity: the server cannot see him. Click to link one.' : 'No HLL identity yet. Click to link one.'"
                >
                    <PhWarning class="size-4" weight="fill" aria-hidden="true" />
                </button>

                <form v-if="linking" :class="[floating, 'absolute top-full left-0 z-30 mt-1.5 w-[400px] p-4 text-left']" role="dialog" :aria-label="`Link a Hell Let Loose identity for ${trooper.rank} ${trooper.name}`" @submit.prevent>
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold">{{ trooper.rank }} {{ trooper.name }} has no HLL identity</p>
                            <p class="text-caption text-muted-foreground">So the server cannot see him. Link one and this practice fills in.</p>
                        </div>
                        <button type="button" class="grid size-6 shrink-0 place-items-center rounded hover:bg-muted" aria-label="Close"><PhX class="size-3.5" aria-hidden="true" /></button>
                    </div>

                    <fieldset class="mt-3">
                        <legend class="mb-1.5 text-caption font-semibold text-muted-foreground">On the server in the window, matching nobody</legend>
                        <label v-for="(player, index) in unmatched" :key="player.id" class="flex cursor-pointer items-start gap-2.5 rounded-md px-2 py-1.5 hover:bg-muted has-[:checked]:bg-muted">
                            <input type="radio" name="player" class="mt-1 size-4" :checked="index === 0" />
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center justify-between gap-2"><span class="font-medium">{{ player.name }}</span><span class="text-caption tabular-nums text-muted-foreground">{{ player.seen }}</span></span>
                                <span class="block font-mono text-caption text-muted-foreground">{{ tail(player.id) }} · {{ player.kind }}</span>
                                <span v-if="player.suggest" class="block text-caption text-muted-foreground">Suggested: {{ player.suggest.why }}</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2.5 rounded-md px-2 py-1.5 hover:bg-muted"><input type="radio" name="player" class="size-4" /><span>Type an ID instead</span></label>
                    </fieldset>

                    <div class="mt-3 flex items-center justify-between gap-2 border-t border-border pt-3">
                        <span class="text-caption text-muted-foreground">Marks him Attended as auto</span>
                        <span class="flex gap-2"><FButton size="sm" variant="ghost">Cancel</FButton><FButton size="sm" variant="primary">Link Hawk_77</FButton></span>
                    </div>
                </form>
            </span>
        </template>
        <template #after>
            <p v-if="live" class="mt-2 text-caption text-muted-foreground"><PhWarning class="mr-1 inline size-3.5 text-warning" weight="fill" aria-hidden="true" />No game identity, so the server cannot see them: click the icon to link one. <a href="#" class="underline underline-offset-2">Players who are not ours</a></p>
            <span v-else />
        </template>
    </RollcallPicked>
</template>
