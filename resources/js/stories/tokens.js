// The colour tokens the Foundations page shows, by group (#795). Every colour variable app.css declares in :root is
// here: the story spec (stories/__tests__) fails when one is added to, renamed in or removed from app.css alone.
export const tokenGroups = [
    {
        title: 'Surfaces and text',
        tokens: [
            'background', 'foreground', 'card', 'card-foreground', 'popover', 'popover-foreground',
            'secondary', 'secondary-foreground', 'muted', 'muted-foreground', 'accent', 'accent-foreground',
            'border', 'input',
        ],
    },
    {
        title: 'Accent (cavalry gold — primary actions, active nav, focus ring, chart-1, today only)',
        tokens: ['primary', 'primary-foreground', 'ring', 'gold-ink', 'nav-active-icon'],
    },
    {
        title: 'Status (attendance and report state, never decoration)',
        tokens: ['success', 'warning', 'destructive', 'info'],
    },
    {
        title: 'Alert banners, the changelog bar and template table bands',
        tokens: ['alert-critical', 'alert-high', 'alert-medium', 'changelog', 'changelog-foreground', 'band-foreground'],
    },
    {
        title: 'Sidebar',
        tokens: [
            'sidebar', 'sidebar-foreground', 'sidebar-primary', 'sidebar-primary-foreground',
            'sidebar-accent', 'sidebar-accent-foreground', 'sidebar-border', 'sidebar-ring',
        ],
    },
    {
        title: 'Charts',
        tokens: ['chart-1', 'chart-2', 'chart-3', 'chart-4', 'chart-5'],
    },
];
