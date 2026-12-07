import { ToggleGroup, ToggleGroupItem } from '.';

export default {
    title: 'UI/ToggleGroup',
    component: ToggleGroup,
};

// The portal's segmented control (the roster's filter chips, the matrix's weeks window, the changelog filter).
export const Segment = {
    render: () => ({
        components: { ToggleGroup, ToggleGroupItem },
        template: `
            <ToggleGroup type="single" variant="segment" default-value="week" class="rounded-md bg-muted p-0.5">
                <ToggleGroupItem value="week">Week</ToggleGroupItem>
                <ToggleGroupItem value="month">Month</ToggleGroupItem>
                <ToggleGroupItem value="quarter">Quarter</ToggleGroupItem>
            </ToggleGroup>`,
    }),
};

export const Outline = {
    render: () => ({
        components: { ToggleGroup, ToggleGroupItem },
        template: `
            <ToggleGroup type="multiple" variant="outline" :default-value="['present', 'excused']">
                <ToggleGroupItem value="present">Present</ToggleGroupItem>
                <ToggleGroupItem value="excused">Excused</ToggleGroupItem>
                <ToggleGroupItem value="absent">Absent</ToggleGroupItem>
            </ToggleGroup>`,
    }),
};

export const Disabled = {
    render: () => ({
        components: { ToggleGroup, ToggleGroupItem },
        template: `
            <ToggleGroup type="single" variant="outline" default-value="a" disabled>
                <ToggleGroupItem value="a">A</ToggleGroupItem>
                <ToggleGroupItem value="b">B</ToggleGroupItem>
            </ToggleGroup>`,
    }),
};
