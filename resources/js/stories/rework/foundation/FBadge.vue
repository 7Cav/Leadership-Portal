<script setup>
import { Badge } from '@/components/ui/badge';

// Foundation A status label, now the real Badge (Story 10.2); kept under its prototype name so the picked mockups
// render unchanged (Story 10.25).
defineProps({
    tone: { type: String, default: 'neutral', validator: (value) => ['good', 'neutral', 'info', 'bad', 'warn', 'gold'].includes(value) },
});
</script>

<template>
    <Badge :variant="tone"><slot /></Badge>
</template>
