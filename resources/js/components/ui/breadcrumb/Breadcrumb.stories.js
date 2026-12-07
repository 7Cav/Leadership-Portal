import {
    Breadcrumb,
    BreadcrumbEllipsis,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '.';

const parts = { Breadcrumb, BreadcrumbEllipsis, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator };

export default {
    title: 'UI/Breadcrumb',
    component: Breadcrumb,
};

// The trail the app header shows: the viewer's scope, the nav group, then the page.
export const Trail = {
    render: () => ({
        components: parts,
        template: `
            <Breadcrumb>
                <BreadcrumbList>
                    <BreadcrumbItem>1/1/A/1-7</BreadcrumbItem>
                    <BreadcrumbSeparator />
                    <BreadcrumbItem><BreadcrumbLink href="#">Reports</BreadcrumbLink></BreadcrumbItem>
                    <BreadcrumbSeparator />
                    <BreadcrumbItem><BreadcrumbPage>Weekly report</BreadcrumbPage></BreadcrumbItem>
                </BreadcrumbList>
            </Breadcrumb>`,
    }),
};

export const Collapsed = {
    render: () => ({
        components: parts,
        template: `
            <Breadcrumb>
                <BreadcrumbList>
                    <BreadcrumbItem>7CAV</BreadcrumbItem>
                    <BreadcrumbSeparator />
                    <BreadcrumbItem><BreadcrumbEllipsis /></BreadcrumbItem>
                    <BreadcrumbSeparator />
                    <BreadcrumbItem><BreadcrumbPage>Trooper</BreadcrumbPage></BreadcrumbItem>
                </BreadcrumbList>
            </Breadcrumb>`,
    }),
};
