<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { PhKey, PhMagnifyingGlass, PhPlus, PhShieldCheck, PhUser } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import ReasonDialog from '@/components/ReasonDialog.vue';
import { toast } from 'vue-sonner';
import { onHttpException } from '@/lib/httpError';
import { forumDate } from '@/lib/forumDate';
import { grantStatus, sortGrants } from '@/lib/grantExpiry';
import { usePageTrail } from '@/composables/usePageTrail';
import GrantExpiryFields from '@/components/settings/GrantExpiryFields.vue';
import StaffGrantsTabs from '@/components/settings/StaffGrantsTabs.vue';

// Story 10.21: the picked Staff grants (variant C "Workspace", by person, with variant A's Admin billets table as its own
// entry in the list). The left list is everyone with access beyond their own billet: the grant holders, the Admins by
// billet and the Regimental HQ staff, each with a dot when something about them needs a look, grants due within a week
// first. The right side is one person's access in full, with Renew, Change end and Revoke in place on each grant; or the
// grant form; or the Admin billets. Non-Admins read the same page without the actions.
//
// Flat grants/units/users lists (mirrors `OrgStructure.vue`'s flat-props pattern). The target user and node pickers are
// SearchSelects over those lists: the whole list is on the page, so the search runs here.
const props = defineProps({
    grants: { type: Array, required: true },
    units: { type: Array, required: true },
    users: { type: Array, required: true },
    // Regimental HQ staff (placed on the regiment node, serving): they read the whole regiment from that placement
    // (#499), read-only. Shown on each one as what their placement gives, not a grant. Sent only to someone acting as Admin.
    regimentalHq: { type: Array, default: () => [] },
    // The approved Admin billets: whoever holds one is an Admin. Each with the names Cav shows now, who holds it, who
    // approved it and when, and whether the viewer holds it (`own`).
    adminViaBillet: { type: Array, default: () => [] },
    // The billets in an Admin billet group waiting for a decision or rejected: the names Cav shows now, the approved
    // ones when they differ (`approvedAs`), whether the group can still make an Admin (`adminGroup`), who holds it, its
    // status, and whether the viewer holds it (`own`).
    adminBillets: { type: Array, default: () => [] },
    isAdmin: { type: Boolean, required: true },
});

// Who can sign in is the second tab, for Admins only; demo mode (a screenshare) leaves it out, as it lists sign-in details.
const page = usePage();
const showTabs = computed(() => props.isAdmin && !page?.props?.features?.demoMode);

// Something about a grant needs a look: it lapses or ends within a week (or has), its holder left, or its unit is inactive.
const needsLook = (grant) => grantStatus(grant).soon || grant.holder_serving === false || !!grant.unit_inactive;

// Everyone with access beyond their own billet, by person. Grant holders come as portal users (a username, such as
// Reyes.M); Admins by billet and Regimental HQ staff as troopers (a display name, such as PFC Reyes.M). All three are keyed
// by cav_id, which the server sends on every side, so someone who is both shows once with all their access even when their
// login and roster names differ. Only a user with no cav_id falls back to the name's last word.
const personKey = (cavId, name) => (cavId != null ? `c:${cavId}` : `n:${String(name ?? '').trim().split(/\s+/).pop().toLowerCase()}`);
const people = computed(() => {
    const byKey = new Map();
    const add = (key, name) => {
        if (!byKey.has(key)) byKey.set(key, { key, name, billet: null, access: [], grants: [], admin: false, own: false, userId: null, hqId: null });

        return byKey.get(key);
    };

    for (const billet of props.adminViaBillet.filter((item) => item.adminGroup)) {
        billet.holders.forEach((holder, index) => {
            const person = add(personKey(billet.holderCavIds?.[index], holder), holder);
            person.admin = true;
            person.own ||= billet.own;
            person.billet ??= billet.title;
            person.access.push(`Admin, by billet (${billet.title || 'Not known yet'})`);
        });
    }
    for (const trooper of props.regimentalHq) {
        const person = add(personKey(trooper.cavId, trooper.name), trooper.name);
        person.billet ??= trooper.billet;
        person.hqId = trooper.id;
        person.access.push('The whole regiment, read-only, by placement on Regimental HQ');
    }
    for (const grant of sortGrants(props.grants)) {
        const person = add(personKey(grant.cav_id, grant.username), grant.username);
        person.userId = grant.user_id;
        person.grants.push(grant);
    }

    // Someone holding an Admin billet that waits for a decision needs a look too.
    const waiting = new Set(
        props.adminBillets
            .filter((billet) => billet.status === 'pending')
            .flatMap((billet) => billet.holders.map((holder, index) => personKey(billet.holderCavIds?.[index], holder))),
    );

    // Test ids keep the user id for a grant holder and the name for anyone else.
    const all = [...byKey.values()].map((person) => ({
        ...person,
        tid: person.userId ? `u:${person.userId}` : `n:${person.name}`,
        flag: person.grants.some(needsLook) || waiting.has(person.key),
    }));

    // As on the picked mockup: the Admins and Regimental HQ first, then the grant holders, those needing a look (grants due
    // within a week) first.
    // The Admins and Regimental HQ read in command order (11DEC26): the CO, XO, Chief of Staff and deputies, the CSM, then
    // the staff by billet.
    const holders = all.filter((person) => person.grants.length);
    const others = all.filter((person) => !person.grants.length).sort((a, b) => commandRank(a.billet) - commandRank(b.billet) || String(a.billet ?? '').localeCompare(String(b.billet ?? '')) || a.name.localeCompare(b.name));

    return [...others, ...holders.filter((person) => person.flag), ...holders.filter((person) => !person.flag)];
});

// Where a billet stands in the regiment's command order, by its name: lower comes first.
const COMMAND_ORDER = [/\bcommanding officer\b/i, /\bexecutive officer\b/i, /^(?!.*deputy).*\bchief of staff\b/i, /\bdeputy chief of staff\b/i, /\bcommand sergeant major\b/i];
function commandRank(billet) {
    const at = COMMAND_ORDER.findIndex((pattern) => pattern.test(billet ?? ''));

    return at === -1 ? COMMAND_ORDER.length : at;
}

const search = ref('');
const shownPeople = computed(() => {
    const term = search.value.trim().toLowerCase();
    if (!term) return people.value;

    return people.value.filter((person) => [person.name, person.billet, ...person.grants.map((grant) => grant.unit_label)].some((text) => text?.toLowerCase().includes(term)));
});

// With nobody holding a grant the list is only the Admins (and Regimental HQ, who read the regiment by placement), so
// its heading says so up top rather than in a note under the list.
const listHeading = computed(() => (people.value.every((item) => item.admin) ? 'Admins' : 'Admins and Regimental HQ'));

const pendingCount = computed(() => props.adminBillets.filter((billet) => billet.status === 'pending').length);

// What the right side shows: a person's key, 'billets' for the Admin billets, or 'new' for the grant form. Until one is
// picked, the first grant holder (the one due soonest), else the grant form for an Admin.
const picked = ref(null);
const view = computed(() => {
    if (picked.value === 'billets' && props.isAdmin) return 'billets';
    if (picked.value === 'new' && props.isAdmin) return 'new';
    if (picked.value && people.value.some((person) => person.key === picked.value)) return picked.value;

    // With no grant yet the page lands on what that means, not on an open form: Grant scope opens it (11DEC26).
    return people.value.find((person) => person.grants.length)?.key ?? null;
});
const person = computed(() => people.value.find((item) => item.key === view.value) ?? null);

function pick(key) {
    picked.value = key;
    acting.value = null;
}

usePageTrail(computed(() => {
    if (view.value === 'billets') return [{ label: 'Admin billets' }];
    if (view.value === 'new') return [{ label: 'Grant scope' }];

    return person.value ? [{ label: person.value.name }] : [];
}));

// The grant form.
const form = useForm({
    user_id: null,
    unit_id: null,
    mode: 'none',
    ends_on: null,
    reason: '',
});

function newGrant(userId = null) {
    form.user_id = userId;
    pick('new');
}

function submitGrant() {
    form.post('/settings/staff-grants', {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onHttpException: onHttpException('The grant was not added', (message) => toast.error(message)),
    });
}

// Renew, Change end and Revoke open in place on the grant's card, one at a time. Each is audited with a reason (AD-16).
// Renew keeps the grant lapsing: with no date it moves on by its period, or to the date picked; picking another end
// there changes the end instead. A refusal shows in the card in plain words, never as Inertia's raw error page.
const acting = ref(null);
const act = reactive({ mode: 'none', ends_on: null, reason: '', errors: {}, processing: false });
const FAILED = { renew: 'The grant was not renewed', edit: 'The end date was not saved', revoke: 'The grant was not revoked' };

function startAct(grant, kind) {
    acting.value = { id: grant.id, kind };
    Object.assign(act, {
        mode: kind === 'renew' ? 'renew' : grant.mode ?? 'none',
        ends_on: kind === 'edit' && grant.expires_at ? grant.expires_at.slice(0, 10) : null,
        reason: '',
        errors: {},
        processing: false,
    });
}

const isActing = (grant, kind) => acting.value?.id === grant.id && acting.value.kind === kind;

function submitAct(grant) {
    const kind = acting.value?.kind;
    if (!kind || act.processing || !act.reason.trim()) return;

    const url = `/settings/staff-grants/${grant.id}`;
    const options = {
        preserveScroll: true,
        onStart: () => (act.processing = true),
        onSuccess: () => (acting.value = null),
        onError: (errors) => (act.errors = errors),
        onHttpException: onHttpException(FAILED[kind], (message) => (act.errors = { http: message })),
        onFinish: () => (act.processing = false),
    };
    act.errors = {};

    if (kind === 'revoke') router.delete(url, { data: { reason: act.reason }, ...options });
    else if (kind === 'renew' && act.mode === 'renew') router.post(`${url}/renew`, { ends_on: act.ends_on || null, reason: act.reason }, options);
    else router.patch(url, { mode: act.mode, ends_on: act.mode === 'none' ? null : act.ends_on, reason: act.reason }, options);
}

const days = (n) => `${n} ${n === 1 ? 'day' : 'days'}`;

// The Admin billets.
const STATUS_LABELS = { pending: 'Waiting for an Admin', rejected: 'Rejected' };

function names(title, group) {
    return [title, group].filter(Boolean).join(' in ') || 'Not known yet';
}

// The names it was approved under: the group only when it moved.
function approvedName(billet) {
    const { title, group } = billet.approvedAs;

    return group && group !== billet.group ? names(title, group) : title || 'Not known yet';
}

function approvedOn(billet) {
    if (!billet.decidedAt) return 'Not known';

    return billet.decidedBy ? `${forumDate(billet.decidedAt)} by ${billet.decidedBy}` : forumDate(billet.decidedAt);
}

// Deciding an Admin billet is audited with a reason, asked for in the app's own dialog. `confirming` is the action the
// dialog is open for. A refusal, whether a validation error or an HTTP one (403, 419, 429, 5xx), shows inside the dialog.
const confirming = ref(null);
const dialogError = ref(null);
const dialogProcessing = ref(false);

function closeDialog() {
    if (!dialogProcessing.value) confirming.value = null;
}

function decideBillet(billet, approve, revoke = false) {
    const name = billet.title || 'this billet';
    const verb = approve ? 'Approve' : revoke ? 'Revoke' : 'Reject';

    dialogError.value = null;
    confirming.value = {
        title: `${verb} ${name} as an Admin billet?`,
        description: approve ? 'Whoever holds it is an Admin while they hold it and serve.' : 'Whoever holds it stops being an Admin by this billet from their next page load.',
        confirmLabel: verb,
        pendingLabel: approve ? 'Approving' : revoke ? 'Revoking' : 'Rejecting',
        destructive: !approve,
        failed: 'The decision was not saved',
        send: (reason, options) => router.post(`/settings/staff-grants/admin-billets/${billet.id}/${approve ? 'approve' : 'reject'}`, { reason }, options),
        fieldError: (errors) => errors.adminBillet ?? errors.reason,
    };
}

function confirmDialog(reason) {
    const action = confirming.value;
    if (!action || dialogProcessing.value) return;

    dialogError.value = null;
    action.send(reason, {
        preserveScroll: true,
        onStart: () => (dialogProcessing.value = true),
        onSuccess: () => (confirming.value = null),
        onError: (errors) => (dialogError.value = action.fieldError(errors) ?? Object.values(errors)[0] ?? `${action.failed}. Try again.`),
        onHttpException: onHttpException(action.failed, (message) => (dialogError.value = message)),
        onFinish: () => (dialogProcessing.value = false),
    });
}

const entryClass = (active) => [
    'relative flex w-full items-center gap-2.5 border-b border-border px-4 py-2.5 text-left text-body last:border-b-0 hover:bg-muted/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset',
    active ? 'bg-primary/10 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary' : '',
];
</script>

<template>
    <Head title="Staff grants · 7Cav Leadership Portal" />

    <div class="max-w-[1200px]" data-testid="staff-grants-page">
        <PageHeader title="Staff grants">
            <template #meta>Who can see and act on more than their own billet gives them.</template>
            <template v-if="isAdmin" #actions>
                <Button variant="primary" data-testid="new-grant" @click="newGrant()"><PhPlus aria-hidden="true" />Grant scope</Button>
            </template>
            <template v-if="showTabs" #tabs>
                <StaffGrantsTabs current="grants" />
            </template>
        </PageHeader>

        <div class="grid items-start gap-5 lg:grid-cols-[300px_minmax(0,1fr)]">
            <!-- The people, then the Admin billets. -->
            <Card class="gap-0 overflow-hidden py-0">
                <nav aria-label="People with access" data-testid="people-list">
                    <div class="border-b border-border p-2">
                        <Label for="people-search" class="sr-only">Search people</Label>
                        <div class="relative">
                            <PhMagnifyingGlass class="absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                            <Input id="people-search" v-model="search" type="search" placeholder="Search by name or unit" class="pl-8" data-testid="people-search" />
                        </div>
                    </div>
                    <p class="border-b border-border bg-muted px-4 py-1.5 text-caption font-semibold text-muted-foreground" data-testid="people-heading">
                        <template v-if="!grants.length && people.length">{{ listHeading }} · {{ shownPeople.length }}</template>
                        <template v-else>{{ shownPeople.length }} {{ shownPeople.length === 1 ? 'person' : 'people' }}</template>
                    </p>
                    <ul>
                        <li v-for="item in shownPeople" :key="item.key">
                            <button
                                type="button"
                                :class="entryClass(item.key === view)"
                                :aria-current="item.key === view ? 'page' : undefined"
                                :data-testid="`person-${item.tid}`"
                                @click="pick(item.key)"
                            >
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-center gap-1.5 font-medium">
                                        {{ item.name }}
                                        <PhShieldCheck v-if="item.admin" class="size-3.5 text-muted-foreground" aria-label="Admin" :data-testid="`person-admin-${item.tid}`" />
                                    </span>
                                    <span class="block truncate text-caption text-muted-foreground">
                                        {{ item.grants.length ? `${item.grants.length} ${item.grants.length === 1 ? 'grant' : 'grants'} · ${item.grants[0].unit_label}` : item.billet || 'Regimental HQ' }}
                                    </span>
                                </span>
                                <span v-if="item.flag" class="size-2 shrink-0 rounded-full bg-warning" :data-testid="`person-flag-${item.tid}`">
                                    <span class="sr-only">Needs a look</span>
                                </span>
                            </button>
                        </li>
                    </ul>
                    <p v-if="search && !shownPeople.length" class="px-4 py-3 text-compact text-muted-foreground">Nobody matches that search.</p>

                    <template v-if="isAdmin">
                        <p class="border-y border-border bg-muted px-4 py-1.5 text-caption font-semibold text-muted-foreground">Admins</p>
                        <button type="button" :class="entryClass(view === 'billets')" :aria-current="view === 'billets' ? 'page' : undefined" data-testid="admin-billets-entry" @click="pick('billets')">
                            <PhShieldCheck class="size-4 text-muted-foreground" aria-hidden="true" />
                            <span class="flex-1">
                                <span class="block font-medium">Admin billets</span>
                                <span class="block text-caption text-muted-foreground">{{ adminViaBillet.length }} approved</span>
                            </span>
                            <span v-if="pendingCount" class="rounded-full bg-warning/15 px-2 text-caption font-semibold text-warning" data-testid="admin-billets-waiting">
                                {{ pendingCount }} waiting
                            </span>
                        </button>
                    </template>
                </nav>
            </Card>

            <!-- The Admin billets: waiting for a decision, then the approved ones. -->
            <section v-if="view === 'billets'" aria-label="Admin billets" class="min-w-0 space-y-8">
                <section data-testid="admin-billets" aria-labelledby="waiting-heading">
                    <h2 id="waiting-heading" class="mb-2 text-section font-semibold">Waiting for a decision</h2>
                    <Card v-if="adminBillets.length" class="gap-0 overflow-hidden py-0">
                        <Table class="text-body">
                            <TableHeader>
                                <TableRow class="hover:bg-transparent">
                                    <TableHead class="px-4">Billet</TableHead>
                                    <TableHead class="px-4">Held by</TableHead>
                                    <TableHead class="px-4">Status</TableHead>
                                    <TableHead class="w-[200px] px-4"><span class="sr-only">Actions</span></TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="billet in adminBillets" :key="billet.id" class="h-14" :data-testid="`admin-billet-${billet.id}`">
                                    <TableCell class="px-4 whitespace-normal">
                                        <p class="flex flex-wrap items-center gap-1.5 font-medium">
                                            {{ billet.title || 'Not known yet' }}
                                            <Badge v-if="billet.approvedAs" variant="warn" :data-testid="`admin-billet-renamed-${billet.id}`">Renamed</Badge>
                                            <Badge v-if="!billet.adminGroup" variant="warn" :data-testid="`admin-billet-not-admin-${billet.id}`">
                                                Not an Admin billet
                                                <span class="sr-only">. It cannot be approved while the billet is in this group.</span>
                                            </Badge>
                                        </p>
                                        <p class="text-caption text-muted-foreground">
                                            <span v-if="billet.group" :data-testid="`admin-billet-group-${billet.id}`">{{ billet.group }}</span>
                                            <template v-if="billet.group && billet.approvedAs"> · </template>
                                            <span v-if="billet.approvedAs" :data-testid="`admin-billet-approved-as-${billet.id}`">approved as {{ approvedName(billet) }}</span>
                                        </p>
                                    </TableCell>
                                    <TableCell class="px-4">{{ billet.holders.length ? billet.holders.join(', ') : 'Vacant' }}</TableCell>
                                    <TableCell class="px-4">
                                        <StatusLabel :tone="billet.status === 'pending' ? 'warn' : 'neutral'" :data-testid="`admin-billet-status-${billet.id}`">{{ STATUS_LABELS[billet.status] ?? billet.status }}</StatusLabel>
                                        <p v-if="billet.status === 'rejected' && billet.decidedAt" class="mt-0.5 text-caption text-muted-foreground">Rejected {{ approvedOn(billet) }}</p>
                                    </TableCell>
                                    <TableCell class="px-4 text-right whitespace-nowrap">
                                        <span v-if="billet.own" class="text-caption text-muted-foreground" :data-testid="`admin-billet-own-${billet.id}`">Your billet</span>
                                        <span v-else class="inline-flex gap-1">
                                            <Button v-if="billet.adminGroup" variant="secondary" size="sm" :data-testid="`admin-billet-approve-${billet.id}`" @click="decideBillet(billet, true)">Approve</Button>
                                            <Button v-if="billet.status !== 'rejected'" variant="ghost" size="sm" :data-testid="`admin-billet-reject-${billet.id}`" @click="decideBillet(billet, false)">Reject</Button>
                                        </span>
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </Card>
                    <EmptyState v-else title="No billet is waiting" data-testid="admin-billets-empty">
                        No billet is waiting for a decision. The org import lists every Regimental HQ, S6 1IC and S6 2IC billet here.
                    </EmptyState>
                </section>

                <section data-testid="admin-via-billet" aria-labelledby="admins-heading">
                    <h2 id="admins-heading" class="text-section font-semibold">Admins by billet</h2>
                    <p class="mb-2 text-body text-muted-foreground">Whoever holds one of these billets is an Admin while they hold it and serve.</p>
                    <Card v-if="adminViaBillet.length" class="gap-0 overflow-hidden py-0">
                        <Table class="text-body">
                            <TableHeader>
                                <TableRow class="hover:bg-transparent">
                                    <TableHead class="px-4">Billet</TableHead>
                                    <TableHead class="px-4">Held by</TableHead>
                                    <TableHead class="px-4">Approved</TableHead>
                                    <TableHead class="w-[120px] px-4"><span class="sr-only">Actions</span></TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="billet in adminViaBillet" :key="billet.id" class="h-14" :data-testid="`admin-via-billet-${billet.id}`">
                                    <TableCell class="px-4 whitespace-normal">
                                        <p class="flex flex-wrap items-center gap-1.5 font-medium">
                                            {{ billet.title || 'Not known yet' }}
                                            <Badge v-if="billet.approvedAs" variant="warn" :data-testid="`admin-via-billet-renamed-${billet.id}`">Renamed</Badge>
                                            <Badge v-if="!billet.adminGroup" variant="warn" :data-testid="`admin-via-billet-not-admin-${billet.id}`">
                                                Not an Admin billet
                                                <span class="sr-only">. Its holders are not Admins while the billet is in this group.</span>
                                            </Badge>
                                        </p>
                                        <p class="text-caption text-muted-foreground">
                                            <span v-if="billet.group" :data-testid="`admin-via-billet-group-${billet.id}`">{{ billet.group }}</span>
                                            <template v-if="billet.group && billet.approvedAs"> · </template>
                                            <span v-if="billet.approvedAs" :data-testid="`admin-via-billet-approved-as-${billet.id}`">approved as {{ approvedName(billet) }}</span>
                                        </p>
                                    </TableCell>
                                    <TableCell class="px-4">{{ billet.holders.length ? billet.holders.join(', ') : 'Vacant' }}<span v-if="billet.own" class="text-muted-foreground"> (you)</span></TableCell>
                                    <TableCell class="px-4 text-compact text-muted-foreground" :data-testid="`admin-via-billet-approved-${billet.id}`">{{ approvedOn(billet) }}</TableCell>
                                    <TableCell class="px-4 text-right whitespace-nowrap">
                                        <span v-if="billet.own" class="text-caption text-muted-foreground" :data-testid="`admin-via-billet-own-${billet.id}`">Your own</span>
                                        <Button v-else variant="ghost" size="sm" :data-testid="`admin-via-billet-revoke-${billet.id}`" @click="decideBillet(billet, false, true)">Revoke</Button>
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </Card>
                    <EmptyState v-else title="No Admin billets yet" data-testid="admin-via-billet-empty">
                        No billet is approved yet. Approve one above to make whoever holds it an Admin.
                    </EmptyState>
                </section>
            </section>

            <!-- Granting. -->
            <Card v-else-if="view === 'new'" class="min-w-0 gap-0 px-6 py-5" aria-labelledby="grant-heading">
                <h2 id="grant-heading" class="text-section font-semibold">Grant scope</h2>
                <p class="mb-4 text-compact text-muted-foreground">For a staff department officer or a dual-hatted leader whose billet does not reach the unit.</p>
                <form data-testid="grant-form" class="grid max-w-[600px] gap-4 sm:grid-cols-2" @submit.prevent="submitGrant">
                    <div class="grid content-start gap-1.5">
                        <Label for="grant-user" class="text-compact font-semibold">Staff member</Label>
                        <SearchSelect
                            id="grant-user"
                            v-model="form.user_id"
                            :options="users.map((user) => ({ value: user.id, label: user.username }))"
                            placeholder="Search by name"
                            search-placeholder="Search users"
                            empty-text="No user matches that search."
                            testid="grant-user_id"
                            :invalid="!!form.errors.user_id"
                        />
                        <p v-if="form.errors.user_id" class="text-caption text-destructive" data-testid="error-user_id">{{ form.errors.user_id }}</p>
                    </div>

                    <div class="grid content-start gap-1.5">
                        <Label for="grant-unit" class="text-compact font-semibold">Scope over</Label>
                        <SearchSelect
                            id="grant-unit"
                            v-model="form.unit_id"
                            :options="units.map((unit) => ({ value: unit.id, label: unit.label }))"
                            placeholder="Search units"
                            search-placeholder="Search units"
                            empty-text="No unit matches that search."
                            testid="grant-unit_id"
                            :invalid="!!form.errors.unit_id"
                            content-class="w-96 max-w-[calc(100vw-2rem)]"
                        />
                        <p v-if="form.errors.unit_id" class="text-caption text-destructive" data-testid="error-unit_id">{{ form.errors.unit_id }}</p>
                    </div>

                    <div class="grid content-start gap-3">
                        <GrantExpiryFields v-model:mode="form.mode" v-model:ends-on="form.ends_on" id-prefix="grant" :errors="form.errors" />
                    </div>

                    <div class="grid content-start gap-1.5">
                        <Label for="grant-reason" class="text-compact font-semibold">Reason</Label>
                        <Input id="grant-reason" v-model="form.reason" data-testid="grant-reason" placeholder="For the audit log" :aria-invalid="!!form.errors.reason" />
                        <p v-if="form.errors.reason" class="text-caption text-destructive" data-testid="error-reason">{{ form.errors.reason }}</p>
                    </div>

                    <div class="sm:col-span-2">
                        <Button variant="primary" type="submit" data-testid="submit-grant" :disabled="form.processing || !form.reason.trim()">Grant scope</Button>
                    </div>
                </form>
            </Card>

            <!-- One person. -->
            <Card v-else-if="person" class="min-w-0 gap-0 py-0" data-testid="person-panel" aria-labelledby="person-heading">
                <header class="flex items-start gap-3 border-b border-border px-6 py-4">
                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground"><PhUser class="size-4" aria-hidden="true" /></span>
                    <div class="min-w-0">
                        <h2 id="person-heading" class="text-heading font-semibold">{{ person.name }}<span v-if="person.own" class="font-normal text-muted-foreground"> (you)</span></h2>
                        <p v-if="person.billet" class="text-compact text-muted-foreground">{{ person.billet }}</p>
                    </div>
                </header>

                <div class="px-6 py-4" data-testid="person-billet">
                    <h3 class="mb-2 text-compact font-semibold text-muted-foreground">From their billet</h3>
                    <ul v-if="person.access.length" class="space-y-1 text-body">
                        <li v-for="line in person.access" :key="line" :data-testid="line.startsWith('The whole regiment') ? `regimental-hq-${person.hqId}` : undefined">{{ line }}</li>
                    </ul>
                    <p v-else class="text-body text-muted-foreground">Their own billet's scope, as everywhere in the portal.</p>
                </div>

                <div class="border-t border-border px-6 py-4">
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="text-compact font-semibold text-muted-foreground">Granted</h3>
                        <Button v-if="isAdmin && person.userId" variant="link" size="sm" data-testid="add-grant" @click="newGrant(person.userId)">Add a grant</Button>
                    </div>

                    <div class="space-y-3">
                        <article v-for="grant in person.grants" :key="grant.id" class="rounded-md border border-border px-4 py-3" :data-testid="`grant-row-${grant.id}`">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="flex flex-wrap items-center gap-1.5 font-semibold">
                                        {{ grant.unit_label }}
                                        <!-- The unit is deactivated: the grant gives no scope until it is reactivated. -->
                                        <Badge v-if="grant.unit_inactive" variant="warn" :data-testid="`unit-inactive-${grant.id}`">
                                            Inactive unit
                                            <span class="sr-only">. This grant gives no scope while its unit is inactive.</span>
                                        </Badge>
                                        <!-- A grant only counts while its holder serves; a lapsed one stays listed so an Admin can revoke it on the record. -->
                                        <Badge v-if="grant.holder_serving === false" variant="warn" :data-testid="`lapsed-${grant.id}`">
                                            Lapsed: not serving
                                            <span class="sr-only">. This grant gives no scope while its holder is not on a serving Cav roster.</span>
                                        </Badge>
                                    </p>
                                    <p v-if="grant.created_at" class="text-compact text-muted-foreground">Granted {{ forumDate(grant.created_at) }}</p>
                                </div>
                                <span :data-testid="`grant-status-${grant.id}`">
                                    <StatusLabel v-if="grantStatus(grant).label" :tone="grantStatus(grant).tone">{{ grantStatus(grant).label }}</StatusLabel>
                                    <StatusLabel v-else>No end</StatusLabel>
                                </span>
                            </div>

                            <!-- Renew or change the end, in place. -->
                            <form
                                v-if="isAdmin && (isActing(grant, 'renew') || isActing(grant, 'edit'))"
                                class="mt-3 grid max-w-[520px] gap-3 border-t border-border pt-3"
                                data-testid="edit-form"
                                @submit.prevent="submitAct(grant)"
                            >
                                <p v-if="acting.kind === 'renew'" class="text-compact">
                                    With no date it moves on by {{ days(grant.renew_every_days) }}{{ grant.past_end ? ' from today and works again at once' : '' }}. Or pick the date it lapses next.
                                </p>
                                <GrantExpiryFields v-model:mode="act.mode" v-model:ends-on="act.ends_on" id-prefix="edit" :errors="act.errors" />
                                <div class="grid gap-1.5">
                                    <Label for="edit-reason" class="text-compact font-semibold">Reason</Label>
                                    <Input id="edit-reason" v-model="act.reason" data-testid="edit-reason" placeholder="For the audit log" :aria-invalid="!!act.errors.reason" />
                                    <p v-if="act.errors.reason || act.errors.http" class="text-caption text-destructive" data-testid="edit-error">{{ act.errors.reason ?? act.errors.http }}</p>
                                </div>
                                <div class="flex gap-2">
                                    <Button variant="primary" size="sm" type="submit" data-testid="submit-edit" :disabled="act.processing || !act.reason.trim()">
                                        {{ acting.kind === 'renew' && act.mode === 'renew' ? 'Renew grant' : 'Save end date' }}
                                    </Button>
                                    <Button type="button" variant="ghost" size="sm" data-testid="cancel-edit" @click="acting = null">Cancel</Button>
                                </div>
                            </form>

                            <!-- Revoke, in place. -->
                            <form v-else-if="isAdmin && isActing(grant, 'revoke')" class="mt-3 grid gap-2 border-t border-border pt-3" data-testid="revoke-form" @submit.prevent="submitAct(grant)">
                                <p class="text-compact">They lose {{ grant.unit_label }} from their next page load. Their own billet's scope stays.</p>
                                <div class="grid max-w-[440px] gap-1.5">
                                    <Label for="revoke-reason" class="text-compact font-semibold">Reason</Label>
                                    <Input id="revoke-reason" v-model="act.reason" data-testid="revoke-reason" placeholder="For the audit log" :aria-invalid="!!act.errors.reason" />
                                    <p v-if="act.errors.reason || act.errors.http" class="text-caption text-destructive" data-testid="revoke-error">{{ act.errors.reason ?? act.errors.http }}</p>
                                </div>
                                <div class="mt-1 flex gap-2">
                                    <Button variant="danger" size="sm" type="submit" data-testid="submit-revoke" :disabled="act.processing || !act.reason.trim()">Revoke grant</Button>
                                    <Button type="button" variant="ghost" size="sm" data-testid="cancel-revoke" @click="acting = null">Cancel</Button>
                                </div>
                            </form>

                            <div v-else-if="isAdmin" class="mt-2 flex flex-wrap gap-1">
                                <Button
                                    v-if="grant.mode === 'renew'"
                                    size="sm"
                                    :variant="grantStatus(grant).soon ? 'secondary' : 'ghost'"
                                    :data-testid="`renew-${grant.id}`"
                                    @click="startAct(grant, 'renew')"
                                >
                                    Renew {{ days(grant.renew_every_days) }}
                                </Button>
                                <Button size="sm" variant="ghost" :data-testid="`edit-${grant.id}`" @click="startAct(grant, 'edit')">Change end</Button>
                                <Button size="sm" variant="ghost" :data-testid="`revoke-${grant.id}`" @click="startAct(grant, 'revoke')">Revoke</Button>
                            </div>
                        </article>
                    </div>
                    <p v-if="!person.grants.length" class="text-body text-muted-foreground">None.</p>
                </div>
            </Card>

            <EmptyState v-else :icon="PhKey" title="No staff grants yet" data-testid="grants-empty">
                <template v-if="isAdmin">Nobody has scope beyond their own billet yet. Grant scope gives a staff officer or a dual-hatted leader a unit their billet does not reach.</template>
                <template v-else>An Admin can grant staff scope over a unit here.</template>
            </EmptyState>
        </div>

        <ReasonDialog
            :open="confirming !== null"
            :title="confirming?.title ?? ''"
            :description="confirming?.description ?? null"
            :confirm-label="confirming?.confirmLabel ?? 'Confirm'"
            :pending-label="confirming?.pendingLabel ?? null"
            :destructive="confirming?.destructive ?? false"
            :processing="dialogProcessing"
            :error="dialogError"
            testid="staff-grants-dialog"
            @update:open="(open) => !open && closeDialog()"
            @confirm="confirmDialog"
        />
    </div>
</template>
