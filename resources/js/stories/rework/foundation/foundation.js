// Foundation A, "Field manual" (picked 7 December 2026 as the one foundation for every epic of the rework): the class
// recipes the picked mockups still share. Buttons, badges and notices are the real primitives (FButton, FBadge and
// FNotice wrap them, Story 10.25). The token values live in ../systems.css under `.sys-a`; wrap a story in that class.

export const SCOPE = 'sys-a';

export const text = {
    pageTitle: 'text-[24px] leading-8 font-semibold',
    section: 'text-[16px] leading-6 font-semibold',
    body: 'text-[14px] leading-[21px]',
    secondary: 'text-[12px] leading-[18px] text-muted-foreground',
    link: 'text-foreground underline underline-offset-2 decoration-foreground/40 hover:decoration-2 hover:decoration-foreground',
};

export const input =
    'block h-8 w-full rounded-md border border-input bg-card px-3 text-[14px] placeholder:text-muted-foreground focus:border-ring aria-[invalid=true]:border-destructive';

export const select = 'block h-8 w-full rounded-md border border-input bg-card px-2 text-[14px] focus:border-ring';

export const table = {
    wrap: 'overflow-hidden rounded-md border border-border bg-card',
    table: 'w-full border-collapse text-left text-[14px]',
    headRow: 'bg-muted',
    th: 'h-10 border-b border-border px-4 text-[12px] font-semibold text-muted-foreground whitespace-nowrap',
    row: 'h-11 border-b border-border last:border-b-0 hover:bg-muted/50',
    td: 'px-4 align-middle',
};

// A panel: a white box with a hairline border, no shadow.
export const panel = 'rounded-md border border-border bg-card';

// A popover or menu surface: the one place foundation A allows a shadow, because it floats over the page.
export const floating = 'rounded-md border border-border bg-card shadow-[0_8px_24px_-8px_hsl(75_20%_10%/0.25)]';

export const kbd = 'inline-grid h-5 min-w-5 place-items-center rounded border border-border bg-muted px-1 font-mono text-[11px] text-muted-foreground';
