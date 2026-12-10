<script setup>
import { Link } from '@inertiajs/vue3';

// The page's top (Story 10.4, the picked rework/foundation/FPageHeader.vue and the Epic 1 shell header): where you are
// (the crumbs), what this is (a 24px title), one line of context (`meta`), and the page's actions on the right, the gold
// one last. Under it an optional `notice` (one Notice or NoticeStack, Story 10.3) and optional `tabs` (SavedViews).
// `crumbs` is `[{ label, href }]`; the last one is where you are and has no link. `title-suffix` sits in the heading
// after the title, for a mark that belongs to it (a unit's guidon and nickname).
defineProps({
    title: { type: String, required: true },
    crumbs: { type: Array, default: () => [] },
});
</script>

<template>
    <header data-slot="page-header" class="mb-6 border-b border-border" :class="$slots.tabs ? '' : 'pb-6'">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="min-w-0">
                <nav v-if="crumbs.length" aria-label="Breadcrumb">
                    <ol class="flex flex-wrap items-center gap-1.5 text-[14px] text-muted-foreground">
                        <li v-for="(crumb, i) in crumbs" :key="i" class="flex items-center gap-1.5">
                            <span v-if="i" aria-hidden="true">/</span>
                            <Link v-if="crumb.href && i < crumbs.length - 1" :href="crumb.href" class="hover:text-foreground hover:underline">{{ crumb.label }}</Link>
                            <span v-else :aria-current="i === crumbs.length - 1 ? 'page' : undefined">{{ crumb.label }}</span>
                        </li>
                    </ol>
                </nav>
                <h1 class="mt-1 text-[24px] leading-8 font-semibold">{{ title }}<slot name="title-suffix" /></h1>
                <p v-if="$slots.meta" class="mt-1 max-w-[70ch] text-[14px] text-muted-foreground"><slot name="meta" /></p>
            </div>
            <div v-if="$slots.actions" class="flex shrink-0 flex-wrap items-center gap-2" data-slot="page-actions"><slot name="actions" /></div>
        </div>
        <div v-if="$slots.notice" class="mt-4" :class="$slots.tabs ? '' : '-mb-2'"><slot name="notice" /></div>
        <div v-if="$slots.tabs" class="mt-4"><slot name="tabs" /></div>
    </header>
</template>
