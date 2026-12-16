<script setup>
// "PM the unsigned" (0.9.0) on the signatures step: one line per audience (the unsigned, or those who owe a make-up)
// with the forum PM link that opens a conversation to all of them at once, split when the list is longer than the
// forum lets one conversation invite (`groupPm.js`), and, only while cavbot2 is configured, "Message on Discord",
// which sends each of them a Discord direct message from the server. The leader reads what happened in a toast.
import { computed, ref } from "vue";
import { toast } from "vue-sonner";
import { PhChatCircleText, PhEnvelopeSimple } from "@phosphor-icons/vue";
import { Button } from "@/components/ui/button";
import { postJson } from "@/lib/postJson";
import { messageFor, unreachable } from "@/composables/useRollcallAutosave";
import { displayName } from "@/lib/rollcall";
import { groupPmLabel } from "@/lib/groupPm";

const props = defineProps({
    sectionId: { type: Number, required: true },
    week: { type: String, required: true },
    // `unsigned` or `makeup`: who the Discord message goes to, worked out again on the server.
    kind: { type: String, required: true },
    // "4 unsigned", "2 owe a make-up".
    label: { type: String, required: true },
    // `groupPmLinks()`: `{ links: [{ url, names }], left: [trooper] }`.
    pm: { type: Object, required: true },
    // cavbot2 is configured and the viewer may write here: offer "Message on Discord".
    discord: { type: Boolean, default: false },
    disabledReason: { type: String, default: null },
});

const sending = ref(false);
const leftOut = computed(() => props.pm.left.map(displayName).join(", "));

async function messageOnDiscord() {
    sending.value = true;
    try {
        const result = await postJson(
            `/rollcall/${props.sectionId}/discord/${props.kind}`,
            { week: props.week },
        ).catch(unreachable);
        if (!result.ok) {
            toast.error("Not sent on Discord", {
                description: messageFor(result),
            });

            return;
        }
        toast.success("Sent on Discord", { description: result.data.message });
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-x-3 gap-y-2 text-caption"
        :data-testid="`group-pm-${kind}`"
    >
        <span class="font-semibold tabular-nums">{{ label }}</span>
        <Button
            v-for="(link, index) in pm.links"
            :key="link.url"
            as-child
            variant="secondary"
            size="sm"
        >
            <a
                :href="link.url"
                target="_blank"
                rel="noopener noreferrer"
                :title="link.names.join(', ')"
                :data-testid="`group-pm-${kind}-link`"
            >
                <PhEnvelopeSimple aria-hidden="true" />{{
                    groupPmLabel(pm.links, index)
                }}<span class="sr-only"> (opens the forum in a new tab)</span>
            </a>
        </Button>
        <Button
            v-if="discord"
            variant="secondary"
            size="sm"
            :disabled="sending || Boolean(disabledReason)"
            :title="
                disabledReason ??
                'Send each of them a Discord direct message from CavBot'
            "
            :data-testid="`group-pm-${kind}-discord`"
            @click="messageOnDiscord"
        >
            <PhChatCircleText aria-hidden="true" />{{
                sending ? "Sending" : "Message on Discord"
            }}
        </Button>
        <span
            v-if="pm.left.length"
            class="text-muted-foreground"
            :data-testid="`group-pm-${kind}-left`"
            >No forum account: {{ leftOut }}</span
        >
    </div>
</template>
