<script setup>
import FBadge from '../foundation/FBadge.vue';
import FButton from '../foundation/FButton.vue';
import { table } from '../foundation/foundation.js';
import { admins, waitingAdmins } from './data.js';

// The Admin billets (variant A's Admins tab, also the picked Admin billets view): the ones waiting for a decision with
// Approve and Reject on the row, then the approved ones, whose holders are Admins while they hold them and serve.
</script>

<template>
    <div>
        <section class="mb-8" aria-labelledby="a-waiting">
            <h2 id="a-waiting" class="mb-2 text-section font-semibold">Waiting for a decision</h2>
            <div :class="table.wrap">
                <table :class="table.table">
                    <thead><tr :class="table.headRow"><th :class="table.th" scope="col">Billet</th><th :class="table.th" scope="col">Held by</th><th :class="table.th" scope="col">Status</th><th :class="[table.th, 'w-[200px]']" scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        <tr v-for="billet in waitingAdmins" :key="billet.id" :class="[table.row, 'h-14']">
                            <td :class="table.td"><p class="font-medium">{{ billet.title }}</p><p class="text-caption text-muted-foreground">{{ billet.group }}</p></td>
                            <td :class="table.td">{{ billet.holder }}</td>
                            <td :class="table.td"><FBadge :tone="billet.status === 'pending' ? 'warn' : 'neutral'">{{ billet.status === 'pending' ? 'Waiting for an Admin' : 'Rejected' }}</FBadge><p class="mt-0.5 text-caption text-muted-foreground">{{ billet.note }}</p></td>
                            <td :class="[table.td, 'text-right']"><span class="inline-flex gap-1"><FButton size="sm" variant="secondary">Approve</FButton><FButton v-if="billet.status === 'pending'" size="sm" variant="ghost">Reject</FButton></span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <section aria-labelledby="a-admins">
            <h2 id="a-admins" class="text-section font-semibold">Admins by billet</h2>
            <p class="mb-2 text-muted-foreground">Whoever holds one of these billets is an Admin while they hold it and serve.</p>
            <div :class="table.wrap">
                <table :class="table.table">
                    <thead><tr :class="table.headRow"><th :class="table.th" scope="col">Billet</th><th :class="table.th" scope="col">Held by</th><th :class="table.th" scope="col">Approved</th><th :class="[table.th, 'w-[120px]']" scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        <tr v-for="billet in admins" :key="billet.id" :class="[table.row, 'h-14']">
                            <td :class="table.td"><p class="flex items-center gap-2 font-medium">{{ billet.title }}<FBadge v-if="billet.renamed" tone="warn">Renamed</FBadge></p><p class="text-caption text-muted-foreground">{{ billet.group }}<template v-if="billet.renamed"> · approved as {{ billet.renamed.from }}</template></p></td>
                            <td :class="table.td">{{ billet.holder }}<span v-if="billet.own" class="text-muted-foreground"> (you)</span></td>
                            <td :class="[table.td, 'text-compact text-muted-foreground']">{{ billet.approved }}</td>
                            <td :class="[table.td, 'text-right']"><FButton v-if="!billet.own" size="sm" variant="ghost">Revoke</FButton><span v-else class="text-caption text-muted-foreground">Your own</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
