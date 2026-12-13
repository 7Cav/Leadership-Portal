<script setup>
import { computed } from 'vue';
import { PhArrowRight, PhCaretDown, PhCopy, PhDownloadSimple, PhFunnel, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import { table } from '../foundation/foundation.js';
import { audit } from './data.js';

// Audit log, built as recommended: a slim filter bar (who, what, which unit, when) and the entries by day, each one line
// that reads as a sentence: who did what to what, and why. The rest (the changes field by field, the target's type and
// ID, the page it was done on, the content digest) opens in a flyout, so the list stays quiet.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['list', 'entry', 'empty'].includes(value) },
});

const open = computed(() => props.screen === 'entry');
const empty = computed(() => props.screen === 'empty');
const chip = 'inline-flex h-8 items-center gap-1.5 rounded-md border border-input bg-card px-2.5 text-compact hover:bg-muted';
</script>

<template>
    <AppShell active="audit" :crumbs="['Administration', 'Audit log']" title="Audit log" description="Every change made in the portal: who, what, to what, and why." :aside-width="open ? 420 : 0">
        <template #actions><FButton><PhDownloadSimple class="size-4" aria-hidden="true" />Export CSV</FButton></template>

        <!-- Filters: one bar; target type and ID live under More -->
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <button type="button" :class="chip">User: <span class="font-medium">{{ empty ? 'SSG O. Brandt' : audit.filters.user }}</span><PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" /></button>
            <button type="button" :class="chip">Action: <span class="font-medium">{{ empty ? 'Moved a unit' : audit.filters.action }}</span><PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" /></button>
            <button type="button" :class="chip">Unit: <span class="font-medium">{{ audit.filters.unit }}</span><PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" /></button>
            <button type="button" :class="chip">{{ audit.filters.from }} – {{ audit.filters.to }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" /></button>
            <button type="button" :class="[chip, 'text-muted-foreground']"><PhFunnel class="size-3.5" aria-hidden="true" />More</button>
            <a v-if="empty" href="#" class="ml-1 text-compact underline underline-offset-2">Clear filters</a>
            <span class="ml-auto text-compact text-muted-foreground">{{ empty ? 'No entries' : `${audit.total.toLocaleString('en-US')} entries` }}</span>
        </div>

        <div v-if="empty" class="rounded-md border border-dashed border-border px-6 py-12 text-center">
            <p class="font-semibold">Nothing matches these filters</p>
            <p class="mt-1 text-muted-foreground">SSG O. Brandt moved no unit between 30Nov26 and 7Dec26.</p>
        </div>

        <div v-else :class="table.wrap">
            <table :class="table.table">
                <thead>
                    <tr :class="table.headRow">
                        <th :class="[table.th, 'w-[76px]']" scope="col">Time</th>
                        <th :class="table.th" scope="col">What happened</th>
                        <th v-if="!open" :class="[table.th, 'w-[34%]']" scope="col">Reason</th>
                    </tr>
                </thead>
                <tbody v-for="group in audit.days" :key="group.day">
                    <tr><th scope="rowgroup" colspan="3" class="border-b border-border bg-muted/40 px-4 py-1 text-left text-caption font-semibold">{{ group.day }}</th></tr>
                    <tr v-for="entry in group.entries" :key="entry.id" class="cursor-pointer border-b border-border last:border-b-0 hover:bg-muted/50" :class="open && entry.focus ? 'bg-primary/8 shadow-[inset_3px_0_0_var(--primary)]' : ''">
                        <td class="px-4 py-2.5 align-top font-mono text-caption text-muted-foreground">{{ entry.at }}</td>
                        <td class="px-4 py-2.5">
                            <span :class="entry.system ? 'text-muted-foreground' : 'font-medium'">{{ entry.user }}</span> {{ entry.action.charAt(0).toLowerCase() + entry.action.slice(1) }}
                            <span class="block text-compact text-muted-foreground">{{ entry.target }}</span>
                        </td>
                        <td v-if="!open" class="px-4 py-2.5 text-compact" :class="entry.reason ? '' : 'text-muted-foreground'">{{ entry.reason ?? '–' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="!empty" class="mt-3 flex items-center justify-between text-compact text-muted-foreground"><span>Showing 1–7 of {{ audit.total.toLocaleString('en-US') }}</span><span class="flex gap-2"><FButton size="sm" disabled>Newer</FButton><FButton size="sm">Older</FButton></span></div>

        <template v-if="open" #aside>
            <div class="flex h-full flex-col">
                <header class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <div><h2 class="text-section font-semibold">{{ audit.entry.action }}</h2><p class="text-muted-foreground">{{ audit.entry.user }} · {{ audit.entry.at }}</p></div>
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </header>
                <div class="flex-1 space-y-5 overflow-y-auto px-5 py-4">
                    <dl class="grid grid-cols-[88px_minmax(0,1fr)] gap-x-3 gap-y-2">
                        <dt class="text-muted-foreground">Target</dt><dd>{{ audit.entry.target }}<span class="block text-caption text-muted-foreground">{{ audit.entry.targetType }} #{{ audit.entry.targetId }}</span></dd>
                        <dt class="text-muted-foreground">Reason</dt><dd>{{ audit.entry.reason }}</dd>
                    </dl>
                    <section aria-labelledby="audit-changes">
                        <h3 id="audit-changes" class="mb-1.5 font-semibold">What changed</h3>
                        <ul class="divide-y divide-border rounded-md border border-border">
                            <li v-for="change in audit.entry.changes" :key="change.field" class="grid grid-cols-[72px_minmax(0,1fr)] items-center gap-3 px-3 py-2">
                                <span class="text-compact text-muted-foreground">{{ change.field }}</span>
                                <span class="flex items-center gap-2"><span class="text-muted-foreground line-through decoration-muted-foreground/50">{{ change.from }}</span><PhArrowRight class="size-3.5 text-muted-foreground" aria-hidden="true" /><span class="font-medium">{{ change.to }}</span></span>
                            </li>
                        </ul>
                    </section>
                    <dl class="grid grid-cols-[88px_minmax(0,1fr)] gap-x-3 gap-y-2 border-t border-border pt-4 text-compact">
                        <dt class="text-muted-foreground">See it on</dt><dd><a :href="audit.entry.link.href" class="underline underline-offset-2">{{ audit.entry.link.label }}</a></dd>
                        <dt class="text-muted-foreground">Done on</dt><dd>{{ audit.entry.page.label }}</dd>
                        <dt class="text-muted-foreground">Digest</dt><dd class="flex items-center gap-1.5"><span class="truncate font-mono text-caption">{{ audit.entry.digest.slice(0, 16) }}…</span><button type="button" class="grid size-6 place-items-center rounded hover:bg-muted" aria-label="Copy the digest"><PhCopy class="size-3.5" aria-hidden="true" /></button></dd>
                    </dl>
                    <p class="text-caption text-muted-foreground">Entries cannot be edited or deleted. The digest proves this one was not changed after it was written.</p>
                </div>
            </div>
        </template>
    </AppShell>
</template>
