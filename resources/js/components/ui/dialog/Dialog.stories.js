import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '.';
import { Button } from '../button';
import { Label } from '../label';
import { Textarea } from '../textarea';

const parts = { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger, Button, Label, Textarea };

const body = `
    <DialogContent>
        <DialogHeader>
            <DialogTitle>Move trooper</DialogTitle>
            <DialogDescription>Moves are recorded in the audit log with your reason.</DialogDescription>
        </DialogHeader>
        <div class="grid gap-1.5">
            <Label for="story-dialog-reason">Reason</Label>
            <Textarea id="story-dialog-reason" placeholder="Why is this move needed?" />
        </div>
        <DialogFooter>
            <DialogClose as-child><Button variant="ghost">Cancel</Button></DialogClose>
            <Button variant="primary">Move</Button>
        </DialogFooter>
    </DialogContent>`;

export default {
    title: 'UI/Dialog',
    component: Dialog,
};

// Open on load, so it can be reviewed without clicking.
export const Open = {
    render: () => ({
        components: parts,
        template: `<Dialog :default-open="true">${body}</Dialog>`,
    }),
};

export const WithTrigger = {
    render: () => ({
        components: parts,
        template: `
            <Dialog>
                <DialogTrigger as-child><Button variant="secondary">Move trooper</Button></DialogTrigger>
                ${body}
            </Dialog>`,
    }),
};
