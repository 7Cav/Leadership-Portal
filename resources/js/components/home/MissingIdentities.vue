<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import Notice from '@/components/Notice.vue';

// The top-of-page warning for troopers with no identity linked for the game their unit plays. A missing identity breaks
// the capture, presence, automatic make-ups and the staff report's server check, so this is loud and not dismissible:
// it goes away once the identities are linked. Shared by Home, the roll call and the roster.
const props = defineProps({
    // `[{ game, count, automatic, troopers: [{ id, name }] }]`, one entry per game; empty when nobody is missing one.
    // `automatic` is false for a game whose server is not read (attendance marked by hand, such as Battlefield 6): that game
    // gets no banner at all (06DEC26), since the capture misses nothing there; the warning icon on each row still says it.
    groups: { type: Array, default: () => [] },
    // "of your troopers" on Home; the roll call and roster speak of the page's own list.
    own: { type: Boolean, default: true },
});

const INLINE = 3;
const expanded = ref({});

function shown(group) {
    return expanded.value[group.game] ? group.troopers : group.troopers.slice(0, INLINE);
}

function explanation(group) {
    return `The game server can't see ${group.count === 1 ? 'this trooper' : 'these troopers'}, so their practice attendance and make-ups won't be recorded automatically.`;
}

// Only the games whose server is read: a missing link there costs attendance, so it is worth a banner.
const pressing = computed(() => props.groups.filter((group) => group.automatic !== false));
const total = computed(() => pressing.value.reduce((sum, group) => sum + group.count, 0));

function headline(group) {
    const who = group.count === 1 ? (props.own ? 'of your troopers has' : 'trooper has') : props.own ? 'of your troopers have' : 'troopers have';

    // A game read by one ID kind (EOS on HLL Vietnam) asks for that kind by name.
    return `${group.count} ${who} no ${group.game} ${group.kind ?? 'identity'} linked`;
}
</script>

<template>
    <Notice v-if="pressing.length" tone="warning" data-testid="missing-identities-banner">
        <div v-for="group in pressing" :key="group.game" class="[&+&]:mt-2" data-testid="missing-identity-group">
            <p class="font-semibold">{{ headline(group) }}</p>
            <p class="text-muted-foreground">
                {{ shown(group).map((t) => t.name).join(', ') }}
                <button
                    v-if="group.troopers.length > INLINE"
                    type="button"
                    class="ml-1 font-medium text-foreground underline underline-offset-2"
                    :aria-expanded="!!expanded[group.game]"
                    data-testid="missing-identity-toggle"
                    @click="expanded[group.game] = !expanded[group.game]"
                >
                    {{ expanded[group.game] ? 'Show fewer' : `Show all ${group.troopers.length}` }}
                </button>
            </p>
            <p class="mt-1" data-testid="missing-identity-consequence">{{ explanation(group) }}</p>
        </div>
        <template #action>
            <Button size="sm" variant="secondary" class="w-full sm:w-auto" as-child>
                <Link href="/game-identities" data-testid="missing-identities-link">{{ total === 1 ? 'Link it on Game identities' : 'Link them on Game identities' }}</Link>
            </Button>
        </template>
    </Notice>
</template>
