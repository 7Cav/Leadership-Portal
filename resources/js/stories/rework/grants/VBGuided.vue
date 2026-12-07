<script setup>
import { PhArrowRight, PhPlus, PhWarningCircle } from '@phosphor-icons/vue';
import AppShell from '../foundation/AppShell.vue';
import FButton from '../foundation/FButton.vue';
import { input, panel, select } from '../foundation/foundation.js';
import { admins, draft, grants, regimentalHq, revoking, waitingAdmins } from './data.js';

// Staff grants, variant B "Guided": the page reads as sentences. What waits on an Admin comes first (grants about to
// lapse, an Admin billet to decide), then every grant as "who sees what, until when". Granting is its own page that
// ends on a plain preview of what they will see; revoking is a page that says what they keep and what they lose.
defineProps({
    screen: { type: String, required: true, validator: (value) => ['grants', 'grant-new', 'revoke', 'admins', 'empty'].includes(value) },
});

const soon = grants.filter((grant) => grant.soon);
const pending = waitingAdmins.filter((billet) => billet.status === 'pending');
const until = (grant) => (grant.mode === 'none' ? 'with no end' : grant.mode === 'ends' ? `until ${grant.ends}` : `until ${grant.ends}, renewed every ${grant.every} days`);
</script>

<template>
    <!-- Overview: what waits, then the grants as sentences -->
    <AppShell v-if="screen === 'grants' || screen === 'empty' || screen === 'admins'" active="grants" :crumbs="['Administration', 'Staff grants']" title="Staff grants">
        <template #description>{{ screen === 'empty' ? 'Nobody has a grant. Most staff get their scope from their billet.' : `${grants.length} staff have scope beyond their billet. ${admins.length} billets make an Admin.` }}</template>
        <template #actions><FButton variant="primary"><PhPlus class="size-4" aria-hidden="true" />Grant scope</FButton></template>

        <div class="max-w-[820px] space-y-8">
            <section v-if="screen !== 'empty'" aria-labelledby="b-wait">
                <h2 id="b-wait" class="mb-2 text-[16px] font-semibold">Waiting for you</h2>
                <ul :class="[panel, 'divide-y divide-border']">
                    <li v-for="grant in soon" :key="grant.id" class="flex items-center gap-3 px-4 py-3">
                        <PhWarningCircle class="size-4 shrink-0" :class="grant.past ? 'text-destructive' : 'text-warning'" weight="fill" aria-hidden="true" />
                        <span class="flex-1">{{ grant.name }}'s scope over {{ grant.unit }} {{ grant.past ? `lapsed on ${grant.ends}` : `lapses on ${grant.ends}` }}.</span>
                        <FButton size="sm">Renew 30 days</FButton>
                    </li>
                    <li v-for="billet in pending" :key="billet.id" class="flex items-center gap-3 px-4 py-3" :class="screen === 'admins' ? 'bg-primary/8' : ''">
                        <PhWarningCircle class="size-4 shrink-0 text-warning" weight="fill" aria-hidden="true" />
                        <span class="flex-1">{{ billet.title }} in {{ billet.group }} can make an Admin. {{ billet.holder }} holds it.</span>
                        <span class="flex gap-1"><FButton size="sm">Approve</FButton><FButton size="sm" variant="ghost">Reject</FButton></span>
                    </li>
                </ul>
            </section>

            <section aria-labelledby="b-grants">
                <h2 id="b-grants" class="mb-2 text-[16px] font-semibold">Who has a grant</h2>
                <ul v-if="screen !== 'empty'" :class="[panel, 'divide-y divide-border']">
                    <li v-for="grant in grants" :key="grant.id" class="flex items-start justify-between gap-4 px-4 py-3">
                        <div>
                            <p><span class="font-semibold">{{ grant.name }}</span> sees <span class="font-semibold">{{ grant.unit }}</span> {{ until(grant) }}.</p>
                            <p class="text-[13px] text-muted-foreground">{{ grant.reason }} · granted {{ grant.since }} by {{ grant.by }}<template v-if="grant.inactive"> · the unit is inactive, so it gives nothing now</template></p>
                        </div>
                        <span class="flex shrink-0 gap-3 text-[13px]"><a href="#" class="underline underline-offset-2">Change end</a><a href="#" class="underline underline-offset-2">Revoke</a></span>
                    </li>
                </ul>
                <div v-else :class="[panel, 'px-5 py-6']">
                    <p class="font-semibold">Give a grant when a billet is not enough</p>
                    <p class="mt-1 text-muted-foreground">A staff department officer who works on a company's records, or a leader covering a second unit for a while. Each grant has a reason and can end on its own.</p>
                    <FButton variant="primary" class="mt-4"><PhPlus class="size-4" aria-hidden="true" />Grant scope</FButton>
                </div>
            </section>

            <section aria-labelledby="b-admins">
                <h2 id="b-admins" class="mb-2 text-[16px] font-semibold">Who is an Admin</h2>
                <p>Whoever holds one of these billets: <template v-for="(billet, index) in admins" :key="billet.id">{{ index ? (index === admins.length - 1 ? ' and ' : ', ') : '' }}<span class="font-semibold">{{ billet.title }}</span> ({{ billet.holder }}<template v-if="billet.own">, you</template>)</template>.</p>
                <p class="mt-1 text-[13px] text-muted-foreground">Portal Developer was approved as Web Developer; the Cav renamed it. Regimental HQ staff ({{ regimentalHq.join(', ') }}) read the whole regiment from their placement. <a href="#" class="underline underline-offset-2">Admin billets in full</a></p>
            </section>
        </div>
    </AppShell>

    <!-- Granting: its own page, ending on what they will see -->
    <AppShell v-else-if="screen === 'grant-new'" active="grants" :crumbs="['Administration', 'Staff grants', 'Grant scope']" title="Grant scope">
        <form class="max-w-[640px] space-y-6" @submit.prevent>
            <label class="block"><span class="mb-1.5 block font-semibold">Who</span><input :class="input" :value="draft.user" /><span class="mt-1 block text-[12px] text-muted-foreground">{{ draft.userBillet }}. Their billet gives them no unit.</span></label>
            <label class="block"><span class="mb-1.5 block font-semibold">Over which unit</span><input :class="input" :value="`${draft.unit} · ${draft.callsign}`" /></label>
            <fieldset>
                <legend class="mb-1.5 font-semibold">For how long</legend>
                <div class="grid grid-cols-3 gap-2">
                    <label v-for="option in [['No end', 'Until revoked'], ['Until a day', 'Then it ends'], ['Renewed', 'Lapses unless renewed']]" :key="option[0]" class="flex cursor-pointer items-start gap-2.5 rounded-md border border-border px-3 py-2.5 has-[:checked]:border-primary has-[:checked]:bg-primary/8"><input type="radio" name="b-mode" class="mt-0.5 size-4" :checked="option[0] === 'Renewed'" /><span><span class="block font-medium">{{ option[0] }}</span><span class="block text-[12px] text-muted-foreground">{{ option[1] }}</span></span></label>
                </div>
                <p class="mt-2 flex items-center gap-2 text-[13px]">Every <span class="w-[120px]"><select :class="select" aria-label="Renew every"><option>30 days</option></select></span> first lapses {{ draft.ends }}</p>
            </fieldset>
            <label class="block"><span class="mb-1.5 block font-semibold">Why</span><textarea :class="[input, 'h-20 py-2']" placeholder="Why they need it, for the audit log" /></label>
            <div class="rounded-md border border-primary/40 bg-primary/6 px-4 py-3">
                <p class="font-semibold">{{ draft.user }} will see {{ draft.unit }} until {{ draft.ends }}</p>
                <p class="text-[13px] text-foreground/80">{{ draft.sees }} You get a reminder in the week before it lapses.</p>
            </div>
            <div class="flex gap-2"><FButton variant="primary" disabled>Grant scope</FButton><FButton variant="ghost">Cancel</FButton></div>
        </form>
    </AppShell>

    <!-- Revoking: what they keep and what they lose -->
    <AppShell v-else active="grants" :crumbs="['Administration', 'Staff grants', 'Revoke']" :title="`Revoke ${revoking.name}'s grant`">
        <form class="max-w-[640px] space-y-6" @submit.prevent>
            <div class="grid grid-cols-2 gap-3">
                <div :class="[panel, 'px-4 py-3']"><p class="text-[12px] font-semibold text-destructive">They lose</p><p class="mt-1">{{ revoking.unit }} {{ revoking.callsign }}: its roster, roll calls and reports, from their next page load.</p></div>
                <div :class="[panel, 'px-4 py-3']"><p class="text-[12px] font-semibold text-success">They keep</p><p class="mt-1">Alpha Company, from their billet as {{ revoking.billet }}.</p></div>
            </div>
            <p class="text-[13px] text-muted-foreground">Granted {{ revoking.since }} by {{ revoking.by }}: {{ revoking.reason }}.</p>
            <label class="block"><span class="mb-1.5 block font-semibold">Why</span><input :class="input" value="Charlie Company has its own commander again" /><span class="mt-1 block text-[12px] text-muted-foreground">Written to the audit log.</span></label>
            <div class="flex gap-2"><FButton variant="danger">Revoke grant</FButton><FButton variant="ghost">Keep it</FButton></div>
        </form>
    </AppShell>
</template>
