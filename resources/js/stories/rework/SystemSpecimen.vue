<script setup>
import { computed, ref } from 'vue';
import {
    PhCaretDown,
    PhCheckCircle,
    PhCircleNotch,
    PhClipboardText,
    PhFileText,
    PhGear,
    PhHouse,
    PhInfo,
    PhListChecks,
    PhMagnifyingGlass,
    PhUsers,
    PhWarning,
    PhWarningOctagon,
} from '@phosphor-icons/vue';

// UI rework, step 1 (Storybook only): one specimen, rendered once per design-system direction. The content is the
// same in all three so they compare fairly; each direction's `sys` recipe supplies the classes, its CSS scope
// (systems.css) supplies the token values. `view` picks the foundations sheet or the sample roll call screen.
const props = defineProps({
    sys: { type: Object, required: true },
    view: { type: String, default: 'primitives', validator: (value) => ['primitives', 'screen'].includes(value) },
});

// Synthetic demo roster: a squad's roll call for the Sunday SP of week 49 (Saturday 5 to Friday 11 December 2026).
const troopers = [
    { rank: 'SGT', name: 'J. Miller', billet: 'Squad Leader', status: 'present', source: 'Telemetry', seen: 'Sun 6 Dec 20:14Z' },
    { rank: 'CPL', name: 'A. Novak', billet: 'Team Leader', status: 'present', source: 'Telemetry', seen: 'Sun 6 Dec 20:02Z' },
    { rank: 'SPC', name: 'R. Okafor', billet: 'Rifleman', status: 'present', source: 'Telemetry', seen: 'Sun 6 Dec 20:09Z' },
    { rank: 'PFC', name: 'D. Castillo', billet: 'Rifleman', status: 'unread', source: 'No game identity', seen: null, action: 'Link identity' },
    { rank: 'PV2', name: 'T. Kowalski', billet: 'Rifleman', status: 'absent', source: 'Telemetry', seen: 'Not seen', action: 'Set reason' },
    { rank: 'PFC', name: 'L. Brandt', billet: 'Automatic Rifleman', status: 'excused', source: 'Manual', seen: null },
    { rank: 'PFC', name: 'M. Haddad', billet: 'Grenadier', status: 'loa', source: 'Forum LOA', seen: null },
];

const STATUS = {
    present: { label: 'Present', tone: 'good' },
    excused: { label: 'Excused', tone: 'neutral' },
    loa: { label: 'LOA', tone: 'info' },
    absent: { label: 'Absent', tone: 'bad' },
    unread: { label: 'Not read', tone: 'warn' },
};

const NOTICE_ICON = { info: PhInfo, warning: PhWarning, critical: PhWarningOctagon, success: PhCheckCircle };

const nav = [
    { label: 'Home', icon: PhHouse },
    { label: 'Roll call', icon: PhListChecks, current: true },
    { label: 'Reports', icon: PhFileText },
    { label: 'Staff report', icon: PhClipboardText },
    { label: 'Roster', icon: PhUsers },
];

const swatches = [
    { label: 'Page', token: '--background' },
    { label: 'Surface', token: '--card' },
    { label: 'Text', token: '--foreground' },
    { label: 'Secondary text', token: '--muted-foreground' },
    { label: 'Border', token: '--border' },
    { label: 'Gold: actions, focus, current', token: '--primary' },
    { label: 'Good', token: '--success' },
    { label: 'Heads-up', token: '--warning' },
    { label: 'Problem', token: '--destructive' },
    { label: 'Info', token: '--info' },
];

const density = ref(props.sys.table.defaultDensity ?? 'comfortable');
const filter = ref('all');

const needsYou = troopers.filter((trooper) => trooper.action);
const done = troopers.filter((trooper) => !trooper.action);
const visible = computed(() => (filter.value === 'action' ? needsYou : troopers));
const groups = computed(() =>
    props.sys.table.grouped
        ? [
              { label: 'Needs you', rows: needsYou },
              { label: 'Done', rows: done },
          ]
        : [{ label: null, rows: visible.value }],
);
const rowClass = computed(() => [props.sys.table.row, density.value === 'compact' ? props.sys.table.rowCompact : props.sys.table.rowComfortable]);

const tone = (status) => STATUS[status].tone;
</script>

<template>
    <div :class="[sys.scope, 'bg-background text-foreground']" :data-density="density">
        <!-- Foundations and primitives -->
        <div v-if="view === 'primitives'" :class="sys.doc.wrap">
            <header :class="sys.doc.header">
                <p :class="sys.doc.kicker">Design system direction {{ sys.key }}</p>
                <h1 :class="sys.doc.h1">{{ sys.name }}</h1>
                <p :class="sys.doc.lead">{{ sys.thesis }}</p>
                <p :class="sys.doc.refs">Built on: {{ sys.refs }}</p>
            </header>

            <section :class="sys.doc.section" aria-labelledby="type">
                <h2 id="type" :class="sys.doc.h2">Type</h2>
                <dl :class="sys.doc.typeList">
                    <div v-for="step in sys.type" :key="step.role" :class="sys.doc.typeRow">
                        <dt :class="sys.doc.typeMeta">{{ step.role }} · {{ step.spec }}</dt>
                        <dd :class="step.cls">{{ step.sample }}</dd>
                    </div>
                </dl>
            </section>

            <section :class="sys.doc.section" aria-labelledby="colour">
                <h2 id="colour" :class="sys.doc.h2">Colour roles</h2>
                <p :class="sys.doc.note">{{ sys.colourRule }}</p>
                <ul class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                    <li v-for="swatch in swatches" :key="swatch.token" class="min-w-0">
                        <span :class="sys.doc.swatch" :style="{ background: `var(${swatch.token})` }" />
                        <span :class="sys.doc.swatchLabel">{{ swatch.label }}</span>
                    </li>
                </ul>
            </section>

            <section :class="sys.doc.section" aria-labelledby="shape">
                <h2 id="shape" :class="sys.doc.h2">Space, shape and density</h2>
                <ul :class="sys.doc.ruleList">
                    <li v-for="rule in sys.rules" :key="rule">{{ rule }}</li>
                </ul>
            </section>

            <section :class="sys.doc.section" aria-labelledby="buttons">
                <h2 id="buttons" :class="sys.doc.h2">Buttons</h2>
                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" :class="[sys.btn.base, sys.btn.md, sys.btn.primary]">Post to forum</button>
                    <button type="button" :class="[sys.btn.base, sys.btn.md, sys.btn.secondary]">Preview post</button>
                    <button type="button" :class="[sys.btn.base, sys.btn.md, sys.btn.ghost]">Cancel</button>
                    <button type="button" :class="[sys.btn.base, sys.btn.md, sys.btn.danger]">Delete roll call</button>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <button type="button" :class="[sys.btn.base, sys.btn.sm, sys.btn.secondary]">Small</button>
                    <button type="button" :class="[sys.btn.base, sys.btn.lg, sys.btn.primary]">Large · Continue with 7Cav</button>
                    <button type="button" disabled :class="[sys.btn.base, sys.btn.md, sys.btn.primary]">Disabled</button>
                    <button type="button" disabled aria-busy="true" :class="[sys.btn.base, sys.btn.md, sys.btn.primary]">
                        <PhCircleNotch class="size-4 animate-spin" aria-hidden="true" />
                        Posting…
                    </button>
                </div>
            </section>

            <section :class="sys.doc.section" aria-labelledby="fields">
                <h2 id="fields" :class="sys.doc.h2">Fields</h2>
                <div class="grid gap-6 sm:grid-cols-3">
                    <div>
                        <label for="f-title" :class="sys.field.label">Roll call title</label>
                        <input id="f-title" :class="sys.field.input" value="2nd Squad · Week 49" />
                    </div>
                    <div>
                        <label for="f-reason" :class="sys.field.label">Reason</label>
                        <input id="f-reason" :class="sys.field.input" placeholder="Why was the trooper absent?" aria-describedby="f-reason-help" />
                        <p id="f-reason-help" :class="sys.field.help">Shown in the weekly report, not on the forum.</p>
                    </div>
                    <div>
                        <label for="f-slot" :class="sys.field.label">Practice slot</label>
                        <input id="f-slot" :class="[sys.field.input, sys.field.inputError]" value="25:00" aria-invalid="true" aria-describedby="f-slot-error" />
                        <p id="f-slot-error" :class="sys.field.error">Enter a time from 00:00 to 23:59 Zulu.</p>
                    </div>
                </div>
            </section>

            <section :class="sys.doc.section" aria-labelledby="status">
                <h2 id="status" :class="sys.doc.h2">Status</h2>
                <p :class="sys.doc.note">Status always carries a word; colour only repeats it.</p>
                <div class="flex flex-wrap items-center gap-3">
                    <span v-for="(meta, key) in STATUS" :key="key" :class="[sys.badge.base, sys.badge.tones[meta.tone].box]">
                        <span v-if="sys.badge.dot" :class="[sys.badge.dot, sys.badge.tones[meta.tone].dot]" aria-hidden="true" />
                        {{ meta.label }}
                    </span>
                </div>
            </section>

            <section :class="sys.doc.section" aria-labelledby="notice">
                <h2 id="notice" :class="sys.doc.h2">Notice</h2>
                <p :class="sys.doc.note">One component replaces today's six (WarningBanner, InlineNotice, ReportDueBanner, the changelog bar, the degraded-mode alert, MissingIdentityNotice). At most one per page; more than one collapses into a count.</p>
                <div class="space-y-3">
                    <div
                        v-for="item in [
                            { tone: 'critical', title: 'Weekly report is late', body: 'The 1st Platoon report was due Friday 23:59Z. Company is waiting on it.', action: 'Open report' },
                            { tone: 'warning', title: 'Attendance not read for 1 trooper', body: 'PFC D. Castillo has no linked game identity.', action: 'Link identity' },
                            { tone: 'info', title: 'Roster sync is 3 hours old', body: 'Ranks and billets are from 17:02Z. The next sync runs at 21:00Z.', action: null },
                            { tone: 'success', title: 'Report sent to company', body: 'Week 48 was pushed to the Alpha Troop sheet at 22:41Z.', action: null },
                        ]"
                        :key="item.tone"
                        :role="item.tone === 'critical' || item.tone === 'warning' ? 'alert' : 'status'"
                        :class="[sys.notice.box, sys.notice.tones[item.tone].box]"
                    >
                        <span :class="[sys.notice.iconWrap, sys.notice.tones[item.tone].iconWrap]">
                            <component :is="NOTICE_ICON[item.tone]" :class="[sys.notice.icon, sys.notice.tones[item.tone].icon]" weight="fill" aria-hidden="true" />
                        </span>
                        <div :class="sys.notice.text">
                            <p :class="sys.notice.title">{{ item.title }}</p>
                            <p :class="sys.notice.body">{{ item.body }}</p>
                        </div>
                        <button v-if="item.action" type="button" :class="sys.notice.action">{{ item.action }}</button>
                    </div>
                </div>
            </section>
        </div>

        <!-- Sample screen: the roll call for one squad, in this direction's shell -->
        <div v-else :class="sys.shell.root">
            <aside :class="sys.shell.sidebar" aria-label="Main">
                <div :class="sys.shell.brand">
                    <img src="/assets/cav-shield.png" alt="" class="size-6 object-contain" />
                    <span :class="sys.shell.brandName">Leadership Portal</span>
                </div>
                <nav>
                    <ul class="space-y-0.5">
                        <li v-for="item in nav" :key="item.label">
                            <a
                                href="#"
                                :class="[sys.shell.navItem, item.current ? sys.shell.navActive : '']"
                                :aria-current="item.current ? 'page' : undefined"
                                @click.prevent
                            >
                                <component :is="item.icon" :class="[sys.shell.navIcon, item.current ? sys.shell.navIconActive : '']" aria-hidden="true" />
                                {{ item.label }}
                            </a>
                        </li>
                    </ul>
                </nav>
                <div :class="sys.shell.footer">
                    <a href="#" :class="sys.shell.navItem" @click.prevent><PhGear :class="sys.shell.navIcon" aria-hidden="true" />Settings</a>
                    <div :class="sys.shell.user">
                        <span :class="sys.shell.avatar">JM</span>
                        <span class="min-w-0">
                            <span class="block truncate font-medium">SGT J. Miller</span>
                            <span :class="sys.shell.userMeta">2nd Squad Leader</span>
                        </span>
                    </div>
                </div>
            </aside>

            <main :class="sys.shell.main">
                <div :class="sys.shell.panel">
                    <header :class="sys.shell.header">
                        <div class="min-w-0">
                            <p :class="sys.shell.crumb">2nd Squad · 1st Platoon · Alpha Troop</p>
                            <h1 :class="sys.shell.title">Roll call, week 49</h1>
                            <p :class="sys.shell.meta">
                                Sat 5 to Fri 11 Dec · SP Sunday 20:00Z · report due <span class="num">Fri 23:59Z</span>
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <button type="button" :class="[sys.btn.base, sys.btn.md, sys.btn.secondary]">Preview post</button>
                            <button type="button" :class="[sys.btn.base, sys.btn.md, sys.btn.primary]">Post to forum</button>
                        </div>
                    </header>

                    <div :class="sys.shell.body">
                        <p v-if="sys.screen.summary" :class="sys.screen.summary">
                            <span class="num">7</span> troopers: <span class="num">3</span> present, <span class="num">2</span> excused or on LOA,
                            <strong class="font-semibold"><span class="num">2</span> need you</strong> before Friday.
                        </p>

                        <div role="alert" :class="[sys.notice.box, sys.notice.tones.warning.box, sys.screen.notice]">
                            <span :class="[sys.notice.iconWrap, sys.notice.tones.warning.iconWrap]">
                                <PhWarning :class="[sys.notice.icon, sys.notice.tones.warning.icon]" weight="fill" aria-hidden="true" />
                            </span>
                            <div :class="sys.notice.text">
                                <p :class="sys.notice.title">Attendance not read for 1 trooper</p>
                                <p :class="sys.notice.body">PFC D. Castillo has no linked game identity.</p>
                            </div>
                            <button type="button" :class="sys.notice.action">Link identity</button>
                        </div>

                        <div v-if="sys.table.toolbar" :class="sys.table.toolbar">
                            <div :class="sys.table.segmented" role="group" aria-label="Show">
                                <button type="button" :class="[sys.table.segment, filter === 'action' ? sys.table.segmentOn : sys.table.segmentOff]" :aria-pressed="filter === 'action'" @click="filter = 'action'">
                                    Needs action <span class="num">{{ needsYou.length }}</span>
                                </button>
                                <button type="button" :class="[sys.table.segment, filter === 'all' ? sys.table.segmentOn : sys.table.segmentOff]" :aria-pressed="filter === 'all'" @click="filter = 'all'">
                                    All <span class="num">{{ troopers.length }}</span>
                                </button>
                            </div>
                            <label :class="sys.table.search">
                                <PhMagnifyingGlass class="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <span class="sr-only">Find a trooper</span>
                                <input class="w-full min-w-0 bg-transparent outline-none placeholder:text-muted-foreground" placeholder="Find a trooper" />
                            </label>
                            <div :class="sys.table.segmented" role="group" aria-label="Row density">
                                <button type="button" :class="[sys.table.segment, density === 'compact' ? sys.table.segmentOn : sys.table.segmentOff]" :aria-pressed="density === 'compact'" @click="density = 'compact'">Compact</button>
                                <button type="button" :class="[sys.table.segment, density === 'comfortable' ? sys.table.segmentOn : sys.table.segmentOff]" :aria-pressed="density === 'comfortable'" @click="density = 'comfortable'">
                                    Comfortable
                                </button>
                            </div>
                        </div>

                        <div :class="sys.table.wrap">
                            <table class="w-full border-collapse text-left">
                                <caption class="sr-only">Roll call for 2nd Squad, week 49</caption>
                                <thead v-if="sys.table.head">
                                    <tr :class="sys.table.headRow">
                                        <th scope="col" :class="sys.table.th">Trooper</th>
                                        <th v-if="sys.table.billetColumn" scope="col" :class="sys.table.th">Billet</th>
                                        <th scope="col" :class="sys.table.th">Sunday SP</th>
                                        <th scope="col" :class="sys.table.th">Source</th>
                                        <th scope="col" :class="sys.table.th">Last seen</th>
                                        <th scope="col" :class="sys.table.th"><span class="sr-only">Action</span></th>
                                    </tr>
                                </thead>
                                <tbody v-for="group in groups" :key="group.label ?? 'all'">
                                    <tr v-if="group.label">
                                        <th :colspan="sys.table.billetColumn ? 6 : 5" scope="colgroup" :class="sys.table.groupRow">
                                            <PhCaretDown class="size-3" aria-hidden="true" />
                                            {{ group.label }} <span class="num font-normal text-muted-foreground">{{ group.rows.length }}</span>
                                        </th>
                                    </tr>
                                    <tr
                                        v-for="trooper in group.rows"
                                        :key="trooper.name"
                                        :class="[rowClass, sys.table.grouped && !trooper.action ? sys.table.rowDone : '']"
                                    >
                                        <td :class="sys.table.td">
                                            <span :class="sys.table.name">
                                                <span :class="sys.table.rank">{{ trooper.rank }}</span>
                                                {{ trooper.name }}
                                            </span>
                                            <span v-if="!sys.table.billetColumn" :class="sys.table.sub">{{ trooper.billet }}</span>
                                        </td>
                                        <td v-if="sys.table.billetColumn" :class="[sys.table.td, 'text-muted-foreground']">{{ trooper.billet }}</td>
                                        <td :class="sys.table.td">
                                            <span :class="[sys.badge.base, sys.badge.tones[tone(trooper.status)].box]">
                                                <span v-if="sys.badge.dot" :class="[sys.badge.dot, sys.badge.tones[tone(trooper.status)].dot]" aria-hidden="true" />
                                                {{ STATUS[trooper.status].label }}
                                            </span>
                                        </td>
                                        <td :class="[sys.table.td, 'text-muted-foreground']">{{ trooper.source }}</td>
                                        <td :class="[sys.table.td, sys.table.mono]">{{ trooper.seen ?? '—' }}</td>
                                        <td :class="[sys.table.td, 'text-right']">
                                            <button v-if="trooper.action" type="button" :class="[sys.btn.base, sys.btn.sm, sys.table.action]">{{ trooper.action }}</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>
</template>
