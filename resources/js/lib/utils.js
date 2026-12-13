import { clsx } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

// shadcn-vue's class merger: later Tailwind utilities win over earlier conflicting ones, so a
// caller's `class` can override a component's defaults without `!important`. The portal's own type
// steps and shadow (app.css @theme) are registered, or twMerge would read `text-caption` as a colour
// and drop it, or the real colour, when the two meet.
const twMerge = extendTailwindMerge({
    extend: {
        theme: {
            text: ['page-title', 'heading', 'section', 'body', 'compact', 'caption', 'micro'],
            shadow: ['floating'],
        },
    },
});

export function cn(...inputs) {
    return twMerge(clsx(inputs));
}
