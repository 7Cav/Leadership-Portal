<script setup>
import { PhCheck, PhPlus, PhWarningCircle } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import { panel } from '../foundation/foundation.js';
import { firstRun, INTERFACES } from './data.js';

// Games and servers, the picked first run from variant B "Guided": a fresh portal is three numbered steps. The rest
// of the page is variant A's, with B's sorted server lists (ServerSort) as its Servers tab.
</script>

<template>
    <!-- A fresh portal -->
    <AppShell active="games" :crumbs="['Administration', 'Games and servers']" title="Games and servers" description="Three steps before attendance can be read from a server.">
        <ol class="max-w-[720px] space-y-3">
            <li :class="[panel, 'flex gap-4 border-primary px-5 py-4']">
                <span class="grid size-7 shrink-0 place-items-center rounded-full bg-primary text-compact font-semibold text-primary-foreground">1</span>
                <div class="flex-1">
                    <p class="font-semibold">Add the games the regiment plays</p>
                    <p class="text-compact text-muted-foreground">Troopers link one identity per game. Nothing else works until a game is here.</p>
                    <FButton variant="primary" class="mt-3"><PhPlus class="size-4" aria-hidden="true" />Add a game</FButton>
                </div>
            </li>
            <li :class="[panel, 'flex gap-4 px-5 py-4']">
                <span class="grid size-7 shrink-0 place-items-center rounded-full border border-border text-compact font-semibold text-muted-foreground">2</span>
                <div class="flex-1">
                    <p class="font-semibold">Set the server keys</p>
                    <p class="text-compact text-muted-foreground">They live in env, not on this page.</p>
                    <ul class="mt-2 space-y-0.5 text-compact">
                        <li v-for="key in firstRun.credentials" :key="key.interface" class="flex items-center gap-2">
                            <PhCheck v-if="key.set" class="size-3.5 text-success" weight="bold" aria-hidden="true" /><PhWarningCircle v-else class="size-3.5 text-warning" weight="fill" aria-hidden="true" />
                            {{ INTERFACES[key.interface].label }}: {{ key.set ? 'set' : 'not set' }}<span v-if="!key.set" class="font-mono text-caption text-muted-foreground">BATTLEMETRICS_TOKEN</span>
                        </li>
                    </ul>
                </div>
            </li>
            <li :class="[panel, 'flex gap-4 px-5 py-4 text-muted-foreground']">
                <span class="grid size-7 shrink-0 place-items-center rounded-full border border-border text-compact font-semibold">3</span>
                <div class="flex-1">
                    <p class="font-semibold">Fetch the servers and pick the training ones</p>
                    <p class="text-compact">Once a game is added. Only a training server you pick is read.</p>
                </div>
            </li>
        </ol>
    </AppShell>
</template>
