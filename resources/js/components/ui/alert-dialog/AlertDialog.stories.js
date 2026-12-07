import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '.';
import { Button } from '../button';

const parts = {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
    Button,
};

const body = `
    <AlertDialogContent>
        <AlertDialogHeader>
            <AlertDialogTitle>Discard this draft?</AlertDialogTitle>
            <AlertDialogDescription>The report goes back to the last version you sent. This cannot be undone.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
            <AlertDialogCancel>Keep editing</AlertDialogCancel>
            <AlertDialogAction>Discard</AlertDialogAction>
        </AlertDialogFooter>
    </AlertDialogContent>`;

export default {
    title: 'UI/AlertDialog',
    component: AlertDialog,
};

export const Open = {
    render: () => ({
        components: parts,
        template: `<AlertDialog :default-open="true">${body}</AlertDialog>`,
    }),
};

export const WithTrigger = {
    render: () => ({
        components: parts,
        template: `
            <AlertDialog>
                <AlertDialogTrigger as-child><Button variant="destructive">Discard draft</Button></AlertDialogTrigger>
                ${body}
            </AlertDialog>`,
    }),
};
