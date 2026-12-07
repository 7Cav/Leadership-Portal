<script setup>
import { computed } from 'vue';
import { PhDotsThree, PhPlus, PhX } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import AdminBillets from './AdminBillets.vue';
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { floating, input, select, table } from '../foundation/foundation.js';
import { admins, draft, grants, regimentalHq, revoking, soonCount, waitingAdmins } from './data.js';

// Staff grants, variant A "Console": two tabs, Grants and Admins. Grants is one table, the ones lapsing or ending
// within a week first; a new grant or a new end date opens in a flyout; revoking is a small dialog asking the reason.
// Admins lists the approved Admin billets and the ones waiting, with Approve and Reject on the row.
const props = defineProps({
    screen: { type: String, required: true, validator: (value) => ['grants', 'grant-new', 'revoke', 'admins', 'empty'].includes(value) },
});

const tab = computed(() => (props.screen === 'admins' ? 'admins' : 'grants'));
const list = computed(() => (props.screen === 'empty' ? [] : grants));
const flyout = computed(() => props.screen === 'grant-new');
</script>

<template>
    <AppShell active="grants" :crumbs="['Administration', 'Staff grants']" title="Staff grants" description="Scope over a unit for staff whose billet alone does not give it." :aside-width="flyout ? 400 : 0">
        <template #actions><FButton v-if="tab === 'grants'" variant="primary"><PhPlus class="size-4" aria-hidden="true" />Grant scope</FButton></template>

        <div class="mb-4 flex items-center gap-1 border-b border-border" role="tablist">
            <button v-for="item in [{ id: 'grants', label: 'Grants', n: list.length }, { id: 'admins', label: 'Admins', n: admins.length, badge: waitingAdmins.filter((billet) => billet.status === 'pending').length }]" :key="item.id" type="button" role="tab" :aria-selected="tab === item.id" class="-mb-px flex h-9 items-center gap-1.5 border-b-2 px-3" :class="tab === item.id ? 'border-primary font-semibold' : 'border-transparent text-muted-foreground hover:text-foreground'">
                {{ item.label }}<span class="text-[12px] font-normal text-muted-foreground">{{ item.n }}</span>
                <span v-if="item.badge" class="rounded-full bg-warning/15 px-1.5 text-[11px] font-semibold text-warning">{{ item.badge }} waiting</span>
            </button>
        </div>

        <!-- Grants -->
        <template v-if="tab === 'grants'">
            <div v-if="list.length" :class="table.wrap">
                <table :class="table.table">
                    <thead>
                        <tr :class="table.headRow">
                            <th :class="table.th" scope="col">Staff member</th>
                            <th :class="table.th" scope="col">Scope over</th>
                            <th :class="table.th" scope="col">Ends</th>
                            <th v-if="!flyout" :class="table.th" scope="col">Granted</th>
                            <th :class="[table.th, 'w-[140px]']" scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="grant in list" :key="grant.id" :class="[table.row, 'h-14', screen === 'revoke' && grant.id === revoking.id ? 'bg-muted/60' : '']">
                            <td :class="table.td"><p class="font-medium whitespace-nowrap">{{ grant.name }}</p><p class="text-[12px] text-muted-foreground">{{ grant.billet }}</p></td>
                            <td :class="table.td"><span class="whitespace-nowrap">{{ grant.unit }}</span> <span class="font-mono text-[11px] text-muted-foreground">{{ grant.callsign }}</span><FBadge v-if="grant.inactive" tone="warn" class="ml-1.5">Unit inactive</FBadge></td>
                            <td :class="table.td">
                                <FBadge v-if="grant.status" :tone="grant.tone">{{ grant.status }}</FBadge>
                                <span v-else class="text-muted-foreground">No end</span>
                            </td>
                            <td v-if="!flyout" :class="[table.td, 'text-[13px] text-muted-foreground']">{{ grant.since }} by {{ grant.by }}</td>
                            <td :class="[table.td, 'text-right']">
                                <span class="inline-flex items-center gap-1">
                                    <FButton v-if="grant.mode === 'renew'" size="sm" :variant="grant.soon ? 'secondary' : 'ghost'">Renew</FButton>
                                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" :aria-label="`More for ${grant.name}`"><PhDotsThree class="size-4" weight="bold" aria-hidden="true" /></button>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-else class="rounded-md border border-dashed border-border px-6 py-12 text-center">
                <p class="font-semibold">No staff grants yet</p>
                <p class="mx-auto mt-1 max-w-[460px] text-muted-foreground">Most staff get their scope from their billet. Grant one here for a staff department officer or a dual-hatted leader.</p>
                <FButton variant="primary" class="mt-4"><PhPlus class="size-4" aria-hidden="true" />Grant scope</FButton>
            </div>
            <p v-if="list.length" class="mt-3 text-[12px] text-muted-foreground">{{ soonCount }} lapse or end within a week, listed first. Regimental HQ staff ({{ regimentalHq.join(', ') }}) read the whole regiment from their placement, without a grant.</p>
        </template>

        <!-- Admins -->
        <template v-else>
            <AdminBillets />
        </template>

        <!-- Revoke: the reason, in a small dialog -->
        <div v-if="screen === 'revoke'" class="fixed inset-0 z-40 grid place-items-center bg-[hsl(75_20%_10%/0.35)]">
            <div :class="[floating, 'w-[480px] p-6']" role="dialog" aria-labelledby="a-revoke">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="a-revoke" class="text-[18px] font-semibold">Revoke {{ revoking.name }}'s grant at {{ revoking.unit }}?</h2>
                    <button type="button" class="grid size-8 shrink-0 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </div>
                <p class="mt-1 text-muted-foreground">They lose the scope it gave them from their next page load. Their own billet's scope stays.</p>
                <label class="mt-4 block"><span class="mb-1.5 block text-[13px] font-semibold">Reason</span><input :class="input" value="Charlie Company has its own commander again" /><span class="mt-1 block text-[12px] text-muted-foreground">Written to the audit log.</span></label>
                <div class="mt-5 flex justify-end gap-2"><FButton variant="ghost">Cancel</FButton><FButton variant="danger">Revoke grant</FButton></div>
            </div>
        </div>

        <template v-if="flyout" #aside>
            <div class="flex h-full flex-col">
                <header class="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
                    <h2 class="text-[16px] font-semibold">Grant scope</h2>
                    <button type="button" class="grid size-8 place-items-center rounded-md hover:bg-muted" aria-label="Close"><PhX class="size-4" aria-hidden="true" /></button>
                </header>
                <form class="flex-1 space-y-4 overflow-y-auto px-5 py-4" @submit.prevent>
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Staff member</span><input :class="input" :value="draft.user" /><span class="mt-1 block text-[12px] text-muted-foreground">{{ draft.userBillet }}</span></label>
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Scope over</span><input :class="input" :value="`${draft.unit} · ${draft.callsign}`" /><span class="mt-1 block text-[12px] text-muted-foreground">{{ draft.sees }}</span></label>
                    <fieldset>
                        <legend class="mb-1.5 text-[13px] font-semibold">Ends</legend>
                        <div class="space-y-1.5">
                            <label class="flex items-center gap-2"><input type="radio" name="a-mode" class="size-4" />No end</label>
                            <label class="flex items-center gap-2"><input type="radio" name="a-mode" class="size-4" />Ends on a day</label>
                            <label class="flex items-center gap-2"><input type="radio" name="a-mode" class="size-4" checked />Lapses unless renewed</label>
                        </div>
                        <div class="mt-2 flex items-center gap-2 pl-6"><span class="w-[120px] shrink-0"><select :class="select" aria-label="Renew every"><option>30 days</option></select></span><span class="text-[13px] text-muted-foreground">first lapses {{ draft.ends }}</span></div>
                    </fieldset>
                    <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Reason</span><textarea :class="[input, 'h-20 py-2']" placeholder="Why they need it" /><span class="mt-1 block text-[12px] text-muted-foreground">Written to the audit log with the grant.</span></label>
                    <div class="flex gap-2 border-t border-border pt-4"><FButton variant="primary" disabled>Grant scope</FButton><FButton variant="ghost">Cancel</FButton></div>
                </form>
            </div>
        </template>
    </AppShell>
</template>
