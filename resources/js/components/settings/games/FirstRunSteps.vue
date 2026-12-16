<script setup>
import { PhArrowsClockwise, PhCheck, PhPlus, PhWarningCircle } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { ENV_KEYS } from '@/lib/gameReading';

// Games and servers on a portal with no games yet (Story 10.19, variant B's first run): three numbered steps before
// attendance can be read from a server. Adding a game comes first, as nothing else works without one.
defineProps({
    // `[{ value, label, credentialsSet }]`.
    credentials: { type: Array, default: () => [] },
    fetching: { type: Boolean, default: false },
});
const emit = defineEmits(['add', 'fetch']);
</script>

<template>
    <ol class="max-w-[720px] space-y-3" data-testid="first-run">
        <li class="flex gap-4 rounded-md border border-primary bg-card px-5 py-4">
            <span class="grid size-7 shrink-0 place-items-center rounded-full bg-primary text-compact font-semibold text-primary-foreground">1</span>
            <div class="flex-1">
                <p class="font-semibold">Add the games the regiment plays</p>
                <p class="text-compact text-muted-foreground">Troopers link one identity per game. Nothing else works until a game is here.</p>
                <Button variant="primary" class="mt-3" data-testid="first-run-add" @click="emit('add')"><PhPlus aria-hidden="true" />Add a game</Button>
            </div>
        </li>
        <li class="flex gap-4 rounded-md border border-border bg-card px-5 py-4">
            <span class="grid size-7 shrink-0 place-items-center rounded-full border border-border text-compact font-semibold text-muted-foreground">2</span>
            <div class="flex-1">
                <p class="font-semibold">Set the server keys</p>
                <p class="text-compact text-muted-foreground">They live in env, not on this page.</p>
                <ul class="mt-2 space-y-0.5 text-compact" data-testid="credentials">
                    <li v-for="key in credentials" :key="key.value" class="flex items-center gap-2" :data-testid="`credentials-${key.value}`">
                        <PhCheck v-if="key.credentialsSet" class="size-3.5 text-success" weight="bold" aria-hidden="true" />
                        <PhWarningCircle v-else class="size-3.5 text-warning" weight="fill" aria-hidden="true" />
                        {{ key.label }}: {{ key.credentialsSet ? 'set' : 'not set' }}
                        <span v-if="!key.credentialsSet && ENV_KEYS[key.value]" class="font-mono text-caption text-muted-foreground">{{ ENV_KEYS[key.value] }}</span>
                    </li>
                </ul>
            </div>
        </li>
        <li class="flex gap-4 rounded-md border border-border bg-card px-5 py-4 text-muted-foreground">
            <span class="grid size-7 shrink-0 place-items-center rounded-full border border-border text-compact font-semibold">3</span>
            <div class="flex-1">
                <p class="font-semibold">Fetch the servers and pick the training ones</p>
                <p class="text-compact">Once a game is added. Only a training server you pick is read.</p>
                <!-- Fetching still works before a game is added: it lists the servers each key can see. -->
                <Button size="sm" class="mt-3" :disabled="fetching" data-testid="fetch-servers" @click="emit('fetch')">
                    <PhArrowsClockwise aria-hidden="true" />{{ fetching ? 'Fetching' : 'Fetch servers' }}
                </Button>
            </div>
        </li>
    </ol>
</template>
