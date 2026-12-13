<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { PhArrowsLeftRight, PhDownloadSimple, PhUploadSimple } from '@phosphor-icons/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import Notice from '@/components/Notice.vue';
import PageHeader from '@/components/patterns/PageHeader.vue';
import { sessionEnded } from '@/lib/postJson';
import { zuluTime } from '@/lib/forumDate';

// Settings → Data transfer (temporary). Moves one portal's data into another: export on the old portal, import on the
// new one. Everything below the switch shows only while "Data transfer options enabled" is on.
const props = defineProps({
    enabled: { type: Boolean, required: true },
    // When the switch turns itself off, and after how many hours.
    until: { type: String, default: null },
    hours: { type: Number, default: 2 },
    // Admins export and import; S6 HQ who are not Admins only see the switch.
    canMove: { type: Boolean, default: true },
    host: { type: String, required: true },
    chunkBytes: { type: Number, required: true },
    minPassphrase: { type: Number, required: true },
    upload: { type: Object, default: null },
    backups: { type: Array, default: () => [] },
    status: { type: Object, default: null },
    check: { type: Object, default: null },
    error: { type: String, default: null },
    csrfToken: { type: String, default: '' },
});

const page = usePage();
const viewAs = computed(() => page.props.viewAs ?? null);

const switchForm = useForm({ on: false });
function toggle() {
    switchForm.on = !props.enabled;
    switchForm.post('/settings/data-transfer/switch', {
        preserveScroll: true,
        onSuccess: () => toast.success(switchForm.on ? 'Data transfer options are on' : 'Data transfer options are off'),
    });
}

const size = (bytes) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
const count = (value) => Number(value).toLocaleString('en-US');
const when = (iso) => (iso ? new Date(iso).toISOString().slice(0, 16).replace('T', ' ') + 'Z' : '');

// Export: a plain form post, so the browser saves the streamed file as it arrives.
const exportPassphrase = ref('');
const exportReady = computed(() => exportPassphrase.value.length >= props.minPassphrase && !viewAs.value);

// Import, step 1: upload the file in chunks (each well under the proxy's body limit).
const file = ref(null);
const uploading = ref(false);
const uploaded = ref(0);
function xsrfToken() {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}
async function sendFile() {
    if (!file.value) return;
    uploading.value = true;
    uploaded.value = 0;
    const total = Math.max(1, Math.ceil(file.value.size / props.chunkBytes));
    try {
        for (let index = 0; index < total; index++) {
            const body = new FormData();
            body.append('chunk', file.value.slice(index * props.chunkBytes, (index + 1) * props.chunkBytes), 'chunk');
            body.append('index', String(index));
            body.append('total', String(total));
            const response = await fetch('/settings/data-transfer/upload', {
                method: 'POST',
                credentials: 'same-origin',
                redirect: 'manual',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
                body,
            });
            if (!response.ok) {
                throw new Error(sessionEnded(response.status) ? 'Your session ended. Reload and sign in again.' : `The upload stopped (error ${response.status}). Try again.`);
            }
            uploaded.value = Math.min(file.value.size, (index + 1) * props.chunkBytes);
        }
        toast.success('Uploaded');
        router.reload({ only: ['upload'] });
    } catch (error) {
        toast.error(error.message);
    } finally {
        uploading.value = false;
    }
}

// Step 2: check it (reads the whole file, changes nothing). Step 3: replace this portal's data.
const importForm = useForm({ passphrase: '', confirm: '', leave_out_demo: true });
function checkFile() {
    importForm.transform((data) => ({ passphrase: data.passphrase })).post('/settings/data-transfer/check', { preserveScroll: true });
}
function runImport() {
    importForm.transform((data) => data).post('/settings/data-transfer/import', { preserveScroll: true });
}
const canImport = computed(() => props.check && importForm.confirm.trim() === props.host && importForm.passphrase.length >= props.minPassphrase && !busy.value && !viewAs.value);

const restoreForm = useForm({ backup: '', passphrase: '', confirm: '' });
function restore(name) {
    restoreForm.backup = name;
    restoreForm.post('/settings/data-transfer/restore', { preserveScroll: true });
}

// The running import: polled until it ends. Once the data is swapped everyone is signed out, so a 401 here means done.
const live = ref(props.status);
watch(() => props.status, (value) => (live.value = value));
const busy = computed(() => ['queued', 'running'].includes(live.value?.state));
const signedOut = ref(false);
let timer = null;
async function poll() {
    try {
        const response = await fetch('/settings/data-transfer/status', { credentials: 'same-origin', redirect: 'manual', headers: { Accept: 'application/json' } });
        if (sessionEnded(response.status) || response.type === 'opaqueredirect') {
            signedOut.value = true;
            return;
        }
        if (response.ok) live.value = await response.json();
    } catch {
        // try again on the next tick
    }
    timer = setTimeout(poll, 3000);
}
watch(busy, (value) => {
    clearTimeout(timer);
    if (value) timer = setTimeout(poll, 3000);
}, { immediate: true });
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <Head title="Data transfer · 7Cav Leadership Portal" />

    <PageHeader title="Data transfer" class="mb-5! border-b-0! pb-0!">
        <template #meta>Moves one portal's data into another: export on the old portal, import on the new one. Turn it off when the move is done.</template>
    </PageHeader>

    <div class="max-w-[760px] space-y-6">
        <section class="flex flex-wrap items-start justify-between gap-4 rounded-md border border-border bg-card px-6 py-5" aria-labelledby="dt-switch-title" data-testid="data-transfer-switch">
            <div class="min-w-0 flex-[1_1_24rem]">
                <h2 id="dt-switch-title" class="flex items-center gap-2 font-semibold">
                    Data transfer options enabled
                    <span :class="['rounded-full px-2 py-0.5 text-[11px] font-medium', enabled ? 'bg-success/15 text-success' : 'bg-muted text-muted-foreground']" data-testid="data-transfer-state">{{ enabled ? 'On' : 'Off' }}</span>
                </h2>
                <p class="mt-1 text-[13px] text-muted-foreground" data-testid="data-transfer-hint">
                    <template v-if="enabled && until">Turns itself off at {{ zuluTime(until) }}. </template>
                    <template v-else>Turns itself off {{ hours }} hours after it is turned on. </template>Shows Export and Import for Admins. An import turns it off again.
                </p>
            </div>
            <Button :variant="enabled ? 'secondary' : 'primary'" :disabled="Boolean(viewAs) || switchForm.processing" data-testid="data-transfer-toggle" @click="toggle">
                {{ enabled ? 'Turn off' : 'Turn on' }}
            </Button>
        </section>

        <Notice v-if="signedOut" tone="success" title="Import finished">Everyone was signed out. Sign in again to see the result.</Notice>
        <Notice v-else-if="busy" tone="info" :title="`${live.label} running`" data-testid="status-running">{{ live.step }}. This page updates by itself; keep it open.</Notice>
        <Notice v-else-if="live?.state === 'failed'" tone="critical" :title="`${live.label} failed`" data-testid="status-failed">{{ live.message }}</Notice>
        <Notice v-else-if="live?.state === 'done'" tone="success" :title="`${live.label} done`" data-testid="status-done">
            {{ count(live.summary.rows) }} rows and {{ count(live.summary.files) }} uploads from {{ live.summary.source }}, finished {{ when(live.finished_at) }}.
            The data it replaced is in backup {{ live.summary.backup }}.
        </Notice>
        <Notice v-if="error" tone="critical" data-testid="error">{{ error }}</Notice>

        <template v-if="enabled && canMove">
            <section class="rounded-md border border-border bg-card px-6 py-5" aria-labelledby="dt-export-title" data-testid="export">
                <h2 id="dt-export-title" class="font-semibold">Export this portal</h2>
                <p class="mb-4 text-[13px] text-muted-foreground">
                    Everything except sign-ins, the cache and queued jobs: setup, history and uploads (unit patches, counseling documents). The file is
                    encrypted with the passphrase; the import asks for it.
                </p>
                <form method="post" action="/settings/data-transfer/export" class="flex flex-wrap items-end gap-3">
                    <input type="hidden" name="_token" :value="csrfToken" />
                    <div class="min-w-0 flex-[1_1_18rem]">
                        <Label for="dt-export-pass" class="mb-1.5 text-[13px] font-semibold text-foreground">Passphrase</Label>
                        <Input id="dt-export-pass" v-model="exportPassphrase" name="passphrase" type="password" autocomplete="new-password" data-testid="export-passphrase" />
                        <p class="mt-1 text-[12px] text-muted-foreground">At least {{ minPassphrase }} characters. Keep it apart from the file.</p>
                    </div>
                    <Button type="submit" variant="primary" :disabled="!exportReady" data-testid="export-download"><PhDownloadSimple aria-hidden="true" />Download export</Button>
                </form>
            </section>

            <section class="rounded-md border border-border bg-card px-6 py-5" aria-labelledby="dt-import-title" data-testid="import">
                <h2 id="dt-import-title" class="font-semibold">Import into this portal</h2>
                <p class="mb-4 text-[13px] text-muted-foreground">
                    Replaces all of {{ host }}'s data with the file's. A backup of what is here now is made first. Both portals must run the same release.
                </p>

                <div class="flex flex-wrap items-end gap-3">
                    <div class="min-w-0 flex-[1_1_18rem]">
                        <Label for="dt-file" class="mb-1.5 text-[13px] font-semibold text-foreground">1. Export file</Label>
                        <Input id="dt-file" type="file" accept=".lpdt" data-testid="import-file" @change="(event) => (file = event.target.files[0] ?? null)" />
                        <p class="mt-1 text-[12px] text-muted-foreground" data-testid="upload-state">
                            <template v-if="uploading">Uploading {{ size(uploaded) }} of {{ size(file.size) }}</template>
                            <template v-else-if="upload">Uploaded {{ size(upload.bytes) }} at {{ when(upload.at) }}</template>
                            <template v-else>Nothing uploaded yet</template>
                        </p>
                    </div>
                    <Button variant="secondary" :disabled="!file || uploading || busy || Boolean(viewAs)" data-testid="upload" @click="sendFile"><PhUploadSimple aria-hidden="true" />Upload</Button>
                </div>

                <div class="mt-4 flex flex-wrap items-end gap-3">
                    <div class="min-w-0 flex-[1_1_18rem]">
                        <Label for="dt-import-pass" class="mb-1.5 text-[13px] font-semibold text-foreground">2. Passphrase</Label>
                        <Input id="dt-import-pass" v-model="importForm.passphrase" type="password" autocomplete="off" data-testid="import-passphrase" />
                    </div>
                    <Button variant="secondary" :disabled="!upload || importForm.processing || busy || importForm.passphrase.length < minPassphrase" data-testid="check" @click="checkFile">
                        {{ importForm.processing ? 'Checking' : 'Check the file' }}
                    </Button>
                </div>

                <div v-if="check" class="mt-5" data-testid="check-result">
                    <p class="mb-2 text-[13px]">
                        From <strong class="font-semibold">{{ check.source }}</strong>, exported {{ when(check.exported_at) }}: {{ count(check.rows) }} rows in {{ check.tables }} tables and
                        {{ count(check.files) }} uploads ({{ size(check.bytes) }}).
                    </p>
                    <div class="overflow-x-auto rounded-md border border-border">
                        <table class="w-full border-collapse text-left text-[13px]">
                            <thead>
                                <tr class="bg-muted">
                                    <th scope="col" class="h-9 border-b border-border px-4 text-[12px] font-semibold text-muted-foreground">What</th>
                                    <th scope="col" class="h-9 border-b border-border px-4 text-right text-[12px] font-semibold text-muted-foreground">Here now</th>
                                    <th scope="col" class="h-9 border-b border-border px-4 text-right text-[12px] font-semibold text-muted-foreground">From the file</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in check.highlights" :key="row.table" class="h-9">
                                    <td class="px-4">{{ row.label }}</td>
                                    <td class="px-4 text-right tabular-nums">{{ count(row.here) }}</td>
                                    <td class="px-4 text-right tabular-nums">{{ count(row.incoming) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <label v-if="check.demo_rows" class="mt-3 flex items-center gap-2 text-[13px]">
                        <input v-model="importForm.leave_out_demo" type="checkbox" data-testid="leave-out-demo" />
                        Leave out generated demo history ({{ count(check.demo_rows) }} rows)
                    </label>

                    <div class="mt-4 flex flex-wrap items-end gap-3">
                        <div class="min-w-0 flex-[1_1_18rem]">
                            <Label for="dt-confirm" class="mb-1.5 text-[13px] font-semibold text-foreground">3. Type {{ host }} to confirm</Label>
                            <Input id="dt-confirm" v-model="importForm.confirm" autocomplete="off" data-testid="import-confirm" />
                        </div>
                        <Button variant="danger" :disabled="!canImport || importForm.processing" data-testid="import-run" @click="runImport">
                            <PhArrowsLeftRight aria-hidden="true" />Replace this portal's data
                        </Button>
                    </div>
                </div>
            </section>

            <section v-if="backups.length" class="rounded-md border border-border bg-card px-6 py-5" aria-labelledby="dt-backups-title" data-testid="backups">
                <h2 id="dt-backups-title" class="font-semibold">Backups</h2>
                <p class="mb-3 text-[13px] text-muted-foreground">Taken before each import, encrypted with that import's passphrase. Restoring one replaces the data again.</p>
                <div class="mb-3 flex flex-wrap gap-3">
                    <div class="min-w-0 flex-[1_1_14rem]">
                        <Label for="dt-restore-pass" class="mb-1.5 text-[13px] font-semibold text-foreground">Passphrase</Label>
                        <Input id="dt-restore-pass" v-model="restoreForm.passphrase" type="password" autocomplete="off" data-testid="restore-passphrase" />
                    </div>
                    <div class="min-w-0 flex-[1_1_14rem]">
                        <Label for="dt-restore-confirm" class="mb-1.5 text-[13px] font-semibold text-foreground">Type {{ host }} to confirm</Label>
                        <Input id="dt-restore-confirm" v-model="restoreForm.confirm" autocomplete="off" data-testid="restore-confirm" />
                    </div>
                </div>
                <ul class="divide-y divide-border rounded-md border border-border text-[13px]">
                    <li v-for="backup in backups" :key="backup.name" class="flex items-center justify-between gap-3 px-4 py-2">
                        <span class="font-mono text-[12px]">{{ backup.name }} · {{ size(backup.bytes) }}</span>
                        <Button
                            variant="ghost"
                            size="sm"
                            :disabled="busy || restoreForm.processing || restoreForm.confirm.trim() !== host || restoreForm.passphrase.length < minPassphrase"
                            :data-testid="`restore-${backup.name}`"
                            @click="restore(backup.name)"
                            >Restore</Button
                        >
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
