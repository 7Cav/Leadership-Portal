<script setup>
// "Read replies now" on a posted roll call: reads this week's thread right away instead of at the hourly run, then
// the page reloads its rows. For Admins, the test signer: their own replies on the thread are read as one trooper's on
// the roll call, so the reader can be tried on a live thread by someone on no roll call. Admins only, off until set,
// and it lapses on its own after a day.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { toast } from 'vue-sonner';
import { PhArrowsClockwise } from '@phosphor-icons/vue';
import { Button } from '@/components/ui/button';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { postJson } from '@/lib/postJson';
import { messageFor, unreachable } from '@/composables/useRollcallAutosave';
import { displayName } from '@/lib/rollcall';
import { forumDateTime } from '@/lib/forumDate';

const props = defineProps({
    sectionId: { type: Number, required: true },
    week: { type: String, required: true },
    // `{ canRead, autoRead, canTestSign, testSigner: { trooperId, until, mine } | null }` from the page.
    replies: { type: Object, required: true },
    troopers: { type: Array, default: () => [] },
    disabledReason: { type: String, default: null },
});
const emit = defineEmits(['read']);

const reading = ref(false);
const signer = ref(props.replies.testSigner ?? null);
const savingSigner = ref(false);
const choices = computed(() => props.troopers.map((t) => ({ id: t.id, name: displayName(t) })));
const signerName = computed(() => choices.value.find((t) => t.id === signer.value?.trooperId)?.name ?? 'a trooper');

const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;

async function readNow() {
    reading.value = true;
    try {
        const result = await postJson(`/rollcall/${props.sectionId}/replies/read`, { week: props.week }).catch(unreachable);
        if (!result.ok) {
            toast.error('Could not read the replies', {
                description: messageFor(result),
            });
            if (result.status === 409 && result.data?.locked) emit('read', { locked: true });

            return;
        }
        const { signed, cleared, unrecognised } = result.data;
        const parts = [];
        if (cleared) parts.push(`${plural(cleared, 'signature', 'signatures')} taken back`);
        if (unrecognised) parts.push(`${plural(unrecognised, 'reply', 'replies')} with no answer recognised`);
        toast.success(signed ? `Read the thread: ${plural(signed, 'signature', 'signatures')} set` : 'Read the thread: nothing new', {
            description: parts.length ? `${parts.join(', ')}.` : undefined,
        });
        emit('read', result.data);
    } finally {
        reading.value = false;
    }
}

// Demo mode: read the thread by itself every few seconds while this is on screen, quietly; only a read that set or took
// back a signature says so and reloads the rows.
const AUTO_READ_MS = 10000;
let timer = null;
let busy = false;
async function autoRead() {
    if (busy || reading.value || document.hidden || props.disabledReason) return;
    busy = true;
    try {
        const result = await postJson(`/rollcall/${props.sectionId}/replies/read`, { week: props.week, auto: true }).catch(() => null);
        if (!result?.ok) return;
        const { signed, cleared } = result.data;
        if (!signed && !cleared) return;
        toast.success(
            signed
                ? `Read the thread: ${plural(signed, 'signature', 'signatures')} set`
                : `Read the thread: ${plural(cleared, 'signature', 'signatures')} taken back`,
        );
        emit('read', result.data);
    } finally {
        busy = false;
    }
}
onMounted(() => {
    if (props.replies.autoRead) timer = setInterval(autoRead, AUTO_READ_MS);
});
onBeforeUnmount(() => clearInterval(timer));

async function setSigner(value) {
    savingSigner.value = true;
    try {
        const trooperId = value === '' || value === null ? null : Number(value);
        const result = await postJson(`/rollcall/${props.sectionId}/replies/test-signer`, { week: props.week, trooper_id: trooperId }).catch(unreachable);
        if (!result.ok) {
            toast.error('Could not set the test signer', {
                description: messageFor(result),
            });

            return;
        }
        signer.value = result.data.testSigner;
        toast.success(signer.value ? `Your replies now count as ${signerName.value}'s` : 'Test signer cleared');
    } finally {
        savingSigner.value = false;
    }
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-caption" data-testid="replies-read-now">
        <Button
            v-if="replies.canRead"
            variant="secondary"
            size="sm"
            :disabled="reading || Boolean(disabledReason)"
            :title="disabledReason ?? 'Read the replies in the roll call thread now'"
            data-testid="read-replies-now"
            @click="readNow"
        >
            <PhArrowsClockwise :class="reading && 'animate-spin'" />{{ reading ? 'Reading the thread' : 'Read replies now' }}
        </Button>
        <span v-if="replies.autoRead" class="text-muted-foreground" data-testid="auto-read">Demo mode: replies are read every 10 seconds</span>
        <div v-if="replies.canTestSign" class="flex flex-wrap items-center gap-2 text-muted-foreground" data-testid="test-signer">
            <label for="test-signer" class="whitespace-nowrap">Test signer (Admin): my replies count as</label>
            <div class="w-48">
                <NativeSelect
                    id="test-signer"
                    class="h-7 text-caption"
                    :model-value="signer?.trooperId ?? ''"
                    :disabled="savingSigner || Boolean(disabledReason)"
                    data-testid="test-signer-pick"
                    @update:model-value="setSigner"
                >
                    <NativeSelectOption value="">Nobody (off)</NativeSelectOption>
                    <NativeSelectOption v-for="t in choices" :key="t.id" :value="t.id">{{ t.name }}</NativeSelectOption>
                </NativeSelect>
            </div>
            <span v-if="signer" class="whitespace-nowrap" data-testid="test-signer-until">until {{ forumDateTime(signer.until) }}Z</span>
        </div>
    </div>
</template>
