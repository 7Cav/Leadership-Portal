<script setup>
import { Button } from '@/components/ui/button';

// Foundation A button, now the real Button (Story 10.2), which took over `href`, `loading` and `block`; kept under its
// prototype name so the picked mockups render unchanged (Story 10.25).
defineProps({
    variant: { type: String, default: 'secondary', validator: (value) => ['primary', 'secondary', 'ghost', 'danger', 'link'].includes(value) },
    size: { type: String, default: 'md', validator: (value) => ['sm', 'md', 'lg'].includes(value) },
    href: { type: String, default: undefined },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    block: { type: Boolean, default: false },
});
</script>

<template>
    <Button :type="href ? undefined : 'button'" :variant="variant" :size="size" :href="href" :loading="loading" :disabled="disabled" :block="block"><slot /></Button>
</template>
