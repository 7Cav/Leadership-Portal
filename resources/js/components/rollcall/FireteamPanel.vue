<script setup>
import { computed, ref } from 'vue';
import RankInsignia from '@/components/RankInsignia.vue';
import { PhBuildings, PhCaretDown, PhCircleNotch, PhPlus, PhUsersFour } from '@phosphor-icons/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { ALPHABETS, ROLE_LABELS, fireteamLetters, fireteamNames, leadsFireteam, letterName, nextFireteamLetter } from '@/lib/fireteams';
import { postJson } from '@/lib/postJson';
import { fullName } from '@/lib/rollcall';

// The rollcall's fireteam controls (the owner's order, 2026-10-16), on the review step above the forum post they order.
// The post lists the SL, then the ASL, then everyone by rank; the section's leaders may show unofficial fireteam leaders
// (FTLs) as well, all above the rest or each above their own fireteam, named by letter in the order they appear. A
// company's command may enforce either choice for every section, and the enforced value shows here, locked, as "Set by
// company"; only the company lets the SL and ASL lead a fireteam. A leader starts a new fireteam (the next free letter,
// or one they pick) and puts anyone in any fireteam; each fireteam keeps its letter. Every change is saved at once and
// the server answers the section's fireteams as they now stand, which the page takes as they are (`updated`).
const props = defineProps({
    sectionId: { type: Number, required: true },
    // The rollcall rows in the order the post lists them: `[{ id, name, rankShort, role, leadsFireteam, fireteamLeaderId, ... }]`.
    troopers: { type: Array, required: true },
    // `{ show, order, slAslLead, alphabet, section: { show, order }, company: { id, designation, show, order, slAslLead } | null,
    // can: { edit, editPolicy } }`.
    fireteams: { type: Object, required: true },
    // False during a view-as preview, which changes nothing.
    editable: { type: Boolean, default: true },
    disabledReason: { type: String, default: null },
});

const emit = defineEmits(['updated']);

const busy = ref(false);
const error = ref(null);
const open = ref(false);
// Bumped when a change is refused, so each select redraws with the value the server still holds.
const revision = ref(0);

const canEdit = computed(() => props.editable && props.fireteams.can.edit);
const canEditPolicy = computed(() => props.editable && props.fireteams.can.editPolicy);
const readOnlyNote = computed(() => {
    if (props.disabledReason) return props.disabledReason;

    return props.fireteams.can.edit ? null : 'Only the leaders who command this section can change its fireteams';
});

const company = computed(() => props.fireteams.company);
const groupingEnforced = computed(() => company.value?.flights !== null && company.value?.flights !== undefined);
const showEnforced = computed(() => company.value?.show !== null && company.value?.show !== undefined);
const orderEnforced = computed(() => company.value?.order !== null && company.value?.order !== undefined);

// Every fireteam leader, the SL or ASL included where the company allows it, in letter order, and the name each
// fireteam goes by.
const letters = computed(() => fireteamLetters(props.troopers));
const ftls = computed(() => props.troopers.filter(leadsFireteam).sort((a, b) => letters.value.get(a.id) - letters.value.get(b.id)));
const names = computed(() => fireteamNames(props.troopers, props.fireteams));
const alphabet = computed(() => props.fireteams.alphabet ?? 'nato');
const nextName = computed(() => letterName(nextFireteamLetter(props.troopers), alphabet.value));
const membersOf = (ftl) => props.troopers.filter((trooper) => trooper.fireteamLeaderId === ftl.id).length;
const commands = (trooper) => trooper.role === 'sl' || trooper.role === 'asl';
// The SL and ASL get a select only where the company lets them lead a fireteam; they are never a member of one.
const selectable = (trooper) => !commands(trooper) || props.fireteams.slAslLead;
const teamLabel = (ftl) => `${names.value.get(ftl.id) ?? 'Fireteam'} (${fullName(ftl)})`;

const summary = computed(() => {
    if (!props.fireteams.show) return 'The post lists the SL, then the ASL, then everyone by rank.';
    if (props.fireteams.order === 'by_fireteam') return 'The post lists the SL, the ASL, then each fireteam leader above their fireteam, then everyone else, each by rank.';

    return 'The post lists the SL, the ASL, then the fireteam leaders, then everyone else, each by rank.';
});

// A trooper's choice in their select: '' (no fireteam), 'ftl', or 'member:<leader id>'.
const valueOf = (trooper) => (leadsFireteam(trooper) ? 'ftl' : trooper.fireteamLeaderId ? `member:${trooper.fireteamLeaderId}` : '');

// Anyone but the SL and ASL can join any fireteam but their own, whichever way the post lists them.
const teamsFor = (trooper) => (commands(trooper) ? [] : ftls.value.filter((ftl) => ftl.id !== trooper.id));
const leaderOption = (trooper) => (leadsFireteam(trooper) ? `Leads ${names.value.get(trooper.id)}` : `Leads a new fireteam, ${nextName.value}`);

// Starting a fireteam: its letter (the first free one unless the leader picks another) and who leads it, anyone who
// leads none yet.
const creating = ref(false);
const newLetter = ref('');
const newLeader = ref('');
const freeLetters = computed(() => {
    const taken = new Set(letters.value.values());
    const all = ALPHABETS[alphabet.value] ?? ALPHABETS.nato;

    return all.map((name, index) => ({ index, name })).filter(({ index }) => !taken.has(index));
});
const candidates = computed(() => props.troopers.filter((trooper) => selectable(trooper) && !leadsFireteam(trooper)));

function startFireteam() {
    newLetter.value = String(nextFireteamLetter(props.troopers));
    newLeader.value = '';
    creating.value = true;
    open.value = true;
}

async function createFireteam() {
    if (!canEdit.value || newLeader.value === '') return;
    await send('', { trooper_id: Number(newLeader.value), role: 'ftl', leader_id: null, team: Number(newLetter.value) });
    if (!error.value) creating.value = false;
}

async function send(path, body) {
    if (busy.value) return;
    busy.value = true;
    error.value = null;
    try {
        const result = await postJson(`/rollcall/${props.sectionId}/fireteams${path}`, body).catch(unreachable);
        if (result.ok && result.data?.fireteams) emit('updated', result.data);
        else {
            error.value = messageFor(result);
            revision.value++;
        }
    } finally {
        busy.value = false;
    }
}

function setRole(trooper, value) {
    if (!canEdit.value || value === valueOf(trooper)) return;
    const [role, leader] = value.split(':');
    send('', { trooper_id: trooper.id, role: role || null, leader_id: leader ? Number(leader) : null });
}

// Switching the section to flights (17DEC26): the page then shows the flight controls in place of these.
const setGrouping = (flights) => canEdit.value && !groupingEnforced.value && flights !== Boolean(props.fireteams.flights) && send('/options', { flights });
const setShow = (show) => canEdit.value && !showEnforced.value && show !== props.fireteams.show && send('/options', { show });
const setOrder = (order) => canEdit.value && !orderEnforced.value && order !== props.fireteams.order && send('/options', { order });

// The whole policy goes each time: `show` true, false or null (each section chooses), `order` 'leaders_first' or null,
// and whether the SL and ASL may lead a fireteam.
const POLICY_SHOW = { '': null, shown: true, hidden: false };
const policyShowValue = computed(() => (company.value?.show === true ? 'shown' : company.value?.show === false ? 'hidden' : ''));

function setPolicy(field, raw) {
    if (!canEditPolicy.value) return;
    const policy = { show: company.value.show ?? null, order: company.value.order ?? null, sl_asl_lead: company.value.slAslLead ?? false, flights: company.value.flights ?? null };
    if (field === 'show') policy.show = POLICY_SHOW[raw] ?? null;
    if (field === 'flights') policy.flights = { yes: true, no: false }[raw] ?? null;
    if (field === 'order') policy.order = raw || null;
    if (field === 'sl_asl_lead') policy.sl_asl_lead = raw === 'yes';
    send('/policy', policy);
}

const segment =
    'inline-flex h-[26px] items-center gap-1.5 rounded-sm px-2.5 text-caption font-medium text-muted-foreground aria-pressed:bg-card aria-pressed:text-foreground aria-pressed:shadow-[0_0_0_1px_var(--border)] disabled:cursor-not-allowed disabled:opacity-60';
</script>

<template>
    <section aria-labelledby="fireteams-title" class="mt-5 rounded-lg border border-border bg-card text-compact" data-testid="fireteams">
        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-4 pt-3.5">
            <h3 id="fireteams-title" class="flex items-center gap-2 font-semibold">
                <PhUsersFour class="size-4 text-muted-foreground" aria-hidden="true" />Order and fireteams
            </h3>
            <PhCircleNotch v-if="busy" class="size-3.5 animate-spin text-muted-foreground" aria-label="Saving" />
            <span v-if="readOnlyNote" class="ml-auto text-caption text-muted-foreground" data-testid="fireteams-read-only">{{ readOnlyNote }}</span>
        </div>
        <p class="px-4 pt-0.5 text-caption text-muted-foreground" data-testid="fireteams-summary">{{ summary }}</p>

        <div class="flex flex-wrap items-center gap-x-5 gap-y-2.5 px-4 pt-3">
            <div class="flex flex-wrap items-center gap-2">
                <span id="fireteams-grouping-label" class="text-caption text-muted-foreground">Group by</span>
                <div class="inline-flex gap-0.5 rounded-md bg-muted p-0.5" role="group" aria-labelledby="fireteams-grouping-label" data-testid="fireteams-grouping">
                    <button
                        v-for="option in [{ value: false, label: 'Fireteams' }, { value: true, label: 'Flights' }]"
                        :key="option.label"
                        type="button"
                        :class="segment"
                        :aria-pressed="Boolean(fireteams.flights) === option.value"
                        :disabled="!canEdit || groupingEnforced || busy"
                        :title="readOnlyNote ?? undefined"
                        @click="setGrouping(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <span v-if="groupingEnforced" class="text-caption text-muted-foreground">Set by company</span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span id="fireteams-show-label" class="text-caption text-muted-foreground">Fireteam leaders</span>
                <div class="inline-flex gap-0.5 rounded-md bg-muted p-0.5" role="group" aria-labelledby="fireteams-show-label" data-testid="fireteams-show">
                    <button
                        v-for="option in [{ value: false, label: 'Hidden' }, { value: true, label: 'Shown' }]"
                        :key="option.label"
                        type="button"
                        :class="segment"
                        :aria-pressed="fireteams.show === option.value"
                        :disabled="!canEdit || showEnforced || busy"
                        :title="readOnlyNote ?? undefined"
                        @click="setShow(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <span v-if="showEnforced" class="text-caption text-muted-foreground" data-testid="fireteams-show-enforced">Set by company</span>
            </div>

            <div v-if="fireteams.show" class="flex flex-wrap items-center gap-2">
                <span id="fireteams-order-label" class="text-caption text-muted-foreground">List them</span>
                <div class="inline-flex gap-0.5 rounded-md bg-muted p-0.5" role="group" aria-labelledby="fireteams-order-label" data-testid="fireteams-order">
                    <button
                        v-for="option in [{ value: 'leaders_first', label: 'All above the rest' }, { value: 'by_fireteam', label: 'Above their fireteam' }]"
                        :key="option.value"
                        type="button"
                        :class="segment"
                        :aria-pressed="fireteams.order === option.value"
                        :disabled="!canEdit || orderEnforced || busy"
                        :title="readOnlyNote ?? undefined"
                        @click="setOrder(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
                <span v-if="orderEnforced" class="text-caption text-muted-foreground" data-testid="fireteams-order-enforced">Set by company</span>
            </div>
        </div>

        <p v-if="error" role="alert" class="mx-4 mt-3 rounded-md bg-destructive/10 px-2.5 py-1.5 text-destructive" data-testid="fireteams-error">{{ error }}</p>

        <template v-if="fireteams.show">
            <button
                type="button"
                class="mx-4 mt-3 inline-flex items-center gap-1.5 text-caption font-medium text-foreground hover:underline"
                :aria-expanded="open"
                aria-controls="fireteams-list"
                data-testid="fireteams-toggle"
                @click="open = !open"
            >
                <PhCaretDown :class="['size-3.5 transition-transform', open ? '' : '-rotate-90']" aria-hidden="true" />
                {{ canEdit ? 'Choose fireteams' : 'Fireteams' }}
                <span class="text-muted-foreground tabular-nums">{{ ftls.length }}</span>
            </button>
            <div v-show="open" class="mx-4 mt-2 flex flex-wrap items-center gap-1.5" data-testid="fireteams-teams">
                <span
                    v-for="ftl in ftls"
                    :key="ftl.id"
                    class="inline-flex items-center gap-1.5 rounded-md border border-border py-0.5 pr-2 pl-0.5 text-caption"
                    :data-testid="`fireteam-team-${ftl.id}`"
                >
                    <Badge variant="neutral" class="font-normal">{{ names.get(ftl.id) }}</Badge>
                    <span class="truncate">{{ fullName(ftl) }}</span>
                    <span class="text-muted-foreground tabular-nums" :title="`${membersOf(ftl) + 1} in the fireteam`">{{ membersOf(ftl) + 1 }}</span>
                </span>
                <span v-if="!ftls.length" class="text-caption text-muted-foreground">No fireteams yet.</span>
                <Button
                    v-if="canEdit && !creating && freeLetters.length"
                    type="button"
                    variant="ghost"
                    size="xs"
                    :disabled="busy"
                    data-testid="fireteams-new"
                    @click="startFireteam"
                >
                    <PhPlus aria-hidden="true" />New fireteam
                </Button>
            </div>
            <div
                v-if="open && creating"
                class="mx-4 mt-2 flex flex-wrap items-end gap-2 rounded-md bg-muted/50 px-3 py-2.5"
                data-testid="fireteams-create"
            >
                <label class="grid gap-1 text-caption text-muted-foreground">
                    Fireteam
                    <NativeSelect v-model="newLetter" class="w-32" data-testid="fireteams-create-letter">
                        <option v-for="letter in freeLetters" :key="letter.index" :value="String(letter.index)">{{ letter.name }}</option>
                    </NativeSelect>
                </label>
                <label class="grid gap-1 text-caption text-muted-foreground">
                    Led by
                    <NativeSelect v-model="newLeader" class="w-56" data-testid="fireteams-create-leader">
                        <option value="" disabled>Choose a trooper</option>
                        <option v-for="trooper in candidates" :key="trooper.id" :value="String(trooper.id)">{{ fullName(trooper) }}</option>
                    </NativeSelect>
                </label>
                <Button type="button" variant="primary" size="md" :disabled="newLeader === ''" :loading="busy" data-testid="fireteams-create-save" @click="createFireteam">
                    Create fireteam
                </Button>
                <Button type="button" variant="ghost" size="md" :disabled="busy" @click="creating = false">Cancel</Button>
            </div>
            <ul v-show="open" id="fireteams-list" :key="revision" class="mx-2 mt-1.5 divide-y divide-border" data-testid="fireteams-list">
                <li
                    v-for="trooper in troopers"
                    :key="trooper.id"
                    class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-2 py-1.5"
                    :data-testid="`fireteam-${trooper.id}`"
                >
                    <span class="flex min-w-[11rem] flex-1 items-center gap-2">
                        <RankInsignia :rank="trooper.rankShort ?? null" />
                        <span class="truncate">{{ fullName(trooper) }}</span>
                        <Badge v-if="commands(trooper)" variant="neutral" class="shrink-0 font-normal">{{ ROLE_LABELS[trooper.role] }}</Badge>
                        <Badge v-if="names.has(trooper.id)" variant="neutral" class="shrink-0 font-normal" data-testid="fireteam-name">{{ names.get(trooper.id) }}</Badge>
                    </span>
                    <span v-if="!selectable(trooper)" class="shrink-0 text-caption text-muted-foreground">Listed first</span>
                    <div v-else class="w-56 max-w-full shrink-0">
                        <NativeSelect
                            :model-value="valueOf(trooper)"
                            :aria-label="`Fireteam role for ${fullName(trooper)}`"
                            :disabled="!canEdit || busy"
                            :title="readOnlyNote ?? undefined"
                            data-testid="fireteam-role"
                            @update:model-value="(value) => setRole(trooper, value)"
                        >
                            <option value="">No fireteam</option>
                            <option value="ftl">{{ leaderOption(trooper) }}</option>
                            <option v-for="ftl in teamsFor(trooper)" :key="ftl.id" :value="`member:${ftl.id}`">In {{ teamLabel(ftl) }}</option>
                        </NativeSelect>
                    </div>
                </li>
            </ul>
        </template>

        <div v-if="company && canEditPolicy" :key="revision" class="mt-3 border-t border-border px-4 py-3" data-testid="fireteams-policy">
            <p class="flex items-center gap-2 text-caption font-semibold">
                <PhBuildings class="size-4 text-muted-foreground" aria-hidden="true" />Company policy, every section in {{ company.designation }}
            </p>
            <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <label class="grid gap-1 text-caption text-muted-foreground">
                    Fireteams or flights
                    <NativeSelect
                        :model-value="company.flights === true ? 'yes' : company.flights === false ? 'no' : ''"
                        :disabled="busy"
                        data-testid="fireteams-policy-grouping"
                        @update:model-value="(value) => setPolicy('flights', value)"
                    >
                        <option value="">Each section chooses</option>
                        <option value="yes">Flights on every section</option>
                        <option value="no">Fireteams on every section</option>
                    </NativeSelect>
                </label>
                <label class="grid gap-1 text-caption text-muted-foreground">
                    Fireteam leaders
                    <NativeSelect
                        :model-value="policyShowValue"
                        :disabled="busy"
                        data-testid="fireteams-policy-show"
                        @update:model-value="(value) => setPolicy('show', value)"
                    >
                        <option value="">Each section chooses</option>
                        <option value="shown">Shown on every section</option>
                        <option value="hidden">Hidden on every section</option>
                    </NativeSelect>
                </label>
                <label class="grid gap-1 text-caption text-muted-foreground">
                    Order
                    <NativeSelect
                        :model-value="company.order ?? ''"
                        :disabled="busy"
                        data-testid="fireteams-policy-order"
                        @update:model-value="(value) => setPolicy('order', value)"
                    >
                        <option value="">Each section chooses</option>
                        <option value="leaders_first">All fireteam leaders above the rest</option>
                    </NativeSelect>
                </label>
                <label class="grid gap-1 text-caption text-muted-foreground">
                    SL and ASL can lead a fireteam
                    <NativeSelect
                        :model-value="company.slAslLead ? 'yes' : 'no'"
                        :disabled="busy"
                        data-testid="fireteams-policy-sl-asl"
                        @update:model-value="(value) => setPolicy('sl_asl_lead', value)"
                    >
                        <option value="no">No, they stay above the fireteams</option>
                        <option value="yes">Yes, on every section</option>
                    </NativeSelect>
                </label>
            </div>
        </div>
        <div v-else class="pb-3.5" />
    </section>
</template>
