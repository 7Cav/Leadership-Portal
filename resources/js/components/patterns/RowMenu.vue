<script setup>
import { PhDotsThree } from '@phosphor-icons/vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';

// A row's "⋯" menu (Story 10.4, Epic 1): the row's less common actions in a dropdown. The default slot holds
// DropdownMenuItem elements. `label` names the row for a screen reader ("Actions for Pike.S").
defineProps({
    label: { type: String, required: true },
});
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger
            class="grid size-7 place-items-center rounded-md text-muted-foreground outline-none hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
            :aria-label="label"
            data-slot="row-menu"
        >
            <PhDotsThree class="size-5" weight="bold" aria-hidden="true" />
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end"><slot /></DropdownMenuContent>
    </DropdownMenu>
</template>
