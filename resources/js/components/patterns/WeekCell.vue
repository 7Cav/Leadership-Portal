<script setup>
// One Cav week as a split cell (roster-s3.html `.cc`): top half the rollcall signature, bottom
// half the section practice. Missed and unsigned carry a slash, LOA and Excused a yellow hatch (LOA's denser, with an
// outline), and a make-up a striped fill, so the state never rests on colour alone. Section aggregate rows pass heat levels `g1`–`g4` instead. Without `rc`
// only the SP half renders (the rollcall card's attendance strip). `pending` is the title of an SP mark recorded before
// its practice ends (#634): the half shows the mark dimmed and dashed, as it doesn't count yet. A line HQ staff week
// (`staff`, from `withStaffWeek()`) is their staff report: the top half whether it was sent, the bottom half whether
// it met the rule, drawn like a roll call and an SP (solid when done, slashed when not, dashed while the week runs).
//
// Shared since Story 10.4 (merged with the Epic 4 mockup's cell): `current` outlines this week in gold, `dim` fades a
// week outside the view's focus, and `label` says the week in words ("03OCT26: roll call Will attend, SP Attended"), which
// makes the cell an image a screen reader announces and a mouse can hover. Without `label` the cell is decoration beside
// text that says the same.
defineProps({
    rc: { type: String, default: null },
    sp: { type: String, required: true },
    size: { type: String, default: 'md' },
    auto: { type: Boolean, default: false },
    pending: { type: String, default: null },
    staff: { type: Object, default: null },
    current: { type: Boolean, default: false },
    dim: { type: Boolean, default: false },
    label: { type: String, default: null },
});
</script>

<template>
    <span
        class="roster-cc"
        :class="[`roster-cc--${size}`, { 'roster-cc--auto': auto, 'outline-2 outline-offset-1 outline-primary': current, 'opacity-55': dim }]"
        :role="label ? 'img' : undefined"
        :aria-label="label ?? undefined"
        :title="label ?? undefined"
        :data-current="current ? 'true' : undefined"
    >
        <span v-if="rc" class="roster-h" :class="`roster-h--${rc}`" :data-testid="staff ? 'staff-sent' : undefined" />
        <span class="roster-h" :class="[`roster-h--${sp}`, { 'roster-h--waiting': pending }]" :title="pending ?? undefined" :data-testid="staff ? 'staff-accountability' : undefined" />
    </span>
</template>

<style>
.roster-cc {
    display: inline-flex;
    flex-direction: column;
    gap: 2px;
    width: 1.75rem;
    position: relative;
    border-radius: 4px;
    vertical-align: middle;
}
.roster-cc--sm {
    width: 0.625rem;
    gap: 1px;
}
.roster-cc--sm .roster-h {
    height: 0.4375rem;
    border-radius: 2px;
}
.roster-cc--xs {
    width: 0.8125rem;
}
.roster-h {
    display: block;
    height: 0.8125rem;
    border-radius: 3px;
    box-sizing: border-box;
}
.roster-h--ok,
.roster-h--staff-sent,
.roster-h--staff-met,
.roster-h--g4 {
    background: var(--success);
}
.roster-h--g3 {
    background: color-mix(in oklab, var(--success) 45%, transparent);
}
.roster-h--mk,
.roster-h--mr {
    background: repeating-linear-gradient(135deg, var(--success) 0 2.5px, color-mix(in oklab, var(--success) 32%, transparent) 2.5px 5px);
}
.roster-h--cn,
.roster-h--g2 {
    background: var(--warning);
}
.roster-h--bad,
.roster-h--staff-notSent,
.roster-h--staff-short,
.roster-h--g1 {
    background:
        linear-gradient(to top right, transparent calc(50% - 1px), var(--card) calc(50% - 1px) calc(50% + 0.6px), transparent calc(50% + 0.6px)),
        var(--destructive);
}
.roster-h--nil,
.roster-h--staff-na {
    background: color-mix(in oklab, var(--muted-foreground) 18%, transparent);
}
.roster-h--open,
.roster-h--staff-open,
.roster-h--pending {
    border: 1px dashed color-mix(in oklab, var(--muted-foreground) 75%, transparent);
}
.roster-h--waiting {
    opacity: 0.45;
    outline: 1px dashed var(--muted-foreground);
    outline-offset: -1px;
}
.roster-h--loa {
    background: repeating-linear-gradient(135deg, color-mix(in oklab, var(--warning) 70%, transparent) 0 1.5px, transparent 1.5px 4.5px);
    box-shadow: inset 0 0 0 1px color-mix(in oklab, var(--warning) 45%, transparent);
}
.roster-h--ex {
    background: repeating-linear-gradient(90deg, color-mix(in oklab, var(--warning) 60%, transparent) 0 2px, transparent 2px 5px);
}
.roster-h--out,
.roster-h--none,
.roster-h--left {
    background: linear-gradient(var(--border), var(--border)) center / 0.5rem 1px no-repeat;
}
.roster-cc--auto::after {
    content: '';
    position: absolute;
    right: -3px;
    top: -3px;
    border-left: 6px solid transparent;
    border-top: 6px solid var(--foreground);
}
</style>
