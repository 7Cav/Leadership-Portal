<script setup>
import { computed, onBeforeUnmount, ref, toRef, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { refDebounced } from '@vueuse/core';
import { PhCaretDown, PhCheck, PhCircleNotch, PhCopy, PhFileCode, PhLockSimple, PhPlus } from '@phosphor-icons/vue';
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { previewContext as withNicknameNote, render, sampleContext, templateLegend } from '@/lib/bbcode';
import { rollcallContext } from '@/lib/rollcallBbcode';
import { icsGrammar, icsSample, renderIcs } from '@/lib/icsTemplate';
import { useViewAs } from '@/composables/useViewAs';
import BbcodePreview from '@/components/BbcodePreview.vue';
import TemplateEditor from '@/components/templates/TemplateEditor.vue';
import LineDiff from '@/components/LineDiff.vue';
import EmptyState from '@/components/EmptyState.vue';
import SearchSelect from '@/components/SearchSelect.vue';
import { toast } from 'vue-sonner';
import Notice from '@/components/Notice.vue';
import NoticeStack from '@/components/NoticeStack.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import StatusLabel from '@/components/patterns/StatusLabel.vue';
import { forumDate } from '@/lib/forumDate';
import { onHttpException } from '@/lib/httpError';
import { copyText } from '@/lib/clipboard';

// Story 10.23: the picked Templates (Rework/Templates/Recommended), the list and detail of Org structure and Staff grants.
// On the left the company, whose templates (the company's or a section's own), and the list, the regiment default first,
// with New template and Start from the default under it. On the right the open template: its name with Offer to sections
// and Make company default, and two tabs, Edit (the editor beside the preview, the codes folded under them, a reason and
// Save as version N) and Versions (View, Compare with active, Make active with its reason asked for in place).
//
// Rollcall template authoring (Story 3.5, #375, AD-17). Everything is shaped by `Settings\TemplatesController`. A
// company keeps named templates, the regiment default always shows beside them, and the company's command chooses which
// its sections may use. A section may keep templates of its own, for its rollcall only: choosing one of the company's
// sections lists and edits those instead. A save is always a new version and a rollback only moves the template's
// active pointer: the page has no way to change a version that exists. The server checks who may write on every
// request (`canManage`, `canManageCompany` and `canManageSection` only decide what is shown).
//
// The ICS messages (06DEC26) are templates the same way, in three kinds, on the ICS tab (`artifactType.kind` 'ics'): the
// same lists, versions and rules, with the ICS codes (`codes`, from the server) in the editor and a sample trooper in the
// preview. A section picks its ICS templates on the ICS page.
//
// While someone previews a leader (view-as, 1.13) the editor stays on the page but disabled, with the reason on a
// tooltip, as on the roster: the page explains why it cannot act instead of silently losing the controls.
const props = defineProps({
    // `{ value, label, short, kind }`: the kind open, 'rollcall' or 'ics'.
    artifactType: { type: Object, required: true },
    // Every kind, for the tabs: `[{ value, short, label }]`.
    types: { type: Array, default: () => [] },
    // The codes an ICS message may use, `{ code: what it prints }`; null on the roll call's tab.
    codes: { type: Object, default: null },
    companies: { type: Array, required: true },
    company: { type: Number, default: null },
    // The company's sections the viewer may read, to open one's own templates: `[{ id, designation, name, platoon }]`,
    // and the one open, or null for the company's templates.
    sections: { type: Array, default: () => [] },
    section: { type: Number, default: null },
    // The regiment default first, then the company's own, or the open section's own:
    // `[{ id, name, isRegimentDefault, enabled, isCompanyActive, version }]`.
    templates: { type: Array, default: () => [] },
    // The template open in the editor.
    template: { type: Number, default: null },
    active: { type: Object, default: null },
    history: { type: Array, required: true },
    maxBodyLength: { type: Number, required: true },
    maxNameLength: { type: Number, default: 60 },
    // A template to start from (Story 3.10).
    starter: { type: String, required: true },
    isAdmin: { type: Boolean, required: true },
    // Whether the viewer may edit the open template and roll it back, add and switch the company's templates, and add
    // the open section's.
    canManage: { type: Boolean, default: false },
    canManageCompany: { type: Boolean, default: false },
    canManageSection: { type: Boolean, default: false },
    // The company's sections the viewer could open on the rollcall page, to preview with instead of the sample:
    // `[{ id, designation, name, platoon }]`.
    previewSections: { type: Array, default: () => [] },
});

const isIcs = computed(() => props.artifactType.kind === 'ics');
// The kind open, for every link that stays on this tab. The roll call's is the page's own and needs none.
const typeQuery = () => (isIcs.value ? { type: props.artifactType.value } : {});
const icsTypes = computed(() => props.types.filter((item) => item.value.startsWith('ics_')));
const grammar = computed(() => (isIcs.value && props.codes ? icsGrammar(props.codes) : null));

const form = useForm({
    template_id: props.template,
    body: props.active?.body ?? '',
    reason: '',
});

// Another company or template, or a new active version after a save or rollback, starts the editor from that version's
// text.
watch(
    () => [props.company, props.section, props.template, props.active?.id],
    () => {
        form.template_id = props.template;
        form.body = props.active?.body ?? '';
        form.reset('reason');
        form.clearErrors();
    },
);

// The open template's two tabs. Another template opens on Edit; a rollback keeps Versions open.
const tab = ref('edit');
watch(
    () => [props.company, props.section, props.template, props.artifactType.value],
    () => {
        tab.value = 'edit';
        target.value = null;
    },
);

// Text typed into the editor that is not saved yet: the other company's template would replace it.
const unsaved = computed(() => form.body !== (props.active?.body ?? '') || form.reason.trim() !== '');
// Puts the editor back to the active version's text and clears the reason.
function discard() {
    form.body = props.active?.body ?? '';
    form.reason = '';
    form.clearErrors();
}
// A save is always the next version: one after the newest there is.
const nextVersion = computed(() => Math.max(0, ...props.history.map((version) => version.version)) + 1);
// Redraws the company picker on the company still open when the editor decides to stay.
const pickerKey = ref(0);

function chooseCompany(value) {
    // Asks before dropping a draft, as the report and rollcall pages do when leaving with unsaved changes.
    if (unsaved.value && !window.confirm('Your template changes are not saved. Switch company and lose them?')) {
        pickerKey.value++;

        return;
    }

    router.get('/settings/templates', { ...typeQuery(), company: value }, { preserveScroll: true });
}

// Another kind of template: the roll call's, or one of the ICS kinds, for the same company or section.
function chooseType(value) {
    if (value === props.artifactType.value) return;
    if (unsaved.value && !window.confirm('Your template changes are not saved. Switch and lose them?')) return;

    router.get('/settings/templates', { ...(value === 'rollcall_bbcode' ? {} : { type: value }), ...owner() }, { preserveScroll: true });
}

// Whose templates are listed: the company's, or one of its sections' own. Asks first when the editor holds a draft.
const ownerKey = ref(0);
const owner = () => (props.section === null ? { company: props.company } : { section: props.section });
function chooseOwner(value) {
    if (unsaved.value && !window.confirm('Your template changes are not saved. Switch and lose them?')) {
        ownerKey.value++;

        return;
    }

    router.get('/settings/templates', { ...typeQuery(), ...(value === '' ? { company: props.company } : { section: value }) }, { preserveScroll: true });
}

// The template open in the editor, and opening another, asking first when the editor holds unsaved text.
const openTemplate = computed(() => props.templates.find((item) => item.id === props.template) ?? null);
function openOther(item) {
    if (item.id === props.template) return;
    if (unsaved.value && !window.confirm('Your template changes are not saved. Open another template and lose them?')) return;

    router.get('/settings/templates', { ...typeQuery(), ...owner(), template: item.id }, { preserveScroll: true });
}

// Switching a template on or off for the company's sections, and making one the company's default. Each is one audited
// write; the page reloads its props from the answer.
const busy = ref(null);
function companyWrite(url, data, failed) {
    router.post(url, data, {
        preserveScroll: true,
        onStart: () => {
            busy.value = url;
        },
        onFinish: () => {
            busy.value = null;
        },
        onError: (errors) => toast.error(failed, { description: Object.values(errors)[0] }),
        onHttpException: onHttpException(failed, (message) => toast.error(message)),
    });
}
const switchTemplate = (item) => companyWrite(`/settings/templates/${item.id}/switch`, { enabled: !item.enabled }, 'The template was not switched');
const makeCompanyDefault = (item) => companyWrite(`/settings/templates/${item.id}/company-active`, {}, 'The company default was not changed');

// A new template starts as a copy of the one open (or the starter), under a name, with a reason for the record.
const creating = ref(false);
// A section's goes to the section (`section_id`), a company's to the company.
const createForm = useForm({ company_id: props.company, section_id: props.section, type: props.artifactType.value, name: '', body: '', reason: '' });
function startCreate() {
    createForm.reset();
    createForm.clearErrors();
    creating.value = true;
}
function create() {
    createForm.company_id = props.company;
    createForm.section_id = props.section;
    createForm.type = props.artifactType.value;
    createForm.body = props.active?.body ?? props.starter;
    createForm.post('/settings/templates/new', {
        preserveScroll: true,
        onSuccess: () => {
            creating.value = false;
        },
        onHttpException: onHttpException('The template was not added', (message) => toast.error(message)),
    });
}

function save() {
    form.post('/settings/templates', {
        preserveScroll: true,
        onHttpException: onHttpException('The template was not saved', (message) => toast.error(message)),
    });
}

const { active: previewing, subject: previewSubject } = useViewAs();
// Every write is refused during a preview, so the controls show but stay disabled then.
const readOnlyPreview = computed(() => previewing.value);
const showEditor = computed(() => props.canManage || previewing.value);
// Adding a template to what is open: the company's command for the company, the section's for a section's own.
const showCompanyControls = computed(() => (props.section === null ? props.canManageCompany : props.canManageSection) || previewing.value);
const readOnlyReason = computed(() => `Read-only while viewing as ${previewSubject.value}`);

// A rollback needs its own reason (AD-16): it is asked for in place under the versions, with a labelled field, an inline
// error and a pending state, and the confirm button stays disabled while the request runs so a double-click cannot send
// two.
const target = ref(null);
const reason = ref('');
const activateError = ref(null);
const activating = ref(false);
const reasonBlank = computed(() => reason.value.trim() === '');

function requestActivate(version) {
    target.value = version;
    reason.value = '';
    activateError.value = null;
}

function cancelActivate() {
    if (!activating.value) target.value = null;
}

function confirmActivate() {
    if (reasonBlank.value || activating.value) return;

    activateError.value = null;
    router.post(`/settings/templates/${target.value.id}/activate`, { reason: reason.value.trim() }, {
        preserveScroll: true,
        onStart: () => {
            activating.value = true;
        },
        onSuccess: () => {
            target.value = null;
        },
        onError: (errors) => {
            activateError.value = errors.reason ?? 'The activation failed. Reload the page and try again.';
        },
        onFinish: () => {
            activating.value = false;
        },
    });
}

// Which version's text is open for reading, so whoever edits sees what a rollback would bring back.
const viewing = ref(null);
const toggleView = (version) => {
    viewing.value = viewing.value === version.id ? null : version.id;
};

// Which version is compared line by line with the active one, so whoever edits sees exactly what a rollback would change.
const comparing = ref(null);
const toggleCompare = (version) => {
    comparing.value = comparing.value === version.id ? null : version.id;
};

// Every code the template language accepts, grouped, with what it means and an example (Story 3.10). It is built from the
// lists the parser itself reads (`lib/bbcode.js`, held to the server's by the shared cases), so it cannot list a code
// the save would refuse or miss one it accepts. The codes are strings here because Vue's own template syntax would read
// double braces written in the markup as an interpolation.
const legend = computed(() => grammar.value?.legend ?? templateLegend());
const EXAMPLES = { print: '{{name}}', loop: '{{#troopers}}...{{/troopers}}', inverted: '{{^name}}...{{/name}}' };

// Puts one code on the clipboard, with the same toasts as every other copy button; its button also shows a tick for a
// moment after.
const copiedCode = ref(null);
let copiedTimer = null;
async function copyCode(code) {
    if (!(await copyText(code, 'Code copied', { description: code, failed: 'Could not copy the code', fallback: 'Type it by hand instead.' }))) return;
    copiedCode.value = code;
    clearTimeout(copiedTimer);
    copiedTimer = setTimeout(() => {
        copiedCode.value = null;
    }, 1500);
}
onBeforeUnmount(() => clearTimeout(copiedTimer));

// Clicking a code puts it in the editor at the cursor, in whichever mode is open, in place of any selection, as the
// editor's own code picker does (`TemplateEditor`): a section's open and close tags go around the selection, with the
// cursor between them when nothing is selected. Only someone who may edit the template gets this; anyone else can still
// copy a code.
const editor = ref(null);
const canInsert = computed(() => showEditor.value && !readOnlyPreview.value);
function insertCode(entry) {
    if (canInsert.value) editor.value?.insert(entry);
}

// The template filled with a made-up section (the legend's examples), drawn as the forum shows the post. It follows the
// editor a moment after the editor stops typing, so a long template is not redrawn on every key.
const SAMPLE = sampleContext();
const typedBody = refDebounced(toRef(form, 'body'), 250);
const previewSource = computed(() => (showEditor.value ? typedBody.value : (props.active?.body ?? '')));

// The preview is filled with one of the company's real sections for this week: the first one the viewer can open (the
// first section of the first platoon, as the server orders them) when the page opens, or the one picked. Its rows are
// asked for from the same builder as the rollcall page, and made into the template's values by the same
// `rollcallContext()` the rollcall page uses, so the preview is the post that section would copy now. The sample stays
// for a company with no section the viewer can open, while a section loads, and when it is picked.
const previewWith = ref('');
const realSection = ref(null);
const realState = ref('idle');
let realRequest = 0;

const REAL_FAILURES = {
    forbidden: 'That section is no longer in your scope.',
    missing: 'That section is no longer under this company.',
    signedOut: 'Your session has ended. Sign in again to load the section.',
    error: 'The section could not be loaded. Try again in a moment.',
};

async function loadPreview(id) {
    const request = ++realRequest;
    previewWith.value = id;
    realSection.value = null;
    realState.value = id === '' ? 'idle' : 'loading';
    if (id === '') return;

    try {
        const response = await fetch(`/settings/templates/preview/${id}?company=${props.company}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (request !== realRequest) return;
        if (!response.ok) {
            realState.value = { 403: 'forbidden', 404: 'missing', 401: 'signedOut', 419: 'signedOut' }[response.status] ?? 'error';

            return;
        }
        realSection.value = rollcallContext(await response.json());
        realState.value = 'ready';
    } catch (error) {
        console.error(`Templates: loading section ${id} for the preview failed`, error);
        if (request === realRequest) realState.value = 'error';
    }
}

const choosePreview = (value) => loadPreview(value);
const previewRows = computed(() => props.previewSections.map((section) => ({ value: String(section.id), label: sectionLabel(section) + ', this week' })));
const firstSection = () => (props.previewSections.length ? String(props.previewSections[0].id) : '');

// Another company has other sections, so the preview starts again from that company's first one; a section's own
// templates fill the preview with that section.
watch(
    () => [props.company, props.section],
    () => loadPreview(firstSection()),
);
loadPreview(firstSection());

// A real section with no nickname shows a red note where `{{nickname}}` goes, linking to Org structure; the sample has one.
const previewContext = computed(() => (realState.value === 'ready' ? withNicknameNote(realSection.value) : SAMPLE));
const nicknameHref = computed(() => (realState.value === 'ready' && previewWith.value !== '' ? `/settings/org-structure?unit=${previewWith.value}` : null));
const preview = computed(() => {
    if (previewSource.value.trim() === '') return null;
    // An ICS message is filled in for a made-up trooper, as the ICS page fills it in for each real one.
    if (isIcs.value) return renderIcs(previewSource.value, props.codes ?? {}, icsSample(props.artifactType.value));

    return render(previewSource.value, previewContext.value);
});
const troopersLabel = (count) => `${count} trooper${count === 1 ? '' : 's'}`;
const sectionLabel = (section) => (section.designation === section.name ? section.name : `${section.designation} ${section.name}`);

// Fills the editor with the default template (the starter the server sends), only when asked, so nobody saves
// it unread. It only fills the editor: saving it is still a new version with a reason. When the editor holds edits that
// are not saved, it asks first, since those edits would be lost.
const confirmingStarter = ref(false);
const unsavedEdits = computed(() => form.body !== (props.active?.body ?? '') && form.body !== props.starter);
function useStarter() {
    if (unsavedEdits.value) {
        confirmingStarter.value = true;

        return;
    }
    form.body = props.starter;
}
function confirmStarter() {
    form.body = props.starter;
    confirmingStarter.value = false;
}

// A company with none of its own templates switched on falls back to the regiment default (#375).
const nothingSwitchedOn = computed(() => props.section === null && props.templates.every((item) => item.isRegimentDefault || !item.enabled));
const NO_TEXT_READER = computed(() => (props.section === null ? "The company's command can write it here." : "The section's command can write it here."));
const openSection = computed(() => props.sections.find((item) => item.id === props.section) ?? null);

// Where the open template stands, in words, for the line under its name and the list under the pickers.
const offerText = (item) => {
    if (item.isRegimentDefault) return 'always offered';
    if (props.section !== null) return 'only this section';

    return item.enabled ? 'sections may use it' : 'not offered to sections';
};
const ownerText = computed(() => {
    if (!openTemplate.value) return null;
    if (openTemplate.value.isRegimentDefault) return 'the regiment default';
    if (openSection.value) return `${sectionLabel(openSection.value)}'s own`;

    return openTemplate.value.isCompanyActive ? "the company's own, its default" : "the company's own";
});
// Offer to sections and Make company default: a company's own templates only, for whoever may manage the company.
const companyOwn = computed(() => showCompanyControls.value && props.section === null && openTemplate.value && !openTemplate.value.isRegimentDefault);
// The templates' own codes fold under the editor, closed until asked for.
const codesOpen = ref(false);

const companyLabel = (company) => (company.callsign ? `${company.callsign} ${company.name}` : company.name);
</script>


<template>
    <Head title="Templates · 7Cav Leadership Portal" />

    <div class="flex flex-col" data-testid="templates-page">
        <PageHeader title="Templates" class="!mb-5 !border-b-0 !pb-0">
            <template #meta>
                <span v-if="isIcs" data-testid="ics-intro">
                    The ICS message a section sends a trooper who has just arrived, one for each way they arrive: a new trooper, a re-enlistment and an
                    incoming transfer. A company picks the ones its sections may use.
                </span>
                <span v-else>How each roll call reads on the forum. A company picks the ones its sections may use.</span>
            </template>
            <!-- The kind of template, a small switch at the header's end so the list and the open template keep the page. -->
            <template v-if="types.length" #actions>
                <Tabs :model-value="isIcs ? 'ics' : 'rollcall'" @update:model-value="(value) => chooseType(value === 'ics' ? 'ics_new_trooper' : 'rollcall_bbcode')">
                    <TabsList variant="boxed" aria-label="Kind of template" data-testid="template-tabs">
                        <TabsTrigger value="rollcall" data-testid="template-tab-rollcall">Roll call</TabsTrigger>
                        <TabsTrigger value="ics" data-testid="template-tab-ics">ICS</TabsTrigger>
                    </TabsList>
                </Tabs>
            </template>
        </PageHeader>

        <EmptyState v-if="!companies.length" title="No companies yet" class="max-w-[640px] py-12 [&>p+p]:max-w-[440px]" data-testid="no-companies">
            Templates belong to a company. Import the regiment on Org structure first; until then every roll call uses the regiment default.
            <template #action>
                <Button variant="secondary" as-child><a href="/settings/org-structure">Go to Org structure</a></Button>
            </template>
        </EmptyState>

        <div v-else class="grid items-start gap-5 lg:grid-cols-[280px_minmax(0,1fr)]">
            <!-- The list: the company, whose templates, and the templates themselves. -->
            <nav class="min-w-0 overflow-hidden rounded-md border border-border bg-card text-card-foreground" aria-label="Templates" data-testid="template-list">
                <div v-if="isIcs" class="border-b border-border p-3">
                    <p class="mb-1.5 text-caption font-semibold text-muted-foreground">Message for</p>
                    <div class="flex flex-wrap gap-1.5" data-testid="ics-kinds">
                        <Button
                            v-for="kind in icsTypes"
                            :key="kind.value"
                            type="button"
                            size="sm"
                            :variant="kind.value === artifactType.value ? 'primary' : 'secondary'"
                            :aria-pressed="kind.value === artifactType.value"
                            :title="kind.label"
                            :data-testid="`ics-kind-${kind.value}`"
                            @click="chooseType(kind.value)"
                        >
                            {{ kind.short }}
                        </Button>
                    </div>
                </div>
                <div class="space-y-2.5 border-b border-border p-3">
                    <div class="grid gap-1">
                        <Label for="template-company" class="text-caption font-semibold text-muted-foreground">Company</Label>
                        <SearchSelect
                            id="template-company"
                            :key="pickerKey"
                            testid="company-select"
                            :model-value="String(company)"
                            :options="companies.map((item) => ({ value: String(item.id), label: companyLabel(item) }))"
                            search-placeholder="Search companies"
                            empty-text="No company matches that search."
                            @update:model-value="chooseCompany"
                        />
                    </div>
                    <div v-if="sections.length" class="grid gap-1">
                        <Label for="template-owner" class="text-caption font-semibold text-muted-foreground">Templates of</Label>
                        <SearchSelect
                            id="template-owner"
                            :key="ownerKey"
                            testid="owner-select"
                            :model-value="section === null ? '' : String(section)"
                            :options="sections.map((item) => ({ value: String(item.id), label: sectionLabel(item) }))"
                            any-label="The company"
                            any-value=""
                            search-placeholder="Search sections"
                            empty-text="No section matches that search."
                            @update:model-value="chooseOwner"
                        />
                    </div>
                </div>
                <p v-if="openSection" class="border-b border-border px-4 py-2.5 text-caption text-muted-foreground" data-testid="section-note">
                    <template v-if="isIcs">
                        {{ sectionLabel(openSection) }}'s own ICS templates. Only this section can use them, and its leaders pick one on the ICS page
                        beside the company's and the regiment default.
                    </template>
                    <template v-else>
                        {{ sectionLabel(openSection) }}'s own templates. Only this section's roll call can use them, and its leader picks one there
                        beside the company's and the regiment default.
                    </template>
                </p>
                <ul v-if="templates.length">
                    <li v-for="item in templates" :key="item.id" class="border-b border-border" :data-testid="`template-row-${item.id}`">
                        <button
                            type="button"
                            class="relative flex w-full items-center gap-2 px-4 py-2.5 text-left text-compact outline-none hover:bg-muted/50 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                            :class="item.id === template ? 'bg-primary/8 before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-primary' : ''"
                            :aria-current="item.id === template ? 'true' : undefined"
                            :data-testid="`open-template-${item.id}`"
                            @click="openOther(item)"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium" :class="item.enabled ? '' : 'text-muted-foreground'">{{ item.name }}</span>
                                <span class="block text-caption text-muted-foreground">
                                    <template v-if="item.version">v{{ item.version }} · </template>
                                    <span v-if="!item.enabled" data-testid="badge-off">not offered</span>
                                    <template v-else>{{ offerText(item) }}</template>
                                </span>
                            </span>
                            <StatusLabel v-if="item.isCompanyActive" tone="gold" data-testid="badge-company-default">Company's</StatusLabel>
                            <StatusLabel v-if="item.isRegimentDefault" data-testid="badge-regiment-default">Default</StatusLabel>
                        </button>
                    </li>
                </ul>
                <template v-if="showCompanyControls">
                    <TooltipProvider v-if="readOnlyPreview">
                        <Tooltip>
                            <TooltipTrigger as-child>
                                <button
                                    type="button"
                                    aria-disabled="true"
                                    class="flex w-full cursor-not-allowed items-center gap-2 px-4 py-2.5 text-compact font-medium opacity-60"
                                    data-testid="new-template"
                                    @click.prevent
                                >
                                    <PhLockSimple class="size-4" aria-hidden="true" />New template
                                </button>
                            </TooltipTrigger>
                            <TooltipContent>{{ readOnlyReason }}</TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                    <button
                        v-else
                        type="button"
                        class="flex w-full items-center gap-2 px-4 py-2.5 text-compact font-medium outline-none hover:bg-muted/50 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                        data-testid="new-template"
                        @click="startCreate"
                    >
                        <PhPlus class="size-4" aria-hidden="true" />New template
                    </button>
                </template>
                <button
                    v-if="showEditor && !readOnlyPreview && (section === null || template !== null)"
                    type="button"
                    class="flex w-full items-center gap-2 border-t border-border px-4 py-2.5 text-compact font-medium outline-none hover:bg-muted/50 focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:ring-inset"
                    data-testid="use-starter"
                    @click="useStarter"
                >
                    <PhFileCode class="size-4" aria-hidden="true" />Start from the default
                </button>
                <p v-if="nothingSwitchedOn" class="border-t border-border px-4 py-2.5 text-caption text-muted-foreground" data-testid="nothing-switched-on">
                    Nothing of this company's is switched on, so its sections use the regiment default.
                </p>
            </nav>

            <!-- No template to open: a section with none of its own yet, or a company with none. -->
            <EmptyState
                v-if="!templates.length || (section !== null && template === null)"
                :icon="PhFileCode"
                :title="openSection ? 'This section has no templates of its own yet.' : 'This company has no templates yet.'"
                :data-testid="openSection ? 'no-section-templates' : 'no-templates'"
            >
                <template v-if="openSection">Its roll call uses the company's templates and the regiment default until it has one.</template>
                <template v-else>Its sections use the regiment default until it has one.</template>
                <template v-if="showCompanyControls && !readOnlyPreview" #action>
                    <Button variant="secondary" data-testid="empty-new-template" @click="startCreate"><PhPlus aria-hidden="true" />New template</Button>
                </template>
            </EmptyState>

            <!-- The open template: its name, how it is offered, and Edit and Versions. -->
            <section v-else class="min-w-0 rounded-md border border-border bg-card text-card-foreground" aria-labelledby="open-template-name" data-testid="open-template">
                <header class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-6 pt-4">
                    <div class="min-w-0">
                        <h2 id="open-template-name" class="text-heading font-semibold" data-testid="open-template-name">{{ openTemplate?.name ?? 'Active template' }}</h2>
                        <p class="text-compact text-muted-foreground" data-testid="open-template-meta">
                            <template v-if="active"><span data-testid="active-version">Version {{ active.version }}</span>, active</template>
                            <template v-else>No version yet</template>
                            <template v-if="ownerText"> · {{ ownerText }}</template>
                            <template v-if="openTemplate && !openTemplate.isRegimentDefault && section === null"> · {{ offerText(openTemplate) }}</template>
                        </p>
                    </div>
                    <div v-if="companyOwn" class="flex flex-wrap items-center gap-3">
                        <!-- Only a switched-on template: a switched-off company default is passed over for the regiment's. -->
                        <Button
                            v-if="!openTemplate.isCompanyActive && openTemplate.enabled"
                            variant="secondary"
                            size="sm"
                            :disabled="readOnlyPreview || busy !== null"
                            :title="readOnlyPreview ? readOnlyReason : undefined"
                            :data-testid="`make-default-${openTemplate.id}`"
                            @click="makeCompanyDefault(openTemplate)"
                        >
                            Make company default
                        </Button>
                        <label class="flex items-center gap-2 text-compact" :title="readOnlyPreview ? readOnlyReason : undefined">
                            <Checkbox
                                :model-value="openTemplate.enabled"
                                :disabled="readOnlyPreview || busy !== null"
                                :data-testid="`switch-${openTemplate.id}`"
                                @update:model-value="switchTemplate(openTemplate)"
                            />
                            Offer to sections
                        </label>
                    </div>
                </header>

                <NoticeStack v-if="!active || (openTemplate?.isRegimentDefault && !canManage)" class="mx-6 mt-3">
                    <Notice v-if="!active" tone="info" data-testid="no-active">This template has no text yet. {{ canManage ? 'Write it below.' : NO_TEXT_READER }}</Notice>
                    <Notice v-else-if="openTemplate?.isRegimentDefault && !canManage" tone="info" data-testid="default-note">
                        Every company can use the regiment default. Only an Admin edits it.
                    </Notice>
                </NoticeStack>

                <Tabs v-model="tab" :unmount-on-hide="false" class="mt-3 gap-0">
                    <TabsList aria-label="Template" class="px-6">
                        <TabsTrigger value="edit" data-testid="tab-edit">Edit</TabsTrigger>
                        <TabsTrigger value="versions" :count="history.length" data-testid="tab-versions">Versions</TabsTrigger>
                    </TabsList>

                    <!-- Edit: the text beside the preview on a wide screen (the editor the wider of the two), above it on a narrower one, the codes folded under them, then the reason and the save. -->
                    <TabsContent value="edit" class="px-6 py-4" data-testid="tab-edit-panel">
                        <div class="grid items-start gap-4 min-[1600px]:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                            <div class="min-w-0">
                                <div class="mb-1.5 flex items-center justify-between gap-2">
                                    <span id="template-body-label" class="text-compact font-semibold">Template</span>
                                    <span v-if="showEditor && unsaved" class="text-caption text-warning" data-testid="template-unsaved">Not saved</span>
                                </div>
                                <form v-if="showEditor" id="template-form" class="grid grid-cols-[minmax(0,1fr)] gap-1.5" data-testid="template-form" @submit.prevent="save">
                                    <Label for="template-body" class="sr-only">Template</Label>
                                    <TemplateEditor
                                        ref="editor"
                                        v-model="form.body"
                                        :max-length="maxBodyLength"
                                        :disabled="readOnlyPreview"
                                        :history-key="`${template}-${active?.id ?? ''}`"
                                        :error-id="form.errors.body ? 'template-server-error' : null"
                                        :grammar="grammar"
                                    />
                                    <p v-if="form.errors.body" id="template-server-error" class="text-caption text-destructive" data-testid="error-body">{{ form.errors.body }}</p>
                                    <p v-if="form.errors.template_id" class="text-caption text-destructive" data-testid="error-template_id">{{ form.errors.template_id }}</p>
                                </form>
                                <pre
                                    v-else-if="active"
                                    class="overflow-x-auto rounded-md border border-border bg-muted/30 p-3 font-mono text-caption whitespace-pre-wrap wrap-anywhere"
                                    data-testid="template-readonly"
                                >{{ active.body }}</pre>
                            </div>

                            <section class="min-w-0 xl:sticky xl:top-4" aria-labelledby="template-preview-title" data-testid="template-preview">
                                <div class="mb-1.5 flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                    <h3 id="template-preview-title" class="text-compact font-semibold">Preview</h3>
                                    <div v-if="previewSections.length" class="flex min-w-0 items-center gap-1.5">
                                        <Label for="template-preview-with" class="shrink-0 text-caption font-normal text-muted-foreground">Filled with</Label>
                                        <div class="min-w-0 sm:w-48">
                                            <SearchSelect
                                                id="template-preview-with"
                                                testid="template-preview-with"
                                                button-class="text-caption"
                                                :model-value="previewWith"
                                                :options="previewRows"
                                                any-label="Sample section"
                                                any-value=""
                                                search-placeholder="Search sections"
                                                empty-text="No section matches that search."
                                                :aria-busy="realState === 'loading'"
                                                @update:model-value="choosePreview"
                                            />
                                        </div>
                                    </div>
                                </div>
                                <p v-if="realState === 'loading'" class="mb-2 flex items-center gap-1.5 text-caption text-muted-foreground" role="status" data-testid="template-preview-loading">
                                    <PhCircleNotch class="size-3.5 animate-spin" aria-hidden="true" />Loading the section
                                </p>
                                <Notice v-if="REAL_FAILURES[realState]" tone="warning" live="status" class="mb-2" data-testid="template-preview-section-error">
                                    {{ REAL_FAILURES[realState] }} The preview uses the sample section until then.
                                </Notice>
                                <p v-if="!preview" class="rounded-md border border-dashed border-border px-4 py-6 text-center text-compact text-muted-foreground" data-testid="template-preview-empty">
                                    {{ isIcs ? 'The message shows here as you write it.' : 'The forum post shows here as you write the template.' }}
                                </p>
                                <template v-else>
                                    <div v-if="preview.ok" class="h-[410px] overflow-auto rounded-md border border-border bg-background px-4 py-3" data-testid="template-preview-post">
                                        <BbcodePreview :source="preview.text" :nickname-href="nicknameHref" />
                                    </div>
                                    <Notice v-else tone="warning" live="status" data-testid="template-preview-error">
                                        The preview shows again once the template codes are valid. {{ preview.error }}
                                    </Notice>
                                    <p class="sr-only" data-testid="template-preview-note">
                                        <template v-if="isIcs">As the forum shows it, filled in for a sample trooper.</template>
                                        <template v-else-if="realState === 'ready'">
                                            As the forum shows it, filled with {{ realSection.unit }}'s {{ troopersLabel(realSection.troopers.length) }} and their marks this week.
                                        </template>
                                        <template v-else>As the forum shows it, filled with a sample section of {{ SAMPLE.troopers.length }} troopers.</template>
                                        Updates as you type.
                                    </p>
                                </template>
                            </section>
                        </div>

                        <!-- Every code the template language accepts, folded until asked for. -->
                        <div class="mt-3 rounded-md border border-border" data-testid="syntax-help">
                            <button
                                type="button"
                                class="flex w-full items-center gap-1.5 rounded-md px-3 py-2 text-left text-compact font-medium outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                                :aria-expanded="codesOpen"
                                aria-controls="template-codes"
                                data-testid="syntax-help-toggle"
                                @click="codesOpen = !codesOpen"
                            >
                                <PhCaretDown class="size-3.5 text-muted-foreground transition-transform" :class="codesOpen ? '' : '-rotate-90'" aria-hidden="true" />Template codes
                            </button>
                            <div v-show="codesOpen" id="template-codes" class="border-t border-border px-4 pt-3 pb-5">
                                <p v-if="isIcs" class="max-w-[75ch] text-compact leading-relaxed text-muted-foreground" data-testid="ics-codes-help">
                                    Write the message as normal and put these codes where the trooper's details go. Each is filled in for the trooper the message goes
                                    to. A code that is not listed here is refused when you save.<template v-if="canInsert"> Click a code to put it in the message at
                                        the cursor.</template>
                                </p>
                                <p v-else class="max-w-[75ch] text-compact leading-relaxed text-muted-foreground">
                                    Write the BBCode as normal and put these codes where the week's data goes.
                                    <code class="rounded-sm bg-muted px-1 py-0.5 font-mono text-caption text-foreground">{{ EXAMPLES.print }}</code> prints a value,
                                    <code class="rounded-sm bg-muted px-1 py-0.5 font-mono text-caption text-foreground">{{ EXAMPLES.loop }}</code> repeats for each trooper, and
                                    <code class="rounded-sm bg-muted px-1 py-0.5 font-mono text-caption text-foreground">{{ EXAMPLES.inverted }}</code> shows when a value or flag
                                    is not set. A code that is not listed here is refused when you save.<template v-if="canInsert">
                                        Click a code to put it in the template at the cursor.</template>
                                </p>

                                <div class="mt-6 space-y-8">
                                    <section v-for="group in legend" :key="group.key" :aria-labelledby="`legend-title-${group.key}`" :data-testid="`legend-${group.key}`">
                                        <div class="flex flex-wrap items-baseline gap-x-2.5 gap-y-0.5 border-b border-border pb-2">
                                            <h4 :id="`legend-title-${group.key}`" class="text-compact font-semibold tracking-tight">{{ group.title }}</h4>
                                            <span v-if="group.where" class="text-caption text-muted-foreground" data-testid="legend-where">{{ group.where }}</span>
                                        </div>
                                        <ul class="grid gap-x-10 lg:grid-cols-2">
                                            <li
                                                v-for="entry in group.entries"
                                                :key="entry.name"
                                                :class="['border-b border-border/60 py-3.5 lg:[&:nth-last-child(2):nth-child(odd)]:border-b-0 last:border-b-0', entry.soon && 'opacity-55']"
                                                :data-testid="`legend-entry-${entry.name}`"
                                            >
                                                <div v-if="entry.soon" class="flex items-baseline gap-2">
                                                    <code class="rounded-sm border border-border bg-muted px-1.5 py-0.5 font-mono text-caption text-muted-foreground" data-testid="legend-code">{{ entry.code }}</code>
                                                    <span class="text-caption text-muted-foreground" data-testid="legend-soon">(Coming soon)</span>
                                                </div>
                                                <div v-else class="flex items-start justify-between gap-2">
                                                    <button
                                                        v-if="canInsert"
                                                        type="button"
                                                        class="rounded-sm text-left outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                                                        :aria-label="`Insert ${entry.code} in the template`"
                                                        :data-testid="`legend-insert-${entry.name}`"
                                                        @click="insertCode(entry)"
                                                    >
                                                        <code class="block cursor-pointer rounded-sm border border-border bg-muted px-1.5 py-0.5 font-mono text-caption break-all text-foreground transition-colors hover:border-ring hover:bg-accent" data-testid="legend-code">{{ entry.code }}</code>
                                                    </button>
                                                    <code v-else class="rounded-sm border border-border bg-muted px-1.5 py-0.5 font-mono text-caption break-all text-foreground" data-testid="legend-code">{{
                                                        entry.code
                                                    }}</code>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        class="-my-1 size-7 shrink-0 text-muted-foreground hover:text-foreground"
                                                        :aria-label="copiedCode === entry.code ? `Copied ${entry.code}` : `Copy ${entry.code}`"
                                                        :data-testid="`legend-copy-${entry.name}`"
                                                        @click="copyCode(entry.code)"
                                                    >
                                                        <PhCheck v-if="copiedCode === entry.code" class="text-success" aria-hidden="true" />
                                                        <PhCopy v-else aria-hidden="true" />
                                                    </Button>
                                                </div>
                                                <p class="mt-2 text-compact leading-relaxed text-foreground/85" data-testid="legend-meaning">{{ entry.meaning }}.</p>
                                                <p v-if="entry.example" class="mt-1.5 flex items-baseline gap-2 text-caption">
                                                    <span class="shrink-0 text-micro font-medium tracking-wide text-muted-foreground uppercase">Example</span>
                                                    <code class="font-mono break-all text-muted-foreground" data-testid="legend-example">{{ entry.example }}</code>
                                                </p>
                                            </li>
                                        </ul>
                                    </section>
                                </div>
                            </div>
                        </div>

                        <!-- The reason and the save: always a new version. -->
                        <div v-if="showEditor" class="mt-4 flex flex-wrap items-end gap-3 border-t border-border pt-4">
                            <div class="grid min-w-[16rem] flex-1 gap-1.5">
                                <Label for="template-reason" class="text-compact font-semibold text-foreground">Reason</Label>
                                <Input
                                    id="template-reason"
                                    v-model="form.reason"
                                    form="template-form"
                                    data-testid="template-reason"
                                    :disabled="readOnlyPreview"
                                    :aria-invalid="!!form.errors.reason"
                                    aria-describedby="template-reason-help"
                                />
                                <p id="template-reason-help" class="sr-only">Recorded in the audit log with the new version.</p>
                            </div>
                            <TooltipProvider v-if="readOnlyPreview">
                                <Tooltip>
                                    <TooltipTrigger as-child>
                                        <Button variant="primary" type="button" aria-disabled="true" class="cursor-not-allowed opacity-60" data-testid="save-template-readonly" @click.prevent>
                                            <PhLockSimple aria-hidden="true" />Save as version {{ nextVersion }}
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>{{ readOnlyReason }}</TooltipContent>
                                </Tooltip>
                            </TooltipProvider>
                            <template v-else>
                                <Button variant="primary" type="submit" form="template-form" data-testid="save-template" :disabled="form.processing">Save as version {{ nextVersion }}</Button>
                                <Button v-if="unsaved" variant="ghost" type="button" data-testid="discard-template" @click="discard">Discard</Button>
                            </template>
                            <p v-if="form.errors.reason" class="w-full text-caption text-destructive" data-testid="error-reason">{{ form.errors.reason }}</p>
                        </div>
                    </TabsContent>

                    <!-- Versions: each one to read, to compare with the active one, and to make active again. -->
                    <TabsContent value="versions" class="px-6 py-4" data-testid="tab-versions-panel">
                        <ol v-if="history.length" class="divide-y divide-border rounded-md border border-border">
                            <li v-for="version in history" :key="version.id" class="px-4 py-2.5 text-compact" :data-testid="`version-row-${version.id}`">
                                <div class="grid grid-cols-[52px_minmax(0,1fr)] items-center gap-x-3 gap-y-1.5 sm:grid-cols-[52px_minmax(0,1fr)_auto]">
                                    <span class="font-mono font-semibold">v{{ version.version }}</span>
                                    <span class="min-w-0 text-muted-foreground">Saved {{ forumDate(version.createdAt) }}<template v-if="version.createdBy"> by {{ version.createdBy }}</template></span>
                                    <span v-if="version.isActive" class="col-span-2 flex items-center gap-1 text-success sm:col-span-1" data-testid="active-badge">
                                        <PhCheck class="size-4" weight="bold" aria-hidden="true" />Active
                                    </span>
                                    <span v-else class="col-span-2 flex flex-wrap items-center gap-1 sm:col-span-1 sm:justify-end">
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            :aria-expanded="viewing === version.id"
                                            :aria-controls="`version-body-${version.id}`"
                                            :data-testid="`view-${version.id}`"
                                            @click="toggleView(version)"
                                        >
                                            {{ viewing === version.id ? 'Hide' : 'View' }}
                                        </Button>
                                        <Button
                                            v-if="active"
                                            variant="ghost"
                                            size="sm"
                                            :aria-expanded="comparing === version.id"
                                            :aria-controls="`version-compare-${version.id}`"
                                            :data-testid="`compare-${version.id}`"
                                            @click="toggleCompare(version)"
                                        >
                                            {{ comparing === version.id ? 'Hide comparison' : 'Compare with active' }}
                                        </Button>
                                        <template v-if="showEditor">
                                            <TooltipProvider v-if="readOnlyPreview">
                                                <Tooltip>
                                                    <TooltipTrigger as-child>
                                                        <Button variant="ghost" size="sm" aria-disabled="true" class="cursor-not-allowed opacity-60" :data-testid="`activate-${version.id}`" @click.prevent>
                                                            <PhLockSimple aria-hidden="true" />Make active
                                                        </Button>
                                                    </TooltipTrigger>
                                                    <TooltipContent>{{ readOnlyReason }}</TooltipContent>
                                                </Tooltip>
                                            </TooltipProvider>
                                            <Button
                                                v-else
                                                :variant="target?.id === version.id ? 'secondary' : 'ghost'"
                                                size="sm"
                                                :data-testid="`activate-${version.id}`"
                                                @click="requestActivate(version)"
                                            >
                                                Make active
                                            </Button>
                                        </template>
                                    </span>
                                </div>
                                <pre
                                    v-if="viewing === version.id"
                                    :id="`version-body-${version.id}`"
                                    class="mt-2 max-h-72 overflow-auto rounded-md border border-border bg-muted/30 p-3 font-mono text-caption whitespace-pre-wrap wrap-anywhere"
                                    :data-testid="`version-body-${version.id}`"
                                >{{ version.body }}</pre>
                                <section
                                    v-if="active && comparing === version.id && !version.isActive"
                                    :id="`version-compare-${version.id}`"
                                    class="mt-2"
                                    :aria-label="`Version ${version.version} compared with the active version ${active.version}`"
                                    :data-testid="`version-compare-${version.id}`"
                                >
                                    <p class="mb-1.5 text-caption text-muted-foreground">
                                        From the active version {{ active.version }} to version {{ version.version }}:
                                        <span class="font-semibold text-success">+</span> lines are only in version {{ version.version }},
                                        <span class="font-semibold text-destructive">&minus;</span> lines only in version {{ active.version }}.
                                    </p>
                                    <LineDiff :before="active.body" :after="version.body" />
                                </section>
                            </li>
                        </ol>
                        <EmptyState v-else :icon="PhFileCode" title="No versions yet" data-testid="no-versions">The first save makes version 1.</EmptyState>

                        <!-- Making an older version active, confirmed in place with its reason. -->
                        <section
                            v-if="target"
                            class="mt-3 rounded-md border border-primary/40 bg-primary/6 px-4 py-3"
                            aria-labelledby="activate-title"
                            data-testid="activate-panel"
                        >
                            <h3 id="activate-title" class="font-semibold">Make version {{ target.version }} active again?</h3>
                            <p class="text-compact text-foreground/80">
                                {{ isIcs ? 'Messages' : 'Roll calls' }} that use {{ openTemplate?.name ?? 'this template' }} read as version {{ target.version }} from now on.
                                <template v-if="active">Version {{ active.version }} stays in the list and can be made active again.</template>
                            </p>
                            <form class="mt-2 flex flex-wrap items-end gap-2" @submit.prevent="confirmActivate">
                                <div class="grid min-w-[14rem] flex-1 gap-1">
                                    <Label for="activate-reason" class="text-caption font-semibold">Reason</Label>
                                    <Input
                                        id="activate-reason"
                                        v-model="reason"
                                        placeholder="Why go back"
                                        data-testid="activate-reason"
                                        aria-describedby="activate-reason-help"
                                        :aria-invalid="!!activateError"
                                    />
                                    <p id="activate-reason-help" class="sr-only">Saved in the audit log with the change.</p>
                                </div>
                                <Button variant="primary" type="submit" :disabled="reasonBlank || activating" data-testid="activate-confirm">
                                    <PhCircleNotch v-if="activating" class="animate-spin" aria-hidden="true" />
                                    {{ activating ? 'Activating' : 'Make active' }}
                                </Button>
                                <Button variant="ghost" type="button" :disabled="activating" data-testid="activate-cancel" @click="cancelActivate">Cancel</Button>
                                <p v-if="activateError" class="w-full text-caption text-destructive" role="alert" data-testid="activate-error">{{ activateError }}</p>
                            </form>
                        </section>
                    </TabsContent>
                </Tabs>
            </section>
        </div>

        <AlertDialog :open="creating" @update:open="(open) => !open && !createForm.processing && (creating = false)">
            <AlertDialogContent class="sm:max-w-md" data-testid="create-dialog">
                <AlertDialogTitle class="text-section leading-snug font-semibold">New template</AlertDialogTitle>
                <AlertDialogDescription class="text-compact text-muted-foreground">
                    <template v-if="openSection">
                        <template v-if="isIcs">
                            It starts as a copy of {{ openTemplate?.name ?? 'the default' }}, for {{ sectionLabel(openSection) }} only. Pick it on the ICS
                            page to use it. Edit it once it is saved.
                        </template>
                        <template v-else>
                            It starts as a copy of {{ openTemplate?.name ?? 'the default' }}, for {{ sectionLabel(openSection) }}'s roll call only. Pick it
                            there to use it. Edit it once it is saved.
                        </template>
                    </template>
                    <template v-else>
                        It starts as a copy of {{ openTemplate?.name ?? 'the default' }}, switched on for this company's sections. Edit it once it is saved.
                    </template>
                </AlertDialogDescription>
                <form class="space-y-3" @submit.prevent="create">
                    <div class="grid gap-1.5">
                        <Label for="create-name" class="text-compact">Name</Label>
                        <Input id="create-name" v-model="createForm.name" data-testid="create-name" :maxlength="maxNameLength" :aria-invalid="!!createForm.errors.name" />
                        <p v-if="createForm.errors.name" class="text-caption text-destructive" role="alert" data-testid="create-error-name">{{ createForm.errors.name }}</p>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="create-reason" class="text-compact">Reason for the record</Label>
                        <Textarea id="create-reason" v-model="createForm.reason" rows="2" data-testid="create-reason" :aria-invalid="!!createForm.errors.reason" />
                        <p v-if="createForm.errors.reason" class="text-caption text-destructive" role="alert">{{ createForm.errors.reason }}</p>
                        <p v-if="createForm.errors.body" class="text-caption text-destructive" role="alert">{{ createForm.errors.body }}</p>
                    </div>
                    <AlertDialogFooter class="flex-row flex-wrap justify-end gap-2">
                        <AlertDialogCancel :disabled="createForm.processing" class="mt-0">Cancel</AlertDialogCancel>
                        <Button variant="primary" type="submit" data-testid="create-confirm" :disabled="createForm.processing || !createForm.name.trim() || !createForm.reason.trim()">
                            <PhCircleNotch v-if="createForm.processing" class="animate-spin" aria-hidden="true" />Add template
                        </Button>
                    </AlertDialogFooter>
                </form>
            </AlertDialogContent>
        </AlertDialog>
        <AlertDialog :open="confirmingStarter" @update:open="(open) => (confirmingStarter = open)">
            <AlertDialogContent class="sm:max-w-md" data-testid="starter-dialog">
                <AlertDialogTitle class="text-section leading-snug font-semibold">Replace your edits with the default template?</AlertDialogTitle>
                <AlertDialogDescription class="text-compact text-muted-foreground">
                    The editor has changes that are not saved, and they will be lost. Nothing is saved until you save a new version.
                </AlertDialogDescription>
                <AlertDialogFooter class="flex-row flex-wrap justify-end gap-2">
                    <AlertDialogCancel class="mt-0">Keep my edits</AlertDialogCancel>
                    <Button variant="primary" data-testid="starter-confirm" @click="confirmStarter">Replace</Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
