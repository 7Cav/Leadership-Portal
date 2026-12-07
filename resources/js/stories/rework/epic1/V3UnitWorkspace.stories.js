import V3UnitWorkspace from './V3UnitWorkspace.vue';
import '../systems.css';

// UI rework, Epic 1 (Access & shell, stories 1.4 to 1.16) on foundation A: variant 3 · Unit workspace.
// Navigate by unit, not by feature: the sidebar is your command, each unit has Roll call, Report and Roster tabs. ⌘K for search, view-as and jumps. Admin is a separate console.
const screen = (name) => ({
    render: () => ({
        components: { V3UnitWorkspace },
        setup: () => ({ name }),
        template: '<V3UnitWorkspace :screen="name" />',
    }),
});

export default {
    title: 'Rework/Epic 1 Access and shell/Variant 3 Unit workspace',
    parameters: { layout: 'fullscreen', docs: { description: { component: 'Navigate by unit, not by feature: the sidebar is your command, each unit has Roll call, Report and Roster tabs. ⌘K for search, view-as and jumps. Admin is a separate console.' } } },
};

export const SignIn = { name: 'Sign in', ...screen('signin') };
export const SignInProblem = { name: 'Sign in · problem', ...screen('signin-error') };
export const Home = { name: 'Shell · menu open', ...screen('shell') };
export const ViewingAs = { name: 'Shell · viewing as', ...screen('shell-viewas') };
export const OrgStructure = { name: 'Admin · Org structure', ...screen('org') };
export const StaffGrants = { name: 'Admin · Staff grants', ...screen('grants') };
export const AuditLog = { name: 'Admin · Audit log', ...screen('audit') };
