import { Card, CardAction, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '.';
import { Button } from '../button';

export default {
    title: 'UI/Card',
    component: Card,
};

export const Full = {
    render: () => ({
        components: { Card, CardAction, CardContent, CardDescription, CardFooter, CardHeader, CardTitle, Button },
        template: `
            <Card class="max-w-md">
                <CardHeader>
                    <CardTitle>Weekly report</CardTitle>
                    <CardDescription>Week ending Saturday · 1st Squad</CardDescription>
                    <CardAction><Button variant="secondary" size="sm">Edit</Button></CardAction>
                </CardHeader>
                <CardContent class="text-compact">
                    Attendance 92% · 2 on leave · 1 transfer pending.
                </CardContent>
                <CardFooter class="justify-end gap-2">
                    <Button variant="ghost">Preview</Button>
                    <Button variant="primary">Send</Button>
                </CardFooter>
            </Card>`,
    }),
};

export const ContentOnly = {
    render: () => ({
        components: { Card, CardContent },
        template: `
            <Card class="max-w-md">
                <CardContent class="text-compact">A panel with no header, the way the side panels use it.</CardContent>
            </Card>`,
    }),
};
