import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Button } from "./Button.vue"

// Foundation A, "Field manual" (Story 10.2; prototype: stories/rework/foundation/FButton.vue). `primary` is gold and
// appears once per screen; `secondary` is the everyday button; `danger` stays quiet until hovered, so a destructive
// action never shouts from a row of buttons; `link` is underlined text for navigation that should not look like an
// action. Focus is the global gold outline (app.css `:focus-visible`), never removed here.
// On a touch screen every button's tap area reaches 6px past its edges (an empty ::after), so a 28px or 32px button
// takes a 40-44px tap without growing on screen (phone pass 13DEC26). A mouse keeps the drawn size.
export const buttonVariants = cva(
  "relative pointer-coarse:after:absolute pointer-coarse:after:-inset-1.5 pointer-coarse:after:content-[''] inline-flex shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-md border font-medium transition-[color,background-color,border-color,translate] duration-100 active:translate-y-px [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-55 aria-disabled:opacity-55 aria-invalid:border-destructive",
  {
    variants: {
      variant: {
        primary:
          "border-[color-mix(in_oklab,var(--primary)_70%,black)] bg-primary text-primary-foreground shadow-[inset_0_-1px_0_hsl(0_0%_0%/0.12)] hover:bg-[color-mix(in_oklab,var(--primary)_90%,black)]",
        secondary:
          "border-border bg-muted text-foreground hover:border-input hover:bg-accent",
        ghost:
          "border-transparent text-foreground hover:bg-muted",
        danger:
          "border-border bg-muted text-destructive hover:border-destructive hover:bg-destructive hover:text-white",
        link:
          "h-auto! border-transparent px-0! text-foreground underline decoration-foreground/40 underline-offset-2 hover:decoration-2 hover:decoration-foreground",
      },
      size: {
        "xs": "h-6 gap-1 px-2 text-caption [&_svg:not([class*='size-'])]:size-3",
        "sm": "h-7 gap-1.5 px-2.5 text-caption",
        "md": "h-8 px-3 text-body",
        "lg": "h-10 px-4 text-body",
        "icon-xs": "size-6 [&_svg:not([class*='size-'])]:size-3",
        "icon-sm": "size-7",
        "icon": "size-8",
        "icon-lg": "size-10",
      },
    },
    defaultVariants: {
      variant: "secondary",
      size: "md",
    },
  },
)
export type ButtonVariants = VariantProps<typeof buttonVariants>
