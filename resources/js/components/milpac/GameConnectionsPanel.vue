<script setup>
// A trooper's game connections (#175, variant B "nine-game grid"): one tile per game with the ID they are linked by
// and the last Cav week a capture saw them in it. A leader with the trooper in scope links, changes or removes an ID
// here through the same routes the link-identity page uses; the server checks scope again.
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import MilpacPanel from '@/components/milpac/MilpacPanel.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { onHttpException } from '@/lib/httpError';
import { weekLabel } from '@/lib/roster';
import { toast } from 'vue-sonner';

const props = defineProps({
    trooperId: { type: Number, required: true },
    connections: { type: Object, required: true },
});

const editing = ref(null);
const form = useForm({ platform_id: '', id_kind: '' });

function open(game) {
    form.clearErrors();
    form.platform_id = game.linked?.platformId ?? '';
    form.id_kind = game.linked?.idKind ?? game.idKinds[0] ?? '';
    editing.value = game.slug;
}

function save(game) {
    form.put(`/game-identities/${props.trooperId}/${game.slug}`, {
        preserveScroll: true,
        onSuccess: () => {
            toast.success(`${game.abbreviation ?? game.name} ID saved`);
            editing.value = null;
        },
        onHttpException: onHttpException('The ID was not saved', (message) => toast.error(message)),
    });
}

function unlink(game) {
    router.delete(`/game-identities/${props.trooperId}/${game.slug}`, {
        preserveScroll: true,
        onSuccess: () => toast.success(`${game.abbreviation ?? game.name} ID removed`),
        onHttpException: onHttpException('The ID was not removed', (message) => toast.error(message)),
    });
}

const linkedCount = () => props.connections.games.filter((game) => game.linked).length;
</script>

<template>
    <MilpacPanel title="Game connections" data-testid="game-connections-panel">
        <template #count>
            <Badge variant="neutral" class="rounded-full tabular-nums" data-testid="game-connections-count">{{ linkedCount() }} of {{ connections.games.length }}</Badge>
        </template>

        <ul class="grid gap-px bg-border sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="game in connections.games" :key="game.slug" class="flex flex-col gap-1 bg-card px-4 py-3 text-compact" :data-testid="`game-connection-${game.slug}`">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-medium">{{ game.name }}</span>
                    <Badge v-if="game.retired" variant="neutral">Retired</Badge>
                </div>

                <template v-if="editing === game.slug">
                    <form class="flex flex-col gap-2" @submit.prevent="save(game)">
                        <select v-if="game.idKinds.length > 1" v-model="form.id_kind" class="rounded-md border border-border bg-background px-2 py-1" :data-testid="`game-connection-kind-${game.slug}`" aria-label="ID kind">
                            <option v-for="kind in game.idKinds" :key="kind" :value="kind">{{ kind }}</option>
                        </select>
                        <Input v-model="form.platform_id" :aria-label="`${game.name} player ID`" :aria-invalid="!!form.errors.platform_id" :data-testid="`game-connection-input-${game.slug}`" />
                        <p v-if="form.errors.platform_id" class="text-caption text-destructive">{{ form.errors.platform_id }}</p>
                        <div class="flex gap-2">
                            <Button variant="primary" size="sm" type="submit" :disabled="form.processing || !form.platform_id" :data-testid="`game-connection-save-${game.slug}`">Save</Button>
                            <Button variant="secondary" size="sm" type="button" @click="editing = null">Cancel</Button>
                        </div>
                    </form>
                </template>
                <template v-else>
                    <p v-if="game.linked" class="truncate font-mono text-caption" :title="game.linked.platformId">
                        <span class="text-muted-foreground">{{ game.linked.idKind }}:</span> {{ game.linked.platformId }}
                    </p>
                    <p v-else class="text-muted-foreground">Not linked</p>
                    <p class="text-caption text-muted-foreground" :data-testid="`game-connection-seen-${game.slug}`">
                        {{ game.lastSeenWeek ? `Last seen in the week of ${weekLabel(game.lastSeenWeek)}` : 'Not seen by a capture' }}
                    </p>
                    <div v-if="game.editable" class="flex gap-2 pt-1">
                        <Button variant="secondary" size="sm" :data-testid="`game-connection-edit-${game.slug}`" @click="open(game)">{{ game.linked ? 'Change' : 'Link' }}</Button>
                        <Button v-if="game.linked" variant="ghost" size="sm" :data-testid="`game-connection-remove-${game.slug}`" @click="unlink(game)">Remove</Button>
                    </div>
                </template>
            </li>
        </ul>
    </MilpacPanel>
</template>
