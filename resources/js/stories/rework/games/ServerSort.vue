<script setup>
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { panel, select } from '../foundation/foundation.js';
import { gameName, INTERFACES, servers } from './data.js';

// The fetched servers sorted by what needs doing (variant B, also the picked Servers tab): first what needs a decision
// (a new server to give a game, one no longer listed), then what is read for attendance, then the public servers that
// are known but never read.
const decide = servers.filter((server) => server.changed || server.missing);
const read = servers.filter((server) => server.selected && server.type === 'training');
const known = servers.filter((server) => server.selected && server.type === 'public');
</script>

<template>
    <div class="max-w-[860px] space-y-8">
        <section aria-labelledby="b-decide">
            <h2 id="b-decide" class="mb-2 text-section font-semibold">Needs a decision <span class="font-normal text-muted-foreground">{{ decide.length }}</span></h2>
            <ul :class="[panel, 'divide-y divide-border']">
                <li v-for="server in decide" :key="server.id" class="px-5 py-3.5">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="flex items-center gap-2 font-semibold">{{ server.name }}<FBadge v-if="server.isNew" tone="info">New</FBadge><FBadge v-if="server.missing" tone="warn">No longer listed</FBadge></p>
                            <p class="text-caption text-muted-foreground">{{ INTERFACES[server.interface].label }} · <span class="font-mono">{{ server.externalId }}</span></p>
                        </div>
                    </div>
                    <div v-if="server.isNew" class="mt-3 flex flex-wrap items-end gap-3">
                        <label class="block w-[200px]"><span class="mb-1 block text-caption font-semibold">Game</span><select :class="select"><option>{{ gameName(server.game) }}</option></select></label>
                        <label class="block w-[140px]"><span class="mb-1 block text-caption font-semibold">Type</span><select :class="select"><option>Training</option></select></label>
                        <FButton variant="primary">Save as Squad training server</FButton>
                        <FButton variant="ghost">Ignore</FButton>
                    </div>
                    <p v-else class="mt-2 flex items-center gap-3 text-compact"><span class="text-muted-foreground">BattleMetrics stopped listing it. It was not selected, so nothing was read from it.</span><a href="#" class="underline underline-offset-2">Forget it</a></p>
                </li>
            </ul>
        </section>

        <section aria-labelledby="b-read-list">
            <h2 id="b-read-list" class="mb-2 text-section font-semibold">Read for attendance <span class="font-normal text-muted-foreground">{{ read.length }}</span></h2>
            <ul :class="[panel, 'divide-y divide-border']">
                <li v-for="server in read" :key="server.id" class="grid grid-cols-[minmax(0,1fr)_160px_200px_auto] items-center gap-3 px-5 py-2.5">
                    <span><span class="block font-medium">{{ server.name }}</span><span class="block text-caption text-muted-foreground">{{ INTERFACES[server.interface].label }}</span></span>
                    <span>{{ gameName(server.game) }}</span>
                    <span class="text-compact text-muted-foreground">{{ server.fallback ? 'Falls back to BattleMetrics' : '' }}</span>
                    <a href="#" class="text-compact underline underline-offset-2">Change</a>
                </li>
            </ul>
        </section>

        <section aria-labelledby="b-known">
            <h2 id="b-known" class="mb-1 text-section font-semibold">Known, never read <span class="font-normal text-muted-foreground">{{ known.length }}</span></h2>
            <p class="mb-2 text-compact text-muted-foreground">Public servers: kept so they can be told apart from ours, never read.</p>
            <ul :class="[panel, 'divide-y divide-border']">
                <li v-for="server in known" :key="server.id" class="flex items-center justify-between px-5 py-2.5"><span>{{ server.name }} <span class="text-caption text-muted-foreground">· {{ gameName(server.game) }}, public</span></span><a href="#" class="text-compact underline underline-offset-2">Change</a></li>
            </ul>
        </section>
    </div>
</template>
