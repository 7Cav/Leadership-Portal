import {
    Command,
    CommandDialog,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
    CommandSeparator,
    CommandShortcut,
} from '.';

const parts = { Command, CommandDialog, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList, CommandSeparator, CommandShortcut };

const list = `
    <CommandInput placeholder="Find a trooper or a page…" />
    <CommandList>
        <CommandEmpty>Nothing matches.</CommandEmpty>
        <CommandGroup heading="Troopers">
            <CommandItem value="a-trooper">Pvt. A. Trooper</CommandItem>
            <CommandItem value="b-trooper">Cpl. B. Trooper</CommandItem>
        </CommandGroup>
        <CommandSeparator />
        <CommandGroup heading="Pages">
            <CommandItem value="roster">Roster<CommandShortcut>G R</CommandShortcut></CommandItem>
            <CommandItem value="reports">Reports<CommandShortcut>G P</CommandShortcut></CommandItem>
        </CommandGroup>
    </CommandList>`;

export default {
    title: 'UI/Command',
    component: Command,
};

export const Inline = {
    render: () => ({
        components: parts,
        template: `<Command class="max-w-md rounded-lg border">${list}</Command>`,
    }),
};

// The palette as a dialog, open on load (the trooper search uses the same pattern: a Command inside a Dialog).
export const DialogOpen = {
    render: () => ({
        components: parts,
        template: `<CommandDialog :default-open="true">${list}</CommandDialog>`,
    }),
};
