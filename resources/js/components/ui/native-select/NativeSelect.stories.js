import { NativeSelect, NativeSelectOptGroup, NativeSelectOption } from '.';

export default {
    title: 'UI/NativeSelect',
    component: NativeSelect,
};

export const Default = {
    render: () => ({
        components: { NativeSelect, NativeSelectOption },
        template: `
            <div class="max-w-xs">
                <NativeSelect model-value="present">
                    <NativeSelectOption value="present">Present</NativeSelectOption>
                    <NativeSelectOption value="excused">Excused</NativeSelectOption>
                    <NativeSelectOption value="absent">Absent</NativeSelectOption>
                </NativeSelect>
            </div>`,
    }),
};

export const Grouped = {
    render: () => ({
        components: { NativeSelect, NativeSelectOptGroup, NativeSelectOption },
        template: `
            <div class="max-w-xs">
                <NativeSelect model-value="1-1">
                    <NativeSelectOptGroup label="1st Platoon">
                        <NativeSelectOption value="1-1">1st Squad</NativeSelectOption>
                        <NativeSelectOption value="1-2">2nd Squad</NativeSelectOption>
                    </NativeSelectOptGroup>
                    <NativeSelectOptGroup label="2nd Platoon">
                        <NativeSelectOption value="2-1">1st Squad</NativeSelectOption>
                    </NativeSelectOptGroup>
                </NativeSelect>
            </div>`,
    }),
};

export const Disabled = {
    render: () => ({
        components: { NativeSelect, NativeSelectOption },
        template: `
            <div class="max-w-xs">
                <NativeSelect disabled>
                    <NativeSelectOption value="">Choose a section</NativeSelectOption>
                </NativeSelect>
            </div>`,
    }),
};
