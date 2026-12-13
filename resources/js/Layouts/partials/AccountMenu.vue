<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { PhArrowCounterClockwise, PhArrowsClockwise, PhCaretDown, PhEye, PhMoon, PhQuestion, PhSignOut, PhSun, PhUserFocus } from '@phosphor-icons/vue';
import RankAvatar from '@/components/RankAvatar.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useActAs } from '@/composables/useActAs';
import { useIdentity } from '@/composables/useIdentity';
import { useTheme } from '@/composables/useTheme';
import { useViewAs } from '@/composables/useViewAs';
import { initialsOf } from '@/lib/initials';
import { RANK_NAMES } from '@/lib/roster';
import { scopeLabel } from '@/lib/scopeSwitch';

// The account button at the right of the global header (Story 10.5, the Enterprise console; the identity cluster of
// Stories 1.5–1.7 before it sat at the sidebar's foot). The chip shows who the portal is shown as: the signed-in trooper,
// or the person viewed while viewing as. The menu says who is signed in, where their rank and billet came from (AD-20),
// the scope they see and why, then View as, Act as, the appearance, help and Sign out.
const page = usePage();
const { name, billet, identity, provenance, provenanceDetail, initials, rank, isAdmin } = useIdentity();
const { theme, setTheme } = useTheme();
const { active: viewingAs, viewAs, subject, openPicker, exit: exitViewAs } = useViewAs();
const { canActAs, openPicker: openActAsPicker } = useActAs();

const scope = computed(() => scopeLabel(page.props.scopeTop ?? []));
const chipName = computed(() => (viewingAs.value ? subject.value : name.value));
// A previewed person is labelled "MAJ Swanson.B": the rank draws their rank avatar, the name their initials. A unit
// preview has no rank, so it shows its initials.
const viewedRank = computed(() => {
    const first = String(viewAs.value?.label ?? '').split(' ')[0].toUpperCase();
    return viewAs.value?.kind !== 'unit' && RANK_NAMES[first] ? first : null;
});
const viewedName = computed(() => (viewedRank.value ? String(viewAs.value.label).split(' ').slice(1).join(' ') : (viewAs.value?.label ?? '')));
const chipRank = computed(() => (viewingAs.value ? viewedRank.value : rank.value));
const chipInitials = computed(() => (viewingAs.value ? initialsOf(viewedName.value) : initials.value));
// The scope the portal is drawn for, and what gives it: an Admin sees the regiment; anyone else the units their billets
// lead (or, while viewing as, the previewed leader's). Words only: the server decides the scope on every request.
const scopeSource = computed(() => {
    if (viewingAs.value) return `As ${subject.value} sees it`;

    return isAdmin.value ? 'As an Admin' : 'From the billets you hold on the Cav roster';
});
// Demo mode (a screenshare) leaves out the line saying where the sign-in details come from.
const demoMode = computed(() => page.props.features?.demoMode === true);
const helpHref = computed(() => (page.props.features?.docs === true ? '/docs' : '/changelog'));
</script>

<template>
    <!-- Not modal: a modal menu locks the page's scroll, which made the scrolled page jump back to the top under it, so
         the menu opened off screen (live feedback 11DEC26). It still closes on Escape and on a click outside. -->
    <DropdownMenu :modal="false">
        <DropdownMenuTrigger
            class="flex h-9 max-w-64 items-center gap-2.5 rounded-md pr-1.5 pl-1 text-left outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
            data-testid="user-menu"
            :data-viewing="viewingAs ? 'true' : undefined"
            :aria-label="`Account menu for ${viewingAs ? subject : identity}`"
        >
            <!-- Decorative: the rank is written next to it. -->
            <RankAvatar :rank="chipRank" :initials="chipInitials" size="sm" class="!size-7" />
            <span class="hidden min-w-0 leading-tight md:grid">
                <span class="truncate text-[14px] font-medium" data-testid="user-menu-name">{{ chipName }}</span>
                <span class="truncate text-[12px] text-muted-foreground" data-testid="user-menu-scope">{{ scope }}</span>
            </span>
            <PhCaretDown class="size-3.5 shrink-0 text-muted-foreground max-sm:hidden" aria-hidden="true" />
        </DropdownMenuTrigger>

        <DropdownMenuContent class="w-[300px] p-0" align="end" :side-offset="6">
            <!-- While viewing as someone the button shows them, so the menu leads with them too, then who is signed in. -->
            <template v-if="viewingAs">
                <DropdownMenuLabel class="flex gap-3 px-4 pt-4 pb-3 font-normal" data-testid="account-viewing">
                    <RankAvatar :rank="chipRank" :initials="chipInitials" />
                    <span class="min-w-0">
                        <span class="block text-[12px] text-muted-foreground">Viewing as</span>
                        <span class="block text-[14px] font-semibold">{{ subject }}</span>
                    </span>
                </DropdownMenuLabel>
                <DropdownMenuSeparator class="my-0" />
            </template>
            <DropdownMenuLabel class="flex gap-3 p-4 font-normal">
                <RankAvatar :rank="rank" :initials="initials" />
                <span class="min-w-0">
                    <span v-if="viewingAs" class="block text-[12px] text-muted-foreground" data-testid="account-signed-in">Signed in as</span>
                    <span class="identity block text-[14px] font-semibold">{{ name }}</span>
                    <span v-if="billet" class="block text-[12px] text-muted-foreground">{{ billet }}</span>
                    <!--
                      Provenance (AD-20 rule 1 / NFR7): rendered whenever there is a synced value
                      to attribute, and visible, not tucked in a tooltip; the title only adds the
                      full rank title and exact time.
                    -->
                    <span v-if="provenance && !demoMode" class="provenance mt-1 flex items-start gap-1 text-[12px] text-muted-foreground" :title="provenanceDetail ?? undefined">
                        <PhArrowsClockwise class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                        <span>{{ provenance }}</span>
                    </span>
                </span>
            </DropdownMenuLabel>
            <DropdownMenuSeparator class="my-0" />
            <DropdownMenuLabel class="px-4 py-3 font-normal" data-testid="account-scope">
                <span class="block text-[12px] text-muted-foreground">Access scope</span>
                <span class="mt-0.5 block text-[14px] font-medium">{{ scope }} and all units under it</span>
                <span class="block text-[12px] text-muted-foreground">{{ scopeSource }}</span>
            </DropdownMenuLabel>
            <DropdownMenuSeparator class="my-0" />

            <div class="p-1">
                <!-- View as (Story 1.13). -->
                <DropdownMenuItem data-testid="view-as" @select="openPicker">
                    <PhEye class="size-4 text-muted-foreground" />
                    View as another leader
                </DropdownMenuItem>
                <DropdownMenuItem v-if="viewingAs" data-testid="view-as-menu-exit" @select="exitViewAs()">
                    <PhArrowCounterClockwise class="size-4 text-muted-foreground" />
                    Exit view
                </DropdownMenuItem>
                <!-- Act as (#432): a leader steps into a billet holder below them, with their permissions. -->
                <DropdownMenuItem v-if="canActAs" data-testid="act-as" @select="openActAsPicker">
                    <PhUserFocus class="size-4 text-muted-foreground" />
                    Act as
                </DropdownMenuItem>
            </div>
            <DropdownMenuSeparator class="my-0" />

            <div class="p-1">
                <DropdownMenuLabel class="py-1 text-xs font-normal text-muted-foreground">Appearance</DropdownMenuLabel>
                <DropdownMenuRadioGroup :model-value="theme" @update:model-value="setTheme">
                    <DropdownMenuRadioItem value="light" data-testid="theme-light">
                        <PhSun class="size-4 text-muted-foreground" />
                        Light
                    </DropdownMenuRadioItem>
                    <DropdownMenuRadioItem value="dark" data-testid="theme-dark">
                        <PhMoon class="size-4 text-muted-foreground" />
                        Dark
                    </DropdownMenuRadioItem>
                </DropdownMenuRadioGroup>
                <DropdownMenuItem as-child>
                    <Link :href="helpHref" data-testid="account-help">
                        <PhQuestion class="size-4 text-muted-foreground" />
                        Help and release notes
                    </Link>
                </DropdownMenuItem>
            </div>
            <DropdownMenuSeparator class="my-0" />

            <!--
              A POST, not a link: ending a session is a state change, so it goes through
              CSRF protection (Story 1.5). Inertia attaches the XSRF header itself.
            -->
            <div class="p-1">
                <DropdownMenuItem as-child>
                    <Link href="/logout" method="post" as="button" type="button" class="w-full" data-testid="sign-out">
                        <PhSignOut class="size-4 text-muted-foreground" />
                        Sign out
                    </Link>
                </DropdownMenuItem>
            </div>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
