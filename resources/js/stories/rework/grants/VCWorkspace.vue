<script setup>
import { computed } from 'vue';
import { PhPlus, PhShieldCheck, PhUser } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import AdminBillets from './AdminBillets.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel, select } from '../foundation/foundation.js';
import { admins, draft, grantById, people, revoking, waitingAdmins } from './data.js';

// Staff grants, variant C "Workspace": by person, not by grant. The left list is everyone with access beyond their own
// billet (Admins, grants, Regimental HQ), each with a dot when something about them needs an Admin. The right side is
// one person's access in full: what their billet gives, each grant with its end, and the actions on it in place.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['grants', 'grant-new', 'revoke', 'admins', 'empty'].includes(value) },
    // The Admins screen as the waiting billet on its holder, or as variant A's Admin billets table, opened from the list
    // (the picked one).
    adminTable: { type: Boolean, default: false },
});
const billetsView = computed(() => props.adminTable && props.screen === 'admins');

const empty = computed(() => props.screen === 'empty');
const selectedId = computed(() => (billetsView.value ? null : (({ grants: 'morrow', revoke: 'ito', admins: 'arden' })[props.screen] ?? null)));
const person = computed(() => people.find((item) => item.id === selectedId.value));
const flag = (item) => item.waiting || (item.grants ?? []).some((id) => grantById(id).soon);
const list = computed(() => (empty.value ? people.filter((item) => !item.grants) : people));
const pending = waitingAdmins.find((billet) => billet.status === 'pending');
</script>

<template>
    <AppShell active="grants" :crumbs="['Administration', 'Staff grants']" title="Staff grants" description="Who can see and act on more than their own billet gives them.">
        <template #actions><FButton variant="primary"><PhPlus class="size-4" aria-hidden="true" />Grant scope</FButton></template>

        <div class="grid grid-cols-[300px_minmax(0,1fr)] items-start gap-5">
            <nav :class="[panel, 'overflow-hidden']" aria-label="People with access">
                <p class="border-b border-border bg-muted px-4 py-1.5 text-[12px] font-semibold text-muted-foreground">{{ list.length }} people</p>
                <ul>
                    <li v-for="item in list" :key="item.id">
                        <a href="#" class="relative flex items-center gap-2.5 border-b border-border px-4 py-2.5 last:border-b-0 hover:bg-muted/50" :class="item.id === selectedId ? 'bg-primary/8 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary' : ''" :aria-current="item.id === selectedId ? 'page' : undefined">
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-1.5 font-medium">{{ item.name }}<PhShieldCheck v-if="(item.access ?? []).some((line) => line.startsWith('Admin'))" class="size-3.5 text-muted-foreground" aria-label="Admin" /></span>
                                <span class="block truncate text-[12px] text-muted-foreground">{{ item.grants ? `${item.grants.length} grant · ${grantById(item.grants[0]).unit}` : item.billet }}</span>
                            </span>
                            <span v-if="flag(item)" class="size-2 shrink-0 rounded-full bg-warning" aria-label="Needs a look" />
                        </a>
                    </li>
                </ul>
                <p v-if="empty" class="border-t border-border px-4 py-3 text-[13px] text-muted-foreground">Nobody has a grant yet; these are the Admins.</p>
                <template v-if="adminTable">
                    <p class="border-y border-border bg-muted px-4 py-1.5 text-[12px] font-semibold text-muted-foreground">Admins</p>
                    <a href="#" class="relative flex items-center gap-2.5 px-4 py-2.5 hover:bg-muted/50" :class="billetsView ? 'bg-primary/8 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary' : ''" :aria-current="billetsView ? 'page' : undefined">
                        <PhShieldCheck class="size-4 text-muted-foreground" aria-hidden="true" />
                        <span class="flex-1"><span class="block font-medium">Admin billets</span><span class="block text-[12px] text-muted-foreground">{{ admins.length }} approved</span></span>
                        <span v-if="pending" class="rounded-full bg-warning/15 px-2 text-[12px] font-semibold text-warning">1 waiting</span>
                    </a>
                </template>
            </nav>

            <!-- The Admin billets (variant A's table) -->
            <section v-if="billetsView" aria-label="Admin billets"><AdminBillets /></section>

            <!-- Granting -->
            <section v-else-if="screen === 'grant-new' || empty" :class="[panel, 'px-6 py-5']" aria-labelledby="c-new">
                <h2 id="c-new" class="text-[16px] font-semibold">Grant scope</h2>
                <p class="mb-4 text-[13px] text-muted-foreground">For a staff department officer or a dual-hatted leader whose billet does not reach the unit.</p>
                <form class="grid max-w-[600px] grid-cols-2 gap-4" @submit.prevent>
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Staff member</span><input :class="input" :value="empty ? '' : draft.user" placeholder="Search by name" /></label>
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Scope over</span><input :class="input" :value="empty ? '' : `${draft.unit}`" placeholder="Search units" /></label>
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Ends</span><select :class="select"><option>{{ empty ? 'No end' : 'Lapses unless renewed, every 30 days' }}</option></select></label>
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Reason</span><input :class="input" placeholder="For the audit log" /></label>
                    <p v-if="!empty" class="col-span-2 text-[13px] text-muted-foreground">{{ draft.sees }} First lapses {{ draft.ends }}.</p>
                    <div class="col-span-2"><FButton variant="primary" disabled>Grant scope</FButton></div>
                </form>
            </section>

            <!-- One person -->
            <section v-else :class="panel" aria-labelledby="c-person">
                <header class="flex items-start gap-3 border-b border-border px-6 py-4">
                    <span class="grid size-9 place-items-center rounded-full bg-muted text-muted-foreground"><PhUser class="size-4" aria-hidden="true" /></span>
                    <div><h2 id="c-person" class="text-[18px] font-semibold">{{ person.name }}</h2><p class="text-[13px] text-muted-foreground">{{ person.billet }}</p></div>
                </header>

                <div class="px-6 py-4">
                    <h3 class="mb-2 text-[13px] font-semibold text-muted-foreground">From their billet</h3>
                    <ul v-if="person.access" class="space-y-1"><li v-for="line in person.access" :key="line">{{ line }}</li></ul>
                    <p v-else class="text-muted-foreground">No unit: their billet is a staff one.</p>
                </div>

                <!-- An Admin billet waiting, on the person who holds it -->
                <div v-if="screen === 'admins'" class="mx-6 mb-4 rounded-md border border-warning/45 bg-warning/8 px-4 py-3">
                    <p class="font-semibold">{{ pending.title }} can make them an Admin</p>
                    <p class="text-[13px] text-foreground/80">{{ pending.note }} in {{ pending.group }}. Approve it and whoever holds it is an Admin while they hold it and serve.</p>
                    <div class="mt-2 flex gap-2"><FButton size="sm" variant="primary">Approve</FButton><FButton size="sm" variant="ghost">Reject</FButton></div>
                </div>

                <div class="border-t border-border px-6 py-4">
                    <div class="mb-2 flex items-center justify-between"><h3 class="text-[13px] font-semibold text-muted-foreground">Granted</h3><FButton size="sm" variant="link">Add a grant</FButton></div>
                    <article v-for="id in person.grants ?? []" :key="id" class="rounded-md border border-border px-4 py-3">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="font-semibold">{{ grantById(id).unit }} <span class="font-mono text-[11px] font-normal text-muted-foreground">{{ grantById(id).callsign }}</span></p>
                                <p class="text-[13px] text-muted-foreground">{{ grantById(id).reason }} · {{ grantById(id).since }} by {{ grantById(id).by }}</p>
                            </div>
                            <FBadge v-if="grantById(id).status" :tone="grantById(id).tone">{{ grantById(id).status }}</FBadge>
                            <FBadge v-else>No end</FBadge>
                        </div>

                        <!-- Revoking, in place -->
                        <div v-if="screen === 'revoke' && id === revoking.id" class="mt-3 border-t border-border pt-3">
                            <p class="text-[13px]">They lose {{ revoking.unit }} from their next page load and keep Alpha Company from their billet.</p>
                            <label class="mt-2 block max-w-[440px]"><span class="mb-1 block text-[13px] font-semibold">Reason</span><input :class="input" value="Charlie Company has its own commander again" /></label>
                            <div class="mt-3 flex gap-2"><FButton size="sm" variant="danger">Revoke grant</FButton><FButton size="sm" variant="ghost">Cancel</FButton></div>
                        </div>
                        <div v-else class="mt-2 flex gap-3 text-[13px]">
                            <FButton v-if="grantById(id).mode === 'renew'" size="sm" :variant="grantById(id).soon ? 'secondary' : 'ghost'">Renew {{ grantById(id).every }} days</FButton>
                            <FButton size="sm" variant="ghost">Change end</FButton>
                            <FButton size="sm" variant="ghost">Revoke</FButton>
                        </div>
                    </article>
                    <p v-if="!person.grants" class="text-muted-foreground">None.</p>
                </div>
                <p v-if="!adminTable" class="border-t border-border px-6 py-3 text-[12px] text-muted-foreground">{{ admins.length }} Admin billets in all. <a href="#" class="underline underline-offset-2">See the Admin billets</a></p>
            </section>
        </div>
    </AppShell>
</template>
