<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { PhCaretDown, PhMagnifyingGlass, PhWarning } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuLabel, DropdownMenuRadioGroup, DropdownMenuRadioItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmptyState from '@/components/EmptyState.vue';
import Notice from '@/components/Notice.vue';
import ReasonDialog from '@/components/ReasonDialog.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import Pagination from '@/components/patterns/Pagination.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import StaffGrantsTabs from '@/components/settings/StaffGrantsTabs.vue';
import { forumDate } from '@/lib/forumDate';
import { onHttpException } from '@/lib/httpError';

// Staff grants > Who can sign in: every serving trooper checked against the sign-in rule (App\Authorization\PortalRole),
// each with the roles that let them in, and the titles that count by name with who holds them now. The frame is the
// activity log's: chips that apply at once over one table.
//
// `people` is `{ key, trooperId, name, billet, secondaryBillets, account, signsInAs, reasons: [{ key, detail }] }`, serving troopers by username and
// then Admins by the flag with no serving milpac (no `trooperId`); `reasons` is empty for someone the rule turns away.
// `titles` is `{ title, kind: 's6' | 'listed', holders: [{ trooperId, name, billet }], confirmation }`; `confirmation` is an
// Admin's word that nobody holds it on purpose, `{ reason, by, at }`, sent only while nobody does.
const props = defineProps({
    people: { type: Array, required: true },
    titles: { type: Array, required: true },
    servingCount: { type: Number, required: true },
    ruleOn: { type: Boolean, required: true },
});

// What each role reads as on a row (with the unit or title it comes from) and in the reason chip's menu.
const REASONS = {
    admin: { label: 'Admin', row: () => 'Admin' },
    admin_billet: { label: 'Admin by billet', row: () => 'Admin by billet' },
    leads: { label: 'Leads a unit', row: (detail) => `Leads ${detail}` },
    acting_lead: { label: 'Acting lead', row: (detail) => `Acting lead ${detail}` },
    regimental_hq: { label: 'Regimental HQ', row: () => 'Regimental HQ' },
    battalion_hq: { label: 'Battalion HQ', row: (detail) => `Battalion HQ ${detail}` },
    staff_grant: { label: 'Staff grant', row: (detail) => `Staff grant ${detail}` },
    oversight: { label: 'Oversight', row: (detail) => `Oversees ${detail}` },
    title: { label: 'Leadership billet', row: (detail) => `Leadership billet (${detail})` },
    s6_hq: { label: 'S6 HQ', row: (detail) => `S6 HQ (${detail})` },
    hq_staff: { label: 'HQ staff', row: (detail) => `HQ staff ${detail}` },
};
const reasonText = (reason) => REASONS[reason.key]?.row(reason.detail ?? '') ?? reason.key;
const TONES = { admin: 'gold', admin_billet: 'gold' };

const fmt = (n) => n.toLocaleString('en-US');
const passes = (person) => person.reasons.length > 0;
const passingTroopers = computed(() => props.people.filter((person) => person.trooperId && passes(person)).length);
const flagOnly = computed(() => props.people.filter((person) => !person.trooperId).length);

// Who: those who can sign in (the default), those the rule turns away, or everyone.
const WHO = [
    { value: 'can', label: 'Can sign in' },
    { value: 'cannot', label: 'Cannot sign in' },
    { value: 'all', label: 'Everyone' },
];
const who = ref('can');
const whoChip = computed(() => WHO.find((option) => option.value === who.value).label);

// Why: one role that lets them sign in, with how many people hold it, or all of them.
const reason = ref('any');
const reasonCounts = computed(() => {
    const counts = {};
    for (const person of props.people) {
        for (const key of new Set(person.reasons.map((r) => r.key))) counts[key] = (counts[key] ?? 0) + 1;
    }

    return counts;
});
const reasonOptions = computed(() => Object.entries(REASONS).filter(([key]) => reasonCounts.value[key]));
const reasonChip = computed(() => (reason.value === 'any' ? 'All roles' : `Role: ${REASONS[reason.value].label}`));

const query = ref('');
const shown = computed(() => {
    const term = query.value.trim().toLowerCase();

    return props.people.filter((person) => {
        if (who.value === 'can' && !passes(person)) return false;
        if (who.value === 'cannot' && passes(person)) return false;
        if (reason.value !== 'any' && !person.reasons.some((r) => r.key === reason.value)) return false;

        // The forum name too: a ticket from someone turned away carries the name they sign in with. Secondary billets
        // count, as a leadership title held as one lets its holder in.
        return !term || [person.name, person.billet, ...(person.secondaryBillets ?? []), person.signsInAs].some((text) => (text ?? '').toLowerCase().includes(term));
    });
});

// A role is only ever held by someone who can sign in: picking one shows them.
function pickReason(value) {
    reason.value = value;
    if (value !== 'any' && who.value === 'cannot') who.value = 'can';
}

const page = ref(1);
const perPage = ref(50);
watch([who, reason, query], () => {
    page.value = 1;
});
const rows = computed(() => shown.value.slice((page.value - 1) * perPage.value, page.value * perPage.value));

const HOLDERS_SHOWN = 6;

// Confirming a title nobody holds on purpose, or taking that back, is audited with a reason, asked for in the app's own
// dialog. `confirming` is the title and which of the two; a refusal shows inside the dialog.
const confirming = ref(null);
const dialogError = ref(null);
const dialogProcessing = ref(false);

function openConfirm(row, undo = false) {
    dialogError.value = null;
    confirming.value = { title: row.title, undo };
}

function closeDialog() {
    if (!dialogProcessing.value) confirming.value = null;
}

function sendConfirm(reason) {
    const action = confirming.value;
    if (!action || dialogProcessing.value) return;

    const failed = action.undo ? 'The confirmation was not taken back' : 'The confirmation was not saved';
    dialogError.value = null;
    router.visit('/settings/who-can-sign-in/titles/confirm', {
        method: action.undo ? 'delete' : 'post',
        data: { title: action.title, reason },
        preserveScroll: true,
        onStart: () => (dialogProcessing.value = true),
        onSuccess: () => (confirming.value = null),
        onError: (errors) => (dialogError.value = errors.title ?? errors.reason ?? `${failed}. Try again.`),
        onHttpException: onHttpException(failed, (message) => (dialogError.value = message)),
        onFinish: () => (dialogProcessing.value = false),
    });
}
</script>

<template>
    <Head title="Staff grants · Who can sign in · 7Cav Leadership Portal" />

    <div data-testid="who-can-sign-in-page">
        <PageHeader title="Staff grants" class="mb-5! border-b-0! pb-0!">
            <template #meta>
                <span data-testid="summary">
                    {{ fmt(passingTroopers) }} of {{ fmt(servingCount) }} serving troopers can sign in, by the roster the portal holds now.
                    <template v-if="flagOnly">{{ flagOnly === 1 ? '1 more Admin signs' : `${flagOnly} more Admins sign` }} in on the Admin flag alone.</template>
                </span>
            </template>
            <template #tabs>
                <StaffGrantsTabs current="sign-in" />
            </template>
            <template v-if="!ruleOn" #notice>
                <Notice tone="info" data-testid="rule-off">The sign-in rule is off on this portal, so every serving trooper can sign in. The list shows who would pass with it on.</Notice>
            </template>
        </PageHeader>

        <section class="mb-6" aria-labelledby="titles-heading" data-testid="titles">
            <h2 id="titles-heading" class="mb-2 text-body font-semibold">Titles that count by name</h2>
            <!-- A list, not a table: on a phone who holds a title goes under it rather than into a narrow column. -->
            <ul class="divide-y divide-border overflow-clip rounded-md border border-border bg-card text-body">
                <li v-for="row in titles" :key="`${row.kind}-${row.title}`" class="flex flex-wrap gap-x-6 gap-y-1 px-4 py-2.5" :data-testid="`title-${row.title}`">
                    <div class="w-full sm:w-64 sm:shrink-0">
                        <span class="font-medium">{{ row.title }}</span>
                        <span class="ml-2 text-caption text-muted-foreground">{{ row.kind === 's6' ? 'S6 HQ' : 'Leadership' }}</span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <span v-if="!row.holders.length && row.confirmation" class="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-muted-foreground" data-testid="title-confirmed">
                            <span
                                >Held by nobody: {{ row.confirmation.reason
                                }}<span v-if="row.confirmation.by || row.confirmation.at" class="text-caption">
                                    · {{ [row.confirmation.by, row.confirmation.at ? forumDate(row.confirmation.at) : null].filter(Boolean).join(', ') }}</span
                                ></span
                            >
                            <button type="button" class="text-caption underline underline-offset-2 hover:text-foreground" data-testid="title-undo" @click="openConfirm(row, true)">Undo</button>
                        </span>
                        <span v-else-if="!row.holders.length" class="flex flex-wrap items-start gap-x-3 gap-y-1" data-testid="title-unheld">
                            <span class="flex items-start gap-1.5 text-warning">
                                <PhWarning class="mt-0.5 size-4 shrink-0" aria-hidden="true" />Nobody serving holds this title. It may be vacant, or written differently from how the Cav writes the billet.
                            </span>
                            <button type="button" class="text-caption text-muted-foreground underline underline-offset-2 hover:text-foreground" data-testid="title-confirm" @click="openConfirm(row)">Confirm it is vacant</button>
                        </span>
                        <template v-else>
                            <template v-for="(holder, i) in row.holders.slice(0, HOLDERS_SHOWN)" :key="holder.trooperId"
                                ><span v-if="i">, </span
                                ><Link :href="`/troopers/${holder.trooperId}`" class="hover:underline" :title="holder.billet" data-testid="title-holder">{{ holder.name }}</Link></template
                            ><span v-if="row.holders.length > HOLDERS_SHOWN" class="text-muted-foreground"> and {{ row.holders.length - HOLDERS_SHOWN }} more</span>
                        </template>
                    </div>
                </li>
            </ul>
        </section>

        <div class="mb-4 flex flex-wrap items-center gap-2" data-testid="filters">
            <div class="relative">
                <PhMagnifyingGlass class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                <Input v-model="query" type="search" aria-label="Search by name or billet, primary or secondary" placeholder="Name or billet" class="h-8 w-56 pl-8 text-compact" data-testid="search" />
            </div>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button type="button" class="h-8 bg-card px-2.5 text-compact font-normal" data-testid="who-chip">
                        {{ whoChip }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    <DropdownMenuRadioGroup v-model="who">
                        <DropdownMenuRadioItem v-for="option in WHO" :key="option.value" :value="option.value" :data-testid="`who-${option.value}`">{{ option.label }}</DropdownMenuRadioItem>
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button type="button" class="h-8 bg-card px-2.5 text-compact font-normal" data-testid="reason-chip">
                        {{ reasonChip }}<PhCaretDown class="size-3.5 text-muted-foreground" aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start">
                    <DropdownMenuRadioGroup :model-value="reason" @update:model-value="pickReason">
                        <DropdownMenuRadioItem value="any" data-testid="reason-any">All roles</DropdownMenuRadioItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuLabel class="text-caption font-normal text-muted-foreground">Only those who sign in as</DropdownMenuLabel>
                        <DropdownMenuRadioItem v-for="[key, option] in reasonOptions" :key="key" :value="key" :data-testid="`reason-${key}`">
                            {{ option.label }}<span class="ml-auto pl-4 text-caption text-muted-foreground tabular-nums">{{ fmt(reasonCounts[key]) }}</span>
                        </DropdownMenuRadioItem>
                    </DropdownMenuRadioGroup>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <EmptyState v-if="!shown.length" title="Nobody matches" class="py-12" data-testid="people-empty">Try another name or role.</EmptyState>

        <div v-else class="overflow-clip rounded-md border border-border bg-card">
            <Table class="text-body">
                <TableHeader>
                    <TableRow class="hover:bg-transparent">
                        <TableHead class="text-caption">Trooper</TableHead>
                        <TableHead class="hidden text-caption md:table-cell">Billets</TableHead>
                        <TableHead class="text-caption">Why they can sign in</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="person in rows" :key="person.key" :data-testid="`person-${person.key}`">
                        <TableCell class="px-4 align-top whitespace-normal">
                            <Link v-if="person.trooperId" :href="`/troopers/${person.trooperId}`" class="font-medium hover:underline" data-testid="person-name">{{ person.name }}</Link>
                            <span v-else class="font-medium" data-testid="person-name">{{ person.name }}</span>
                            <span v-if="!person.account" class="ml-2 text-caption text-muted-foreground" data-testid="never-signed-in">Never signed in</span>
                            <span v-else-if="person.signsInAs" class="ml-2 text-caption text-muted-foreground" data-testid="signs-in-as">Signs in as {{ person.signsInAs }}</span>
                            <!-- On a phone the billets go under the name. -->
                            <span v-if="person.billet" class="block text-caption text-muted-foreground md:hidden">{{ person.billet }}</span>
                            <span v-for="(secondary, i) in person.secondaryBillets ?? []" :key="`m${i}`" class="block text-caption text-muted-foreground md:hidden">Secondary: {{ secondary }}</span>
                        </TableCell>
                        <TableCell class="hidden px-4 align-top whitespace-normal text-muted-foreground md:table-cell" data-testid="person-billet">
                            {{ person.billet }}
                            <span v-for="(secondary, i) in person.secondaryBillets ?? []" :key="i" class="block text-caption" data-testid="person-secondary-billet">Secondary: {{ secondary }}</span>
                        </TableCell>
                        <TableCell class="px-4 align-top whitespace-normal" data-testid="person-reasons">
                            <span v-if="!person.reasons.length" class="text-muted-foreground" data-testid="no-role">No leadership role</span>
                            <span v-else class="flex flex-wrap gap-1.5">
                                <StatusLabel v-for="(r, i) in person.reasons" :key="i" :tone="TONES[r.key] ?? 'neutral'" data-testid="reason">{{ reasonText(r) }}</StatusLabel>
                            </span>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <Pagination v-if="shown.length > 50" v-model:page="page" v-model:per-page="perPage" :sizes="[50, 100, 200]" :total="shown.length" />
        </div>

        <ReasonDialog
            :open="confirming !== null"
            :title="confirming?.undo ? `Show the warning for ${confirming.title} again?` : `Confirm nobody holds ${confirming?.title ?? ''}?`"
            :description="confirming?.undo ? 'The warning comes back while nobody serving holds this title.' : 'Your reason shows instead of the warning while nobody serving holds this title.'"
            :confirm-label="confirming?.undo ? 'Show the warning' : 'Confirm'"
            :pending-label="confirming?.undo ? 'Saving' : 'Confirming'"
            :processing="dialogProcessing"
            :error="dialogError"
            placeholder="Such as: vacant since the S1 reshuffle"
            testid="title-dialog"
            @update:open="(open) => !open && closeDialog()"
            @confirm="sendConfirm"
        />
    </div>
</template>
