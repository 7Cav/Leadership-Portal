import V1QuietSidebar from './V1QuietSidebar.vue';
import '../systems.css';

// UI rework, Epic 1 (Access & shell, stories 1.4 to 1.16) on foundation A: variant 1 · Quiet sidebar.
// One sidebar with four destinations and one Admin entry; the rest moves into its page or the user menu. Admin pages share a tab row.
const screen = (name) => ({
    render: () => ({
        components: { V1QuietSidebar },
        setup: () => ({ name }),
        template: '<V1QuietSidebar :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 1 Access and shell/Variant 1 Quiet sidebar',
    parameters: { layout: 'fullscreen', docs: { description: { component: 'One sidebar with four destinations and one Admin entry; the rest moves into its page or the user menu. Admin pages share a tab row.' } } },
};

export const SignIn = { name: 'Sign in', ...screen('signin') };
export const SignInProblem = { name: 'Sign in · problem', ...screen('signin-error') };
export const Home = { name: 'Shell · menu open', ...screen('shell') };
export const ViewingAs = { name: 'Shell · viewing as', ...screen('shell-viewas') };
export const OrgStructure = { name: 'Admin · Org structure', ...screen('org') };
export const StaffGrants = { name: 'Admin · Staff grants', ...screen('grants') };
export const AuditLog = { name: 'Admin · Audit log', ...screen('audit') };
