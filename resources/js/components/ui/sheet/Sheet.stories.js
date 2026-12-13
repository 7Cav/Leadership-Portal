import { Sheet, SheetClose, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle, SheetTrigger } from '.';
import { Button } from '../button';

const parts = { Sheet, SheetClose, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle, SheetTrigger, Button };

const sides = ['right', 'left', 'top', 'bottom'];

const content = (side) => `
    <SheetContent side="${side}">
        <SheetHeader>
            <SheetTitle>Unmatched players</SheetTitle>
            <SheetDescription>Players the capture could not tie to a trooper.</SheetDescription>
        </SheetHeader>
        <p class="px-4 text-compact text-muted-foreground">Opens from the ${side}.</p>
        <SheetFooter>
            <SheetClose as-child><Button variant="secondary">Close</Button></SheetClose>
        </SheetFooter>
    </SheetContent>`;

export default {
    title: 'UI/Sheet',
    component: Sheet,
};

// Open on load from the right, the side the portal uses.
export const Open = {
    render: () => ({
        components: parts,
        template: `<Sheet :default-open="true">${content('right')}</Sheet>`,
    }),
};

export const Sides = {
    render: () => ({
        components: parts,
        template: `
            <div class="flex flex-wrap gap-2">
                ${sides
                    .map(
                        (side) => `
                <Sheet>
                    <SheetTrigger as-child><Button variant="secondary">${side}</Button></SheetTrigger>
                    ${content(side)}
                </Sheet>`,
                    )
                    .join('')}
            </div>`,
    }),
};
