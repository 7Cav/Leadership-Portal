<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import Notice from '@/components/Notice.vue';

// The notice for troopers with wings in their AO but no aviator callsign there (18DEC26), shown only to the AO's HQ, who
// give callsigns on each trooper's page. Like the missing game ID notice it is not dismissible: it goes away once each of
// them has a callsign. Quieter than that one, since nothing breaks without a callsign. Shared by Home and the roster.
const props = defineProps({
    // `[{ game, staff, count, troopers: [{ id, name }] }]`, one entry per AO; empty when nobody is missing one.
    groups: { type: Array, default: () => [] },
});

const INLINE = 5;
const expanded = ref({});

const shown = (group) => (expanded.value[group.game] ? group.troopers : group.troopers.slice(0, INLINE));
const headline = (group) => `${group.count} ${group.count === 1 ? 'trooper has' : 'troopers have'} ${group.game} wings but no callsign`;
</script>

<template>
    <Notice v-if="props.groups.length" tone="info" data-testid="missing-callsigns-banner">
        <div v-for="group in props.groups" :key="group.game" class="[&+&]:mt-2" data-testid="missing-callsign-group">
            <p class="font-semibold">{{ headline(group) }}</p>
            <p class="text-muted-foreground">
                <template v-for="(trooper, index) in shown(group)" :key="trooper.id"
                    ><template v-if="index">, </template
                    ><Link :href="`/troopers/${trooper.id}`" class="text-foreground underline underline-offset-2" data-testid="missing-callsign-trooper">{{ trooper.name }}</Link></template
                >
                <button
                    v-if="group.troopers.length > INLINE"
                    type="button"
                    class="ml-1 font-medium text-foreground underline underline-offset-2"
                    :aria-expanded="!!expanded[group.game]"
                    data-testid="missing-callsign-toggle"
                    @click="expanded[group.game] = !expanded[group.game]"
                >
                    {{ expanded[group.game] ? 'Show fewer' : `Show all ${group.troopers.length}` }}
                </button>
            </p>
            <p class="mt-1">As {{ group.staff }}, give {{ group.count === 1 ? 'them a callsign' : 'each a callsign' }} on their trooper page, under Aviator callsign.</p>
        </div>
    </Notice>
</template>
