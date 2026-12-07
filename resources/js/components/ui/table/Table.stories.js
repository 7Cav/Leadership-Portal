import { Table, TableBody, TableCaption, TableCell, TableEmpty, TableFooter, TableHead, TableHeader, TableRow } from '.';
import { Badge } from '../badge';

const parts = { Table, TableBody, TableCaption, TableCell, TableEmpty, TableFooter, TableHead, TableHeader, TableRow, Badge };

// Made-up troopers: a story never shows a real one.
const rows = [
    { name: 'Pvt. A. Trooper', billet: 'Rifleman', status: 'Present', variant: 'success' },
    { name: 'Cpl. B. Trooper', billet: 'Team Leader', status: 'Excused', variant: 'info' },
    { name: 'PFC C. Trooper', billet: 'Automatic Rifleman', status: 'Absent', variant: 'danger' },
    { name: 'Sgt. D. Trooper', billet: 'Squad Leader', status: 'On leave', variant: 'warning' },
];

export default {
    title: 'UI/Table',
    component: Table,
};

export const WithRows = {
    render: () => ({
        components: parts,
        setup: () => ({ rows }),
        template: `
            <Table>
                <TableCaption>1st Squad · this week</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Trooper</TableHead>
                        <TableHead>Billet</TableHead>
                        <TableHead class="text-right">Status</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="row in rows" :key="row.name">
                        <TableCell class="font-medium">{{ row.name }}</TableCell>
                        <TableCell>{{ row.billet }}</TableCell>
                        <TableCell class="text-right"><Badge :variant="row.variant">{{ row.status }}</Badge></TableCell>
                    </TableRow>
                </TableBody>
                <TableFooter>
                    <TableRow>
                        <TableCell colspan="2">Present</TableCell>
                        <TableCell class="text-right">1 of 4</TableCell>
                    </TableRow>
                </TableFooter>
            </Table>`,
    }),
};

export const Empty = {
    render: () => ({
        components: parts,
        template: `
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Trooper</TableHead>
                        <TableHead>Billet</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableEmpty :colspan="2">No troopers in this section.</TableEmpty>
                </TableBody>
            </Table>`,
    }),
};
