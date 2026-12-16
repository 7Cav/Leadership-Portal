<script setup>
import { computed, ref } from "vue";
import { router } from "@inertiajs/vue3";
import { PhImage, PhTrash, PhUploadSimple } from "@phosphor-icons/vue";
import { Button } from "@/components/ui/button";
import { copyText } from "@/lib/clipboard";
import { forumDate } from "@/lib/forumDate";
import { onHttpException } from "@/lib/httpError";

// A unit's patch (#757) on the roster's Admin tab: the image `{{patch}}`, the forum and the wiki show for it, its own or
// the nearest one above it. Whoever commands the unit uploads a PNG, JPEG or WebP; the server checks it and keeps only
// its own PNG redrawing of it, 200 pixels high. Removing the unit's own patch shows the one above it again.
const props = defineProps({
    // `{ address, current: { url, own, from, source, updatedAt, updatedBy } | null }` from the roster.
    patch: { type: Object, required: true },
    unitId: { type: Number, required: true },
});

const input = ref(null);
const error = ref(null);
const busy = ref(false);

const current = computed(() => props.patch.current);
const note = computed(() => {
    const patch = current.value;
    if (!patch)
        return "No patch yet, here or above. Upload one, and every unit under this one shows it until it has its own.";
    if (!patch.own)
        return `Shown from ${patch.from}. Upload one to give this unit its own.`;
    const how = patch.source === "wiki" ? "Imported from the wiki" : "Uploaded";

    return `${how}${patch.updatedBy ? ` by ${patch.updatedBy}` : ""}${patch.updatedAt ? ` on ${forumDate(patch.updatedAt)}` : ""}.`;
});

function pick() {
    input.value?.click();
}

function upload(event) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    busy.value = true;
    error.value = null;
    router.post(
        `/units/${props.unitId}/patch`,
        { patch: file },
        {
            forceFormData: true,
            preserveScroll: true,
            onError: (errors) =>
                (error.value =
                    errors.patch ?? Object.values(errors)[0] ?? null),
            onHttpException: onHttpException(
                "The patch was not saved",
                (text) => (error.value = text),
            ),
            onFinish: () => (busy.value = false),
        },
    );
}

function remove() {
    busy.value = true;
    error.value = null;
    router.delete(`/units/${props.unitId}/patch`, {
        preserveScroll: true,
        onHttpException: onHttpException(
            "The patch was not removed",
            (text) => (error.value = text),
        ),
        onFinish: () => (busy.value = false),
    });
}

function copyAddress() {
    copyText(props.patch.address, "Address copied", {
        description: "Use it on the wiki or anywhere the patch should show.",
    });
}
</script>

<template>
    <div
        class="space-y-3 rounded-lg border border-border p-4"
        data-testid="roster-patch"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-body font-semibold">Patch</h2>
                <p
                    class="text-caption text-muted-foreground"
                    data-testid="patch-note"
                >
                    {{ note }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    size="sm"
                    variant="secondary"
                    :disabled="busy"
                    data-testid="patch-upload"
                    @click="pick"
                >
                    <PhUploadSimple aria-hidden="true" />{{
                        current?.own ? "Replace patch" : "Upload patch"
                    }}
                </Button>
                <Button
                    v-if="current?.own"
                    size="sm"
                    variant="ghost"
                    :disabled="busy"
                    data-testid="patch-remove"
                    @click="remove"
                >
                    <PhTrash aria-hidden="true" />Remove
                </Button>
            </div>
        </div>
        <input
            ref="input"
            type="file"
            accept="image/png,image/jpeg,image/webp"
            class="hidden"
            data-testid="patch-file"
            @change="upload"
        />
        <div class="flex flex-wrap items-center gap-4">
            <img
                v-if="current"
                :src="current.url"
                alt="Unit patch"
                class="h-[100px] w-auto rounded border border-border bg-muted/40 object-contain"
                data-testid="patch-image"
            />
            <div
                v-else
                class="flex h-[100px] w-[100px] items-center justify-center rounded border border-dashed border-border text-muted-foreground"
            >
                <PhImage class="size-6" aria-hidden="true" />
            </div>
            <div class="min-w-0 space-y-1 text-caption text-muted-foreground">
                <p>
                    PNG, JPEG or WebP, up to 2 MB and 2000 pixels on a side. It
                    is saved 200 pixels high. One upload a minute.
                </p>
                <p>
                    Address for the wiki and the forum:
                    <button
                        type="button"
                        class="font-mono text-foreground underline-offset-2 hover:underline"
                        data-testid="patch-address"
                        @click="copyAddress"
                    >
                        {{ patch.address }}
                    </button>
                </p>
            </div>
        </div>
        <p
            v-if="error"
            role="alert"
            class="text-body text-destructive"
            data-testid="patch-error"
        >
            {{ error }}
        </p>
    </div>
</template>
