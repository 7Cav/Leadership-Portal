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
                <TabsContent value="matrix" class="pt-3">Attendance by week.</TabsContent>
                <TabsContent value="orbat" class="pt-3">The unit's order of battle.</TabsContent>
                <TabsContent value="strength" class="pt-3">Headcount over time.</TabsContent>
            </Tabs>`,
    }),
};

// Saved views on a list page: the count beside each, toned when it needs a look.
export const WithCounts = {
    render: () => ({
        components: { Tabs, TabsContent, TabsList, TabsTrigger },
        template: `
            <Tabs default-value="all" class="max-w-xl">
                <TabsList>
                    <TabsTrigger value="all" :count="1184">All troopers</TabsTrigger>
                    <TabsTrigger value="mine" :count="42">My unit</TabsTrigger>
                    <TabsTrigger value="unplaced" :count="3" count-tone="warn">Unplaced</TabsTrigger>
                </TabsList>
                <TabsContent value="all" class="pt-3">Every trooper in scope.</TabsContent>
                <TabsContent value="mine" class="pt-3">Your unit only.</TabsContent>
                <TabsContent value="unplaced" class="pt-3">Troopers with no section.</TabsContent>
            </Tabs>`,
    }),
};

// A small switch inside a panel.
export const Boxed = {
    render: () => ({
        components: { Tabs, TabsContent, TabsList, TabsTrigger },
        template: `
            <Tabs default-value="edit" class="max-w-md">
                <TabsList variant="boxed">
                    <TabsTrigger value="edit">Edit</TabsTrigger>
                    <TabsTrigger value="preview">Preview</TabsTrigger>
                </TabsList>
                <TabsContent value="edit" class="pt-3">Markdown source.</TabsContent>
                <TabsContent value="preview" class="pt-3">Rendered guide.</TabsContent>
            </Tabs>`,
    }),
};
