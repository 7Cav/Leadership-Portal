<script setup>
import { computed } from 'vue';
import { PhArrowRight, PhArrowsClockwise, PhCheck, PhCircle, PhPlugsConnected, PhPlus, PhWarningCircle } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import ServerSort from './ServerSort.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel, select } from '../foundation/foundation.js';
import { connections, down, editing, fetched, firstRun, gameName, games, INTERFACES, READING, servers, toCheck } from './data.js';

// Games and servers, variant B "Guided": every game is a card that reads as its setup, a short checklist from player
// IDs to a training server, so what is missing says itself. Editing is its own page in plain sections. Fetched servers
// are sorted into what needs a decision, what is read and what is only known. A fresh portal is three numbered steps.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['games', 'game-edit', 'servers', 'feed-down', 'first-run'].includes(value) },
});

const failing = computed(() => props.screen === 'feed-down');

// The checklist for one game: each step done, missing, or not needed.
function steps(game) {
    const reads = !['none', 'impossible'].includes(game.interface);
    const training = (connections[game.slug] ?? []).filter((item) => item.type === 'training');
    const list = [
        { label: 'Player IDs', value: game.idKinds.join(', '), done: true },
        { label: 'Calendar tags', value: game.eventTags.length ? game.eventTags.join(', ') : 'None: its events are not listed on roll calls', done: game.eventTags.length > 0, optional: true },
        { label: 'Read by', value: INTERFACES[game.interface].label, done: reads, skip: game.interface === 'impossible' },
    ];
    if (reads) list.push({ label: 'Training server', value: training.length ? training.map((item) => item.server).join(', ') : 'None selected yet', done: training.length > 0, action: training.length ? null : 'Pick one' });

    return list;
}

const live = games.filter((game) => !game.retired);
const retired = games.filter((game) => game.retired);

</script>

<template>
    <!-- Overview: a card per game -->
    <AppShell v-if="screen === 'games' || screen === 'feed-down'" active="games" :crumbs="['Administration', 'Games and servers']" title="Games and servers">
        <template #description>{{ live.length }} games in play. Attendance is read for {{ live.filter((game) => game.reading === 'ok').length }} of them.</template>
        <template #actions><FButton><PhArrowsClockwise class="size-4" aria-hidden="true" />Servers</FButton><FButton variant="primary"><PhPlus class="size-4" aria-hidden="true" />Add a game</FButton></template>

        <div class="max-w-[860px] space-y-4">
            <article v-for="game in live" :key="game.id" :class="[panel, failing && game.slug === down.game ? 'border-destructive/50' : '']" :aria-labelledby="`b-${game.slug}`">
                <header class="flex items-start justify-between gap-4 px-5 pt-4">
                    <div>
                        <h2 :id="`b-${game.slug}`" class="flex items-center gap-2 text-[16px] font-semibold">{{ game.name }}<span class="font-mono text-[11px] text-muted-foreground">{{ game.abbreviation }}</span></h2>
                        <p class="text-[13px] text-muted-foreground">{{ game.identities }} identities linked · {{ game.sections }} sections play it</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <FBadge v-if="failing && game.slug === down.game" tone="bad">Failing</FBadge>
                        <FBadge v-else :tone="READING[game.reading].tone">{{ READING[game.reading].label }}</FBadge>
                        <FButton size="sm" variant="ghost">Edit</FButton>
                    </div>
                </header>

                <!-- The feed is down: what broke, what it means, what to do -->
                <div v-if="failing && game.slug === down.game" class="mx-5 mt-3 rounded-md border border-destructive/30 bg-destructive/5 px-4 py-3">
                    <p class="font-semibold">CRCON has not answered since {{ down.since }}</p>
                    <p class="text-foreground/80">{{ down.reason }} {{ down.affected }}</p>
                    <ul class="mt-2 space-y-0.5 text-[13px]">
                        <li v-for="outcome in down.test" :key="`${outcome.server}-${outcome.interface}`" class="flex items-center gap-2">
                            <PhCheck v-if="outcome.ok" class="size-3.5 text-success" weight="bold" aria-hidden="true" />
                            <PhWarningCircle v-else class="size-3.5 text-destructive" weight="fill" aria-hidden="true" />
                            {{ outcome.server }} on {{ INTERFACES[outcome.interface].label }}: <span class="text-muted-foreground">{{ outcome.ok ? 'answered' : outcome.reason }}</span>
                        </li>
                    </ul>
                    <p class="mt-2 flex items-center gap-3 text-[13px]"><FButton size="sm"><PhPlugsConnected class="size-4" aria-hidden="true" />Test again</FButton><span class="text-muted-foreground">Tested {{ down.testedAt }}. Replace <span class="font-mono">CRCON_API_KEY</span> in env, then test.</span></p>
                </div>

                <ol class="mt-3 border-t border-border">
                    <li v-for="step in steps(game)" :key="step.label" class="grid grid-cols-[20px_140px_minmax(0,1fr)_auto] items-center gap-3 border-b border-border px-5 py-2 last:border-b-0">
                        <PhCheck v-if="step.done" class="size-4 text-success" weight="bold" aria-label="Done" />
                        <PhCircle v-else-if="step.skip || step.optional" class="size-4 text-muted-foreground/60" aria-label="Not needed" />
                        <PhWarningCircle v-else class="size-4 text-warning" weight="fill" aria-label="Missing" />
                        <span class="text-muted-foreground">{{ step.label }}</span>
                        <span :class="step.done ? '' : 'text-muted-foreground'">{{ step.value }}</span>
                        <a v-if="step.action" href="#" class="flex items-center gap-1 font-medium underline underline-offset-2">{{ step.action }}<PhArrowRight class="size-3.5" aria-hidden="true" /></a>
                        <span v-else />
                    </li>
                </ol>
                <p v-if="game.pendingAccountLinks" class="flex items-center justify-between gap-3 border-t border-border px-5 py-2.5 text-[13px]">
                    <span class="text-muted-foreground">{{ game.pendingAccountLinks }} troopers already have a Steam or Epic ID on another game.</span>
                    <FButton size="sm">Link them for {{ game.name }}</FButton>
                </p>
            </article>

            <p class="text-[13px] text-muted-foreground">Retired: <span v-for="game in retired" :key="game.id">{{ game.name }} ({{ game.identities }} identities kept) <a href="#" class="underline underline-offset-2">Bring back</a></span></p>

            <section v-if="!failing" :class="[panel, 'px-5 py-4']" aria-labelledby="b-check">
                <h2 id="b-check" class="font-semibold">{{ toCheck.length }} saved identities break their game's rules</h2>
                <p class="text-[13px] text-muted-foreground">Saved before the checks existed, and left as they are. Fix them on Game identities.</p>
                <ul class="mt-2 space-y-1">
                    <li v-for="row in toCheck" :key="row.id" class="text-[13px]">{{ row.trooper }}, {{ row.game }}: <span class="text-muted-foreground">{{ row.problems.join('; ').toLowerCase() }}</span> <span class="font-mono text-[12px]">{{ row.platformId }}</span></li>
                </ul>
            </section>
        </div>
    </AppShell>

    <!-- Editing a game: its own page -->
    <AppShell v-else-if="screen === 'game-edit'" active="games" :crumbs="['Administration', 'Games and servers', editing.name]" :title="`Edit ${editing.name}`" :description="`Used by ${editing.identities} identities and ${editing.sections} sections, so it can be retired but not deleted.`">
        <form class="max-w-[640px] space-y-8" @submit.prevent>
            <section aria-labelledby="b-name" class="space-y-3">
                <h2 id="b-name" class="text-[16px] font-semibold">Name</h2>
                <div class="grid grid-cols-[minmax(0,1fr)_120px] gap-3">
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Name</span><input :class="input" :value="editing.name" /></label>
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Short name</span><input :class="[input, 'font-mono uppercase']" :value="editing.abbreviation" /></label>
                </div>
            </section>
            <section aria-labelledby="b-ids" class="space-y-2">
                <h2 id="b-ids" class="text-[16px] font-semibold">Player IDs</h2>
                <p class="text-[13px] text-muted-foreground">With more than one kind, leaders pick the kind first. The first is the default.</p>
                <ul class="space-y-1.5">
                    <li v-for="(kind, index) in editing.idKinds" :key="kind" class="flex items-center gap-3">
                        <input :class="[input, 'max-w-[280px]']" :value="kind" :aria-label="`Kind ${index + 1}`" />
                        <span class="text-[12px] text-muted-foreground">{{ index === 0 ? 'Default · ' : '' }}{{ editing.checkedKinds.includes(kind) ? 'shape checked' : 'not checked' }}</span>
                        <a v-if="index" href="#" class="ml-auto text-[13px] underline underline-offset-2">Remove</a>
                    </li>
                </ul>
                <FButton size="sm" variant="link">Add a kind</FButton>
            </section>
            <section aria-labelledby="b-read" class="space-y-2">
                <h2 id="b-read" class="text-[16px] font-semibold">Attendance</h2>
                <fieldset class="grid grid-cols-2 gap-2">
                    <legend class="sr-only">Read by</legend>
                    <label v-for="(item, key) in INTERFACES" :key="key" class="flex cursor-pointer items-start gap-2.5 rounded-md border border-border px-3 py-2.5 has-[:checked]:border-primary has-[:checked]:bg-primary/8">
                        <input type="radio" name="b-interface" class="mt-0.5 size-4" :checked="key === editing.interface" />
                        <span><span class="block font-medium">{{ item.label }}</span><span class="block text-[12px] text-muted-foreground">{{ { crcon: 'Read from a Hell Let Loose CRCON', battlemetrics: 'Read from BattleMetrics', none: 'Marked by hand until set up', impossible: 'Always by hand, shown as self-reported' }[key] }}</span></span>
                    </label>
                </fieldset>
            </section>
            <section aria-labelledby="b-tags" class="space-y-2">
                <h2 id="b-tags" class="text-[16px] font-semibold">Calendar tags</h2>
                <p class="text-[13px] text-muted-foreground">Text in a 7Cav calendar event's title that marks it as this game's. Sections that play it list those events on the roll call.</p>
                <input :class="[input, 'max-w-[420px]']" :value="editing.eventTags.join(', ')" />
            </section>
            <div class="flex items-center gap-2 border-t border-border pt-5"><FButton variant="primary">Save changes</FButton><FButton variant="ghost">Cancel</FButton><FButton variant="ghost" class="ml-auto">Retire this game</FButton></div>
        </form>
    </AppShell>

    <!-- Servers: sorted by what needs doing -->
    <AppShell v-else-if="screen === 'servers'" active="games" :crumbs="['Administration', 'Games and servers', 'Servers']" title="Servers">
        <template #description>Fetched {{ fetched.at }}. Only a training server you select is read for attendance.</template>
        <template #actions><FButton><PhArrowsClockwise class="size-4" aria-hidden="true" />Fetch again</FButton></template>

        <ServerSort />
    </AppShell>

    <!-- A fresh portal -->
    <AppShell v-else active="games" :crumbs="['Administration', 'Games and servers']" title="Games and servers" description="Three steps before attendance can be read from a server.">
        <ol class="max-w-[720px] space-y-3">
            <li :class="[panel, 'flex gap-4 border-primary px-5 py-4']">
                <span class="grid size-7 shrink-0 place-items-center rounded-full bg-primary text-[13px] font-semibold text-primary-foreground">1</span>
                <div class="flex-1">
                    <p class="font-semibold">Add the games the regiment plays</p>
                    <p class="text-[13px] text-muted-foreground">Troopers link one identity per game. Nothing else works until a game is here.</p>
                    <FButton variant="primary" class="mt-3"><PhPlus class="size-4" aria-hidden="true" />Add a game</FButton>
                </div>
            </li>
            <li :class="[panel, 'flex gap-4 px-5 py-4']">
                <span class="grid size-7 shrink-0 place-items-center rounded-full border border-border text-[13px] font-semibold text-muted-foreground">2</span>
                <div class="flex-1">
                    <p class="font-semibold">Set the server keys</p>
                    <p class="text-[13px] text-muted-foreground">They live in env, not on this page.</p>
                    <ul class="mt-2 space-y-0.5 text-[13px]">
                        <li v-for="key in firstRun.credentials" :key="key.interface" class="flex items-center gap-2">
                            <PhCheck v-if="key.set" class="size-3.5 text-success" weight="bold" aria-hidden="true" /><PhWarningCircle v-else class="size-3.5 text-warning" weight="fill" aria-hidden="true" />
                            {{ INTERFACES[key.interface].label }}: {{ key.set ? 'set' : 'not set' }}<span v-if="!key.set" class="font-mono text-[12px] text-muted-foreground">BATTLEMETRICS_TOKEN</span>
                        </li>
                    </ul>
                </div>
            </li>
            <li :class="[panel, 'flex gap-4 px-5 py-4 text-muted-foreground']">
                <span class="grid size-7 shrink-0 place-items-center rounded-full border border-border text-[13px] font-semibold">3</span>
                <div class="flex-1">
                    <p class="font-semibold">Fetch the servers and pick the training ones</p>
                    <p class="text-[13px]">Once a game is added. Only a training server you pick is read.</p>
                </div>
            </li>
        </ol>
    </AppShell>
</template>
