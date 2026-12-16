<script setup>
// "Ping on Discord" (Epic 9.1): one Discord direct message through CavBot, to an unsigned trooper to sign or to a
// section leader to post. A second ping within the hour asks to confirm inline (no browser dialog); the result is a toast.
import { computed, ref } from "vue";
import { toast } from "vue-sonner";
import { PhDiscordLogo } from "@phosphor-icons/vue";
import { postJson } from "@/lib/postJson";
import { messageFor, unreachable } from "@/composables/useRollcallAutosave";

const props = defineProps({
    sectionId: { type: Number, required: true },
    trooperId: { type: Number, default: null },
    reason: { type: String, required: true },
    week: { type: String, required: true },
    name: { type: String, required: true },
    last: { type: Object, default: null },
    unlinked: { type: Boolean, default: false },
    disabledReason: { type: String, default: null },
});

const sending = ref(false);
const confirming = ref(null);
const lastPing = ref(props.last);

const title = computed(() => {
    if (props.unlinked) return `No Discord account is linked to ${props.name}'s forum account`;
    if (props.disabledReason) return props.disabledReason;
    const what = props.reason === "rollcall-post" ? "post the roll call" : "sign";
    const before = lastPing.value ? ` (last ${lastPing.value.at} by ${lastPing.value.by})` : "";

    return `Ping ${props.name} on Discord to ${what}${before}`;
});

async function ping(confirm = false) {
    sending.value = true;
    try {
        const result = await postJson("/discord/ping", {
            section: props.sectionId,
            trooper: props.trooperId,
            reason: props.reason,
            week: props.week,
            confirm,
        }).catch(unreachable);
        if (!result.ok) {
            if (result.status === 409 && result.data?.confirm) {
                confirming.value = result.data.message;

                return;
            }
            toast.error("Not sent on Discord", { description: messageFor(result) });

            return;
        }
        confirming.value = null;
        lastPing.value = result.data.last;
        toast.success("Discord", { description: result.data.message });
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <span class="inline-flex items-center gap-1 text-caption" data-testid="discord-ping">
        <button
            v-if="!confirming"
            type="button"
            class="inline-flex size-6 items-center justify-center rounded text-muted-foreground hover:text-foreground disabled:opacity-40"
            :aria-label="title"
            :title="title"
            :disabled="sending || unlinked || !!disabledReason"
            data-testid="discord-ping-button"
            @click="ping(false)"
        >
            <PhDiscordLogo class="size-4" aria-hidden="true" />
        </button>
        <template v-else>
            <span class="text-muted-foreground">{{ confirming }}</span>
            <button type="button" class="font-semibold underline" :disabled="sending" data-testid="discord-ping-again" @click="ping(true)">Ping again</button>
            <button type="button" class="underline" data-testid="discord-ping-cancel" @click="confirming = null">Cancel</button>
        </template>
    </span>
</template>
