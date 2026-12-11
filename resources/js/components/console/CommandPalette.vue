<script setup>
import { computed, ref, watch } from 'vue';
import { ListboxFilter } from 'reka-ui';
import { PhCommand, PhKeyReturn } from '@phosphor-icons/vue';
import { Command, CommandGroup, CommandItem, CommandList } from '@/components/ui/command';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import { Kbd } from '@/components/ui/kbd';
import { PALETTE, filterPalette } from '@/lib/console';

// Ctrl+K in the developer console (#834): snippets for the queue, the schedule, the logs and the caches. Choosing one
// puts it at the prompt of the open tab; nothing runs until Enter is pressed there.
const open = defineModel('open', { type: Boolean, default: false });
const emit = defineEmits(['pick']);

const query = ref('');
const groups = computed(() => filterPalette(PALETTE, query.value));
watch(open, (isOpen) => {
    if (isOpen) query.value = '';
});

function choose(item) {
    open.value = false;
    emit('pick', item.command);
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent :show-close-button="false" class="top-[12vh] translate-y-0 gap-0 overflow-hidden rounded-lg bg-popover p-0 shadow-floating sm:max-w-[600px]" data-testid="console-palette">
            <DialogTitle class="sr-only">Commands</DialogTitle>
            <DialogDescription class="sr-only">Find a command to put at the prompt. Nothing runs until you press Enter in the terminal.</DialogDescription>
            <!-- The list is filtered here, by every word typed, so the Command's own filter is off. -->
            <Command class="rounded-none bg-transparent" :ignore-filter="true">
                <label class="flex h-11 items-center gap-2.5 border-b border-border px-3.5">
                    <PhCommand class="size-4 text-muted-foreground" aria-hidden="true" />
                    <span class="sr-only">Find a command</span>
                    <ListboxFilter v-model="query" auto-focus placeholder="Find a command" class="min-w-0 flex-1 bg-transparent text-[14px] outline-hidden placeholder:text-muted-foreground" data-testid="console-palette-input" />
                    <Kbd>Esc</Kbd>
                </label>
                <CommandList class="max-h-[340px] p-1.5">
                    <p v-if="!groups.length" class="px-4 py-6 text-center text-[13px] text-muted-foreground">No command matches that.</p>
                    <CommandGroup v-for="group in groups" :key="group.label" :heading="group.label">
                        <CommandItem
                            v-for="item in group.items"
                            :key="item.command"
                            :value="item.command"
                            class="group flex items-center gap-3 rounded px-2.5 py-2"
                            :data-testid="`console-palette-${item.command}`"
                            @select="choose(item)"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-mono text-[13px]">{{ item.command }}</p>
                                <p class="text-[12px] text-muted-foreground">{{ item.does }}</p>
                            </div>
                            <PhKeyReturn class="size-4 text-muted-foreground opacity-0 group-data-highlighted:opacity-100" aria-hidden="true" />
                        </CommandItem>
                    </CommandGroup>
                </CommandList>
                <p class="border-t border-border bg-muted/50 px-3.5 py-2 text-[12px] text-muted-foreground">Enter puts the command at the prompt. Nothing runs until you press Enter in the terminal.</p>
            </Command>
        </DialogContent>
    </Dialog>
</template>
