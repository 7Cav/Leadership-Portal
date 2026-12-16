<script setup>
import { Link } from '@inertiajs/vue3';

// The page's top (Story 10.4, the picked foundation page header and the Epic 1 shell header): where you are
// (the crumbs), what this is (a 24px title), one line of context (`meta`), and the page's actions on the right, the gold
// one last. Under it an optional `notice` (one Notice or NoticeStack, Story 10.3) and optional `tabs` (SavedViews).
// `crumbs` is `[{ label, href }]`; the last one is where you are and has no link. `title-suffix` sits in the heading
// after the title, for a mark that belongs to it (a unit's guidon and nickname). The actions share the title row, top
// right, as in the Epic 1 shell (rework/foundation/AppShell.vue), with no rule under the header: a tab row draws its own
// line. The actions drop under the title only when the row is too narrow for both (a phone). `details` is a row under it
// all for the page's working state that needs controls rather than a line of text (the roll call's slot, confirm and save state).
// `meta-actions` puts the actions at the end of the meta line on a phone (below 640px) instead of on a row of their own,
// for a page whose head has to stay short there (the roll call's); wider screens are unchanged.
defineProps({
    title: { type: String, required: true },
    crumbs: { type: Array, default: () => [] },
    metaActions: { type: Boolean, default: false },
});
</script>

<template>
    <header data-slot="page-header" class="mb-5">
        <div
            class="flex flex-wrap items-start justify-between gap-x-4 gap-y-3"
            :class="metaActions && 'max-sm:grid max-sm:grid-cols-[minmax(0,1fr)_auto] max-sm:items-center max-sm:gap-x-3 max-sm:gap-y-0'"
            data-slot="page-title-row"
        >
            <div class="min-w-0 flex-[1_1_18rem]" :class="metaActions && 'max-sm:contents'">
                <nav v-if="crumbs.length" :class="metaActions && 'max-sm:col-span-2'" aria-label="Breadcrumb">
                    <ol class="flex flex-wrap items-center gap-1.5 text-body text-muted-foreground">
                        <li v-for="(crumb, i) in crumbs" :key="i" class="flex items-center gap-1.5">
                            <span v-if="i" aria-hidden="true">/</span>
                            <Link v-if="crumb.href && i < crumbs.length - 1" :href="crumb.href" class="hover:text-foreground hover:underline">{{ crumb.label }}</Link>
                            <span v-else :aria-current="i === crumbs.length - 1 ? 'page' : undefined">{{ crumb.label }}</span>
                        </li>
                    </ol>
                </nav>
                <h1 :class="[crumbs.length && 'mt-1', metaActions && 'max-sm:col-span-2']" class="text-page-title leading-8 font-semibold">{{ title }}<slot name="title-suffix" /></h1>
                <p v-if="$slots.meta" class="mt-1 text-body text-muted-foreground"><slot name="meta" /></p>
            </div>
            <div v-if="$slots.actions" class="flex max-w-full shrink-0 flex-wrap items-center gap-2" data-slot="page-actions"><slot name="actions" /></div>
        </div>
        <div v-if="$slots.details" class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-compact text-muted-foreground" data-slot="page-details"><slot name="details" /></div>
        <div v-if="$slots.notice" class="mt-4"><slot name="notice" /></div>
        <div v-if="$slots.tabs" class="mt-4"><slot name="tabs" /></div>
    </header>
</template>
