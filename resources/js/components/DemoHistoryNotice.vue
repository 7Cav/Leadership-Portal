<script setup>
import Notice from '@/components/Notice.vue';

// Demo history is held in the portal (#115, `demoHistory` from the server): generated roll calls, SP marks and reports
// count in the figures like real ones. Home, the roll call list and the report roll-up say so once above them (11DEC26).
</script>

<template>
    <Notice tone="info" quiet data-testid="demo-history-notice">
        These figures include demo weeks made for a demonstration. An Admin can remove them under Administration, Demo data.
    </Notice>
</template>
