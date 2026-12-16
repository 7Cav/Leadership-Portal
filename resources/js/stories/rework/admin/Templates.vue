<script setup>
import { computed } from 'vue';
import { PhCaretDown, PhCaretRight, PhCheck, PhPlus } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel, select } from '../foundation/foundation.js';
import { templates } from './data.js';

// Templates, built as recommended: the list and detail layout of Org structure and Staff grants. On the left, the
// company (or one of its sections) and its templates, the regiment default always first. On the right, the open
// template with two tabs: Edit, the text beside a live preview filled from a real section, and Versions, where an older
// version can be made active again. A save is always a new version, with a reason; nothing that exists is changed.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['edit', 'versions', 'empty'].includes(value) },
});

const empty = computed(() => props.screen === 'empty');
const open = templates.list.find((item) => item.open);
</script>

<template>
    <AppShell active="templates" :crumbs="['Administration', 'Templates']" title="Templates" description="How each roll call reads on the forum. A company picks the ones its sections may use.">
        <div v-if="empty" class="max-w-[640px] rounded-md border border-dashed border-border px-6 py-12 text-center">
            <p class="font-semibold">No companies yet</p>
            <p class="mx-auto mt-1 max-w-[440px] text-muted-foreground">Templates belong to a company. Import the regiment on Org structure first; until then every roll call uses the regiment default.</p>
            <FButton class="mt-4">Go to Org structure</FButton>
        </div>

        <div v-else class="grid grid-cols-[280px_minmax(0,1fr)] items-start gap-5">
            <!-- The list -->
            <nav :class="[panel, 'overflow-hidden']" aria-label="Templates">
                <div class="space-y-2 border-b border-border p-3">
                    <label class="block"><span class="mb-1 block text-caption font-semibold text-muted-foreground">Company</span><select :class="select"><option>{{ templates.company }}</option></select></label>
                    <label class="block"><span class="mb-1 block text-caption font-semibold text-muted-foreground">Templates of</span><select :class="select"><option>The whole company</option></select></label>
                </div>
                <ul>
                    <li v-for="item in templates.list" :key="item.id">
                        <a href="#" class="relative flex items-center gap-2 border-b border-border px-4 py-2.5 hover:bg-muted/50" :class="item.open ? 'bg-primary/8 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary' : ''" :aria-current="item.open ? 'page' : undefined">
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium" :class="item.enabled ? '' : 'text-muted-foreground'">{{ item.name }}</span>
                                <span class="block text-caption text-muted-foreground">v{{ item.version }}{{ item.regiment ? ' · always offered' : item.enabled ? ' · sections may use it' : ' · not offered' }}</span>
                            </span>
                            <FBadge v-if="item.active" tone="gold">Company's</FBadge>
                        </a>
                    </li>
                </ul>
                <a href="#" class="flex items-center gap-2 px-4 py-2.5 text-compact font-medium hover:bg-muted/50"><PhPlus class="size-4" aria-hidden="true" />New template</a>
            </nav>

            <!-- The open template -->
            <section :class="panel" aria-labelledby="t-name">
                <header class="flex items-start justify-between gap-4 px-6 pt-4">
                    <div>
                        <h2 id="t-name" class="text-heading font-semibold">{{ open.name }}</h2>
                        <p class="text-compact text-muted-foreground">Version {{ open.version }}, active · the company's own · sections may use it</p>
                    </div>
                    <label class="flex items-center gap-2 text-compact"><input type="checkbox" class="size-4" checked />Offer to sections</label>
                </header>
                <div class="mt-3 flex items-center gap-1 border-b border-border px-6" role="tablist">
                    <button v-for="tab in ['Edit', 'Versions']" :key="tab" type="button" role="tab" :aria-selected="(tab === 'Edit') === (screen === 'edit')" class="-mb-px flex h-9 items-center gap-1.5 border-b-2 px-3" :class="(tab === 'Edit') === (screen === 'edit') ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">{{ tab }}<span v-if="tab === 'Versions'" class="text-caption font-normal text-muted-foreground">{{ templates.versions.length }}</span></button>
                </div>

                <!-- Edit: the text beside the preview -->
                <div v-if="screen === 'edit'" class="px-6 py-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <div class="mb-1.5 flex items-center justify-between"><span class="text-compact font-semibold">Template</span><span class="text-caption text-warning">Not saved</span></div>
                            <textarea :class="[input, 'h-[340px] resize-none py-2 font-mono text-caption leading-[18px]']" aria-label="Template" :value="templates.body" spellcheck="false" />
                        </div>
                        <div>
                            <div class="mb-1.5 flex items-center justify-between"><span class="text-compact font-semibold">Preview</span><span class="flex items-center gap-1.5 text-caption text-muted-foreground">Filled with <select :class="[select, 'h-7 w-auto text-caption']" aria-label="Fill with"><option>2/1/A/1-7</option></select></span></div>
                            <div class="h-[340px] overflow-y-auto rounded-md border border-border bg-background px-4 py-3 text-compact">
                                <p class="text-center font-semibold">{{ templates.preview.title }}</p>
                                <p class="mt-3 font-semibold">Roll Call Accountability</p>
                                <table class="mt-1 w-full border-collapse text-caption">
                                    <thead><tr><th v-for="head in ['#', 'Name', 'Signed RC', 'Attended SP']" :key="head" class="border border-border px-2 py-1 text-left font-semibold">{{ head }}</th></tr></thead>
                                    <tbody><tr v-for="row in templates.preview.rows" :key="row[0]"><td v-for="(cell, index) in row" :key="index" class="border border-border px-2 py-1">{{ cell }}</td></tr></tbody>
                                </table>
                                <p class="mt-3 italic">{{ templates.preview.footer }}</p>
                            </div>
                        </div>
                    </div>
                    <details class="mt-3 rounded-md border border-border">
                        <summary class="flex cursor-pointer items-center gap-1.5 px-3 py-2 text-compact font-medium"><PhCaretRight class="size-3.5 text-muted-foreground" aria-hidden="true" />Template codes</summary>
                    </details>
                    <div class="mt-4 flex items-end gap-3 border-t border-border pt-4">
                        <label class="block flex-1"><span class="mb-1.5 block text-compact font-semibold">Reason</span><input :class="input" value="Added the practice time line" /></label>
                        <FButton variant="primary">Save as version 8</FButton>
                        <FButton variant="ghost">Discard</FButton>
                    </div>
                </div>

                <!-- Versions -->
                <div v-else class="px-6 py-4">
                    <ol class="divide-y divide-border rounded-md border border-border">
                        <li v-for="version in templates.versions" :key="version.v" class="grid grid-cols-[52px_minmax(0,1fr)_auto] items-center gap-3 px-4 py-2.5">
                            <span class="font-mono text-compact font-semibold">v{{ version.v }}</span>
                            <span><span class="block">{{ version.reason }}</span><span class="block text-caption text-muted-foreground">{{ version.at }} by {{ version.by }}</span></span>
                            <span v-if="version.active" class="flex items-center gap-1 text-compact text-success"><PhCheck class="size-4" weight="bold" aria-hidden="true" />Active</span>
                            <span v-else-if="version.v === 6" class="flex items-center gap-2"><FButton size="sm" variant="ghost">View</FButton><FButton size="sm" variant="secondary">Make active</FButton></span>
                            <span v-else class="flex items-center gap-2"><FButton size="sm" variant="ghost">View</FButton><FButton size="sm" variant="ghost">Make active</FButton></span>
                        </li>
                    </ol>
                    <!-- Making an older version active, confirmed in place -->
                    <div class="mt-3 rounded-md border border-primary/40 bg-primary/6 px-4 py-3">
                        <p class="font-semibold">Make version 6 active again?</p>
                        <p class="text-compact text-foreground/80">Roll calls that use {{ open.name }} read as version 6 from now on. Version 7 stays in the list and can be made active again.</p>
                        <div class="mt-2 flex items-end gap-2"><label class="block flex-1"><span class="mb-1 block text-caption font-semibold">Reason</span><input :class="input" placeholder="Why go back" /></label><FButton variant="primary" disabled>Make active</FButton><FButton variant="ghost">Cancel</FButton></div>
                    </div>
                </div>
            </section>
        </div>
    </AppShell>
</template>
