<script setup>
import { PhCaretDown, PhCaretUp, PhCheck, PhFlag } from '@phosphor-icons/vue';
import Guidon from '@/components/Guidon.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { UNITS } from './fixtures';

// Every place the portal shows a guidon (#889), each drawn with the page's own markup and size, so a change to the
// drawing can be checked where it lands. `saved` false gives every unit no guidon: the flag is then left out (the
// sidebar's crest falls back to the regiment's shield).
const props = defineProps({
    saved: { type: Boolean, default: true },
});

const units = UNITS.map((unit) => ({ ...unit, guidon: props.saved ? unit.guidon : null }));
const company = units[2];
const regiment = units[0];
</script>

<template>
    <div class="grid max-w-[960px] gap-8 p-6 text-body">
        <!-- Sidebar: the crest spot (23px inside a 32px square) and the unit menu (12px). -->
        <section class="grid gap-2" data-place="sidebar">
            <h2 class="text-caption font-semibold tracking-wide text-muted-foreground uppercase">Sidebar · crest 23px, unit menu 12px</h2>
            <div class="flex items-start gap-6">
                <div class="flex w-64 items-center gap-2 rounded-md border border-border bg-sidebar p-2">
                    <span v-if="company.guidon" class="flex size-8 shrink-0 items-center justify-center" data-testid="scope-switcher-guidon">
                        <Guidon :design="company.guidon" :height="23" :alt="`Guidon of ${company.designation}`" />
                    </span>
                    <img v-else src="/assets/cav-shield.png" alt="" class="size-8 shrink-0 object-contain" />
                    <span class="grid min-w-0 flex-1 leading-tight">
                        <span class="truncate text-compact font-semibold">{{ company.name }}<span class="ml-1.5 font-mono text-micro font-normal text-muted-foreground">{{ company.designation }}</span></span>
                        <span class="truncate text-caption text-muted-foreground">Switch units</span>
                    </span>
                    <span class="ml-auto flex flex-col items-center justify-between self-stretch py-[3px] text-muted-foreground" aria-hidden="true">
                        <PhCaretUp class="size-3" weight="bold" />
                        <PhCaretDown class="size-3" weight="bold" />
                    </span>
                </div>
                <div class="w-72 rounded-md border border-border bg-popover p-1 shadow-floating">
                    <p class="px-2 py-1.5 text-caption text-muted-foreground">Open a unit</p>
                    <div
                        v-for="unit in units"
                        :key="unit.id"
                        class="relative flex cursor-default items-center gap-2 rounded-sm px-2 py-1.5 text-body"
                        :class="unit.id === company.id && 'bg-accent'"
                        :style="{ paddingLeft: `${0.5 + Math.min(unit.depth, 6) * 0.75}rem` }"
                    >
                        <Guidon :design="unit.guidon" :height="12" />
                        <span class="font-medium">{{ unit.designation }}</span>
                        <span v-if="unit.name !== unit.designation" class="truncate text-muted-foreground">{{ unit.name }}</span>
                        <PhCheck v-if="unit.id === company.id" class="ml-auto size-4" aria-label="Unit on screen" />
                    </div>
                </div>
            </div>
        </section>

        <!-- Home: 28px beside the page title; the units under command at 18px. -->
        <section class="grid gap-2" data-place="home">
            <h2 class="text-caption font-semibold tracking-wide text-muted-foreground uppercase">Home · title 28px, units under command 18px</h2>
            <PageHeader title="This week">
                <template v-if="company.guidon" #title-suffix>
                    <Guidon :design="company.guidon" :height="28" :alt="`Guidon of ${company.designation}`" class="ml-3 inline-block align-[-6px]" />
                </template>
                <template #meta><span>Week Ending 05DEC26 (29NOV26 to 05DEC26)</span></template>
            </PageHeader>
            <ul class="divide-y divide-border border-y border-border">
                <li v-for="unit in units.slice(3, 5)" :key="unit.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 hover:bg-muted/40">
                    <span class="flex min-w-0 items-center gap-3 sm:w-[220px]">
                        <!-- Home shows the unit's own guidon or its nearest ancestor's (HomeController, inherit). -->
                        <Guidon v-if="unit.guidon ?? company.guidon" :design="unit.guidon ?? company.guidon" :height="18" class="shrink-0" />
                        <span class="min-w-0"
                            ><a href="#" class="font-medium underline-offset-2 hover:underline">{{ unit.name }}</a
                            ><span class="ml-1.5 font-mono text-caption text-muted-foreground">{{ unit.designation }}</span></span
                        >
                    </span>
                </li>
            </ul>
        </section>

        <!-- Reports: 28px beside the report's and the roll-up's title. -->
        <section class="grid gap-2" data-place="reports">
            <h2 class="text-caption font-semibold tracking-wide text-muted-foreground uppercase">Weekly report and roll-up · title 28px</h2>
            <PageHeader :title="`${company.name} weekly report`">
                <template v-if="company.guidon" #title-suffix>
                    <Guidon :design="company.guidon" :height="28" class="ml-3 inline-block align-[-6px]" />
                </template>
            </PageHeader>
        </section>

        <!-- Roster: 20px beside the unit's name, 12px in the unit picker and on the attendance grid's group rows, 16px on the Admin tab. -->
        <section class="grid gap-2" data-place="roster">
            <h2 class="text-caption font-semibold tracking-wide text-muted-foreground uppercase">Roster · title 20px, picker and grid 12px, Admin tab 16px</h2>
            <PageHeader :title="company.name">
                <template #title-suffix>
                    <Guidon v-if="company.guidon" :design="company.guidon" :height="20" class="ml-2.5 align-[-2px]" />
                    <span class="ml-2 align-middle text-body font-normal text-muted-foreground">· Apaches</span>
                </template>
            </PageHeader>
            <div class="flex flex-wrap items-start gap-6">
                <div class="w-72 rounded-md border border-border bg-popover p-1 shadow-floating">
                    <p class="px-2 py-1.5 text-caption text-muted-foreground">Show the roster for</p>
                    <a
                        v-for="unit in units.slice(2, 6)"
                        :key="unit.id"
                        href="#"
                        class="flex items-center gap-2 rounded-sm px-2 py-1.5"
                        :class="unit.id === company.id && 'bg-accent'"
                        :style="{ paddingLeft: `${0.5 + Math.min(unit.depth - 2, 4) * 0.75}rem` }"
                    >
                        <span class="font-medium">{{ unit.designation }}</span>
                        <Guidon :design="unit.guidon" :height="12" />
                        <span class="truncate text-muted-foreground">{{ unit.name }}</span>
                    </a>
                </div>
                <div class="grid flex-1 gap-3">
                    <div class="flex items-center gap-3 rounded-md border border-border bg-card p-4">
                        <h3 class="text-section leading-6 font-semibold">Guidon</h3>
                        <Guidon v-if="company.guidon" :design="company.guidon" :height="16" />
                        <Button size="sm" variant="secondary" class="ml-auto"><PhFlag />Edit guidon</Button>
                    </div>
                    <div v-for="unit in units.slice(3, 5)" :key="unit.id" class="flex min-w-[17rem] items-center gap-2.5 rounded-md border border-border bg-muted/40 px-2.5 py-2">
                        <Guidon :design="unit.guidon ?? company.guidon" :height="12" />
                        <span class="text-body leading-tight font-semibold">{{ unit.name }} <span class="font-mono text-caption font-normal text-muted-foreground">{{ unit.designation }}</span></span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Staff reports (14px) and Org structure (12px). -->
        <section class="grid gap-2" data-place="staff-org">
            <h2 class="text-caption font-semibold tracking-wide text-muted-foreground uppercase">Staff reports 14px · Org structure 12px</h2>
            <div class="flex flex-wrap items-start gap-6">
                <div class="w-80 rounded-md border border-border bg-card">
                    <h3 class="flex items-center gap-2 border-b border-border px-4 py-2 text-body font-semibold"><Guidon :design="regiment.guidon" :height="14" />Regiment HQ</h3>
                    <p class="px-4 py-3 text-caption text-muted-foreground">S1, S3 and S6 reports for the week.</p>
                </div>
                <ul class="w-80 rounded-md border border-border bg-card py-1">
                    <li v-for="unit in units" :key="unit.id" class="flex items-center gap-1.5 py-1 pr-3" :style="{ paddingLeft: `${0.75 + unit.depth * 1}rem` }">
                        <span class="size-3.5 shrink-0" aria-hidden="true"></span>
                        <Guidon :design="unit.guidon" :height="12" />
                        <span class="min-w-0 truncate" :title="unit.name">{{ unit.name }}</span>
                    </li>
                </ul>
            </div>
        </section>
    </div>
</template>
