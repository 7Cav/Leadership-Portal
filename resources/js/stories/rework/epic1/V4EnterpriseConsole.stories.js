import V4EnterpriseConsole from './V4EnterpriseConsole.vue';
import '../systems.css';

// UI rework, Epic 1 (Access & shell, stories 1.4 to 1.16) on foundation A: variant 4 · Enterprise console.
// What a top-10 company expects from Microsoft 365 admin, Salesforce, ServiceNow, Stripe and Workday: global header with search, help, notifications and account; grouped collapsible nav; breadcrumbs; saved views over a data grid with filters, columns, sorting, bulk actions and pagination; a record flyout; an identity-provider sign-in; the standard impersonation bar.
const screen = (name) => ({
    render: () => ({
        components: { V4EnterpriseConsole },
        setup: () => ({ name }),
        template: '<V4EnterpriseConsole :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 1 Access and shell/Variant 4 Enterprise console',
    parameters: { layout: 'fullscreen', docs: { description: { component: 'What a top-10 company expects from Microsoft 365 admin, Salesforce, ServiceNow, Stripe and Workday: global header with search, help, notifications and account; grouped collapsible nav; breadcrumbs; saved views over a data grid with filters, columns, sorting, bulk actions and pagination; a record flyout; an identity-provider sign-in; the standard impersonation bar.' } } },
};

export const SignIn = { name: 'Sign in', ...screen('signin') };
export const SignInProblem = { name: 'Sign in · problem', ...screen('signin-error') };
export const Home = { name: 'Shell · menu open', ...screen('shell') };
export const ViewingAs = { name: 'Shell · viewing as', ...screen('shell-viewas') };
export const OrgStructure = { name: 'Admin · Org structure', ...screen('org') };
export const StaffGrants = { name: 'Admin · Staff grants', ...screen('grants') };
export const AuditLog = { name: 'Admin · Audit log', ...screen('audit') };
