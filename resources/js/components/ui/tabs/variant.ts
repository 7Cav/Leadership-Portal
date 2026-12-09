import type { ComputedRef, InjectionKey } from "vue"

// The look a TabsList hands its triggers (underline or boxed).
export const TABS_VARIANT: InjectionKey<ComputedRef<"underline" | "boxed">> = Symbol("tabs-variant")
