<script setup>
import VAAttendanceGrid from './VAAttendanceGrid.vue';
import VCHeatWorkspace from './VCHeatWorkspace.vue';
import VARecordConsole from '../epic6/VARecordConsole.vue';

// Epic 4 as picked (7 December 2026): variant A's attendance tab of the roster for the section, the platoon and the
// LOA states; a trooper opens as a page, not in A's flyout. That page is shared with Epic 6, where variant A (Record
// console) was picked on 7 December 2026, so it replaces variant B's trooper page here. The LOA sync admin
// screen follows the Roster sync page picked in Epic 2 (variant C: runs on the left, the selected run on the right).
defineProps({
    screen: { type: String, required: true, validator: (value) => ['section', 'trooper', 'platoon', 'loa-stale', 'loa-never', 'loa-review'].includes(value) },
});
</script>

<template>
    <VARecordConsole v-if="screen === 'trooper'" screen="milpac" />
    <VCHeatWorkspace v-else-if="screen === 'loa-review'" screen="loa-review" />
    <VAAttendanceGrid v-else :screen="screen" />
</template>
