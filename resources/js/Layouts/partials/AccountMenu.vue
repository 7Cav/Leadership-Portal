<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { PhArrowCounterClockwise, PhArrowsClockwise, PhCaretDown, PhDiscordLogo, PhEye, PhMoon, PhQuestion, PhSignOut, PhSun, PhUserFocus } from '@phosphor-icons/vue';
import RankAvatar from '@/components/RankAvatar.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { toggleVariants } from '@/components/ui/toggle';
import { useActAs } from '@/composables/useActAs';
import { useDiscordTarget } from '@/composables/useDiscordTarget';
import { useIdentity } from '@/composables/useIdentity';
import { useTheme } from '@/composables/useTheme';
import { useViewAs } from '@/composables/useViewAs';
import { initialsOf } from '@/lib/initials';
import { RANK_NAMES } from '@/lib/roster';
import { scopeLabel } from '@/lib/scopeSwitch';
import { cn } from '@/lib/utils';

// The account button at the right of the global header (Story 10.5, the Enterprise console; the identity cluster of
// Stories 1.5–1.7 before it sat at the sidebar's foot). The chip shows who the portal is shown as: the signed-in trooper,
// or the person viewed while viewing as. The menu says who is signed in, where their rank and billet came from (AD-20),
// the scope they see and why, then View as, Act as, the appearance, help and Sign out. Look and feel 0.11.0 (Storybook
// Rework/Look and feel/Account menu, picked A Tidied): the scope folds into the header as one line, the theme is one row
// with a segmented Light/Dark control, and the roster sync line (AD-20) is a quiet footer.
const page = usePage();
const { name, billet, identity, provenance, provenanceDetail, initials, rank, isAdmin } = useIdentity();
const { theme, setTheme } = useTheme();
const { target: discordTarget, setTarget: setDiscordTarget } = useDiscordTarget();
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
// The header's one-line form of the scope; the full sentence is its title.
const scopeShort = computed(() => {
    if (viewingAs.value) return 'preview';

    return isAdmin.value ? 'Admin' : 'from your billets';
});
// The theme row is one menu item: Enter or a click on the row swaps the theme, a click on a segment picks that one.
// Either way the menu stays open, so the change can be seen.
const otherTheme = computed(() => (theme.value === 'dark' ? 'light' : 'dark'));
const toggleTheme = (event) => {
    event.preventDefault();
    setTheme(otherTheme.value);
};
const segment = (value) =>
    cn(toggleVariants({ variant: 'segment' }), 'h-[1.625rem] min-w-0 cursor-pointer px-2.5', value === theme.value ? 'bg-card text-foreground shadow-[0_0_0_1px_var(--border)]' : null);
// Where Discord links beside a trooper's name open (#1228): Ask (no choice yet, so the next link asks), Browser or App.
// One row like the theme's: Enter or a click on the row moves to the next choice, a click on a segment picks that one.
const DISCORD_CHOICES = [
    { value: null, label: 'Ask' },
    { value: 'browser', label: 'Browser' },
    { value: 'app', label: 'App' },
];
const discordChoice = computed(() => DISCORD_CHOICES.find((choice) => choice.value === discordTarget.value) ?? DISCORD_CHOICES[0]);
const nextDiscordChoice = computed(() => DISCORD_CHOICES[(DISCORD_CHOICES.indexOf(discordChoice.value) + 1) % DISCORD_CHOICES.length]);
const cycleDiscord = (event) => {
    event.preventDefault();
    setDiscordTarget(nextDiscordChoice.value.value);
};
const discordSegment = (value) =>
    cn(toggleVariants({ variant: 'segment' }), 'h-[1.625rem] min-w-0 cursor-pointer px-2', value === discordTarget.value ? 'bg-card text-foreground shadow-[0_0_0_1px_var(--border)]' : null);
// Demo mode (a screenshare) leaves out the line saying where the sign-in details come from.
const demoMode = computed(() => page.props.features?.demoMode === true);
// The footer keeps to one line: the source's host in brackets moves to the title, with the full rank title and time.
const provenanceShort = computed(() => provenance.value?.replace(/\s*\([^)]*\)/, '') ?? null);
const provenanceTitle = computed(() => [provenance.value, provenanceDetail.value].filter(Boolean).join(', ') || undefined);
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
                <span class="truncate text-body font-medium" data-testid="user-menu-name">{{ chipName }}</span>
                <span class="truncate text-caption text-muted-foreground" data-testid="user-menu-scope">{{ scope }}</span>
            </span>
            <PhCaretDown class="size-3.5 shrink-0 text-muted-foreground max-sm:hidden" aria-hidden="true" />
        </DropdownMenuTrigger>

        <DropdownMenuContent class="w-[288px] p-0" align="end" :side-offset="6">
            <!-- While viewing as someone the button shows them, so the menu leads with them, then who is signed in. -->
            <DropdownMenuLabel v-if="viewingAs" class="flex items-center gap-2 rounded-t-lg bg-muted/60 px-3 py-2 text-caption font-normal text-foreground" data-testid="account-viewing">
                <PhEye class="size-3.5 shrink-0 text-muted-foreground" aria-hidden="true" />
                <span class="min-w-0 flex-1 truncate">Viewing as <span class="font-medium">{{ subject }}</span></span>
            </DropdownMenuLabel>
            <DropdownMenuLabel class="flex items-center gap-3 p-3 font-normal text-foreground">
                <RankAvatar :rank="rank" :initials="initials" />
                <span class="min-w-0 leading-tight">
                    <span v-if="viewingAs" class="sr-only" data-testid="account-signed-in">Signed in as</span>
                    <span class="identity block truncate text-body font-semibold">{{ name }}</span>
                    <span v-if="billet" class="block truncate text-caption text-muted-foreground">{{ billet }}</span>
                    <span class="block truncate text-caption text-muted-foreground" data-testid="account-scope" :title="`${scope} and all units under it. ${scopeSource}`">
                        Sees {{ scope }} and below · {{ scopeShort }}
                    </span>
                </span>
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
                <!-- Appearance (Story 1.15). The segments are not tab stops: the row is the menu item. -->
                <DropdownMenuItem class="py-1" data-testid="theme-row" :aria-label="`Theme: ${theme}. Switch to ${otherTheme}`" @select="toggleTheme">
                    <PhSun v-if="theme === 'light'" class="size-4 text-muted-foreground" />
                    <PhMoon v-else class="size-4 text-muted-foreground" />
                    <span class="flex-1">Theme</span>
                    <span class="flex items-center gap-0.5 rounded-md border border-border bg-muted p-0.5" aria-hidden="true">
                        <span :class="segment('light')" :data-state="theme === 'light' ? 'on' : 'off'" data-testid="theme-light" @click.stop="setTheme('light')">Light</span>
                        <span :class="segment('dark')" :data-state="theme === 'dark' ? 'on' : 'off'" data-testid="theme-dark" @click.stop="setTheme('dark')">Dark</span>
                    </span>
                </DropdownMenuItem>
                <!-- Where Discord links open (#1228). The segments are not tab stops: the row is the menu item. -->
                <DropdownMenuItem
                    class="py-1"
                    data-testid="discord-target-row"
                    :aria-label="`Discord opens in: ${discordChoice.label}. Switch to ${nextDiscordChoice.label}`"
                    @select="cycleDiscord"
                >
                    <PhDiscordLogo class="size-4 text-muted-foreground" />
                    <span class="flex-1">Discord opens in</span>
                    <span class="flex items-center gap-0.5 rounded-md border border-border bg-muted p-0.5" aria-hidden="true">
                        <span
                            v-for="choice in DISCORD_CHOICES"
                            :key="choice.label"
                            :class="discordSegment(choice.value)"
                            :data-state="choice.value === discordTarget ? 'on' : 'off'"
                            :data-testid="`discord-target-${choice.label.toLowerCase()}`"
                            @click.stop="setDiscordTarget(choice.value)"
                            >{{ choice.label }}</span
                        >
                    </span>
                </DropdownMenuItem>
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
            <!--
              Provenance (AD-20 rule 1 / NFR7): rendered whenever there is a synced value to attribute, and visible, not
              tucked in a tooltip; the title only adds the full rank title and exact time.
            -->
            <template v-if="provenance && !demoMode">
                <DropdownMenuSeparator class="my-0" />
                <DropdownMenuLabel class="provenance flex items-center gap-1.5 px-3 py-2 text-caption font-normal text-muted-foreground" :title="provenanceTitle">
                    <PhArrowsClockwise class="size-3.5 shrink-0" aria-hidden="true" />
                    <span class="truncate">{{ provenanceShort }}</span>
                </DropdownMenuLabel>
            </template>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
