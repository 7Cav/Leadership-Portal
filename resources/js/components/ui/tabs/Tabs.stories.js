import { Tabs, TabsContent, TabsList, TabsTrigger } from '.';

export default {
    title: 'UI/Tabs',
    component: Tabs,
};

export const Default = {
    render: () => ({
        components: { Tabs, TabsContent, TabsList, TabsTrigger },
        template: `
            <Tabs default-value="matrix" class="max-w-md">
                <TabsList>
                    <TabsTrigger value="matrix">Matrix</TabsTrigger>
                    <TabsTrigger value="orbat">ORBAT</TabsTrigger>
                    <TabsTrigger value="strength">Strength</TabsTrigger>
                    <TabsTrigger value="archive" disabled>Archive</TabsTrigger>
                </TabsList>
                <TabsContent value="matrix" class="text-[13px]">Attendance by week.</TabsContent>
                <TabsContent value="orbat" class="text-[13px]">The unit's order of battle.</TabsContent>
                <TabsContent value="strength" class="text-[13px]">Headcount over time.</TabsContent>
            </Tabs>`,
    }),
};
