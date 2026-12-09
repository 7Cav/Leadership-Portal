import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Badge } from "./Badge.vue"

// Foundation A status label (Story 10.2; prototype: stories/rework/foundation/FBadge.vue): a word in a round outline,
// coloured by meaning. A status always carries a word; the colour only repeats it. `neutral` is for plain states
// (Excused, Expired) that need no decision; `gold` is the one accent, so it is rare.
export const badgeVariants = cva(
  "inline-flex h-[22px] w-fit shrink-0 items-center justify-center gap-1 overflow-hidden whitespace-nowrap rounded-full border px-2 text-caption font-medium [&>svg]:pointer-events-none [&>svg]:size-3 aria-invalid:border-destructive",
  {
    variants: {
      variant: {
        good: "border-success/50 text-success",
        neutral: "border-border text-muted-foreground",
        info: "border-info/50 text-info",
        bad: "border-destructive/50 text-destructive",
        warn: "border-warning/60 text-warning",
        gold: "border-[color-mix(in_oklab,var(--primary)_60%,transparent)] text-gold-ink",
      },
    },
    defaultVariants: {
      variant: "neutral",
    },
  },
)
export type BadgeVariants = VariantProps<typeof badgeVariants>
