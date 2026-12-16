<script setup>
import { computed } from 'vue';
import {
    PhArrowCounterClockwise,
    PhArrowsClockwise,
    PhBell,
    PhCaretDown,
    PhEye,
    PhMagnifyingGlass,
    PhMoon,
    PhQuestion,
    PhSignOut,
    PhSun,
    PhUserFocus,
} from '@phosphor-icons/vue';
import RankAvatar from '@/components/RankAvatar.vue';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useTheme } from '@/composables/useTheme';

// Look and feel 0.11.0: the account menu at the right of the global header, drawn open, in the variants to pick from.
// Every function the live menu has stays in each one: who is signed in (rank, billet), the roster sync line for Admins
// (AD-20: visible, never only a tooltip), the access scope and what gives it, View as, Exit view while viewing, Act as,
// Light/Dark, Help and release notes, Sign out. Static panels with the live dropdown's own classes, so a variant can be
// read without clicking; the theme control really switches the theme.
const props = defineProps({
    variant: { type: String, default: 'current' },
    viewing: { type: Boolean, default: false },
});

const { theme, setTheme } = useTheme();

const me = { rank: 'WO1', name: 'WO1 Hale.S', initials: 'HS', billet: 'S1 Personnel NCO' };
const viewed = { rank: 'MAJ', name: 'MAJ Swanson.B', initials: 'SB' };
const scope = '7Cav';
const scopeSource = computed(() => (props.viewing ? `As ${viewed.name} sees it` : 'As an Admin'));
const sync = 'MOS 42A · Cav roster · 2146Z';

const chip = computed(() => (props.viewing ? viewed : me));

const panel = 'rounded-lg border bg-popover p-0 text-popover-foreground shadow-floating';
const item = 'relative flex w-full cursor-default items-center gap-2 rounded-sm px-2 py-1.5 text-left text-body outline-hidden select-none hover:bg-accent hover:text-accent-foreground';
const icon = 'size-4 shrink-0 text-muted-foreground';
const sep = 'h-px bg-border';
</script>

<template>
    <div class="min-h-[560px] bg-background text-foreground">
        <!-- The global header as AppLayout draws it, so the chip and the open menu sit where they do in the portal. -->
        <header class="flex h-14 items-center gap-3 border-b px-4">
            <span class="flex items-center gap-2.5 lg:w-[208px]">
                <img src="/assets/cav-shield.png" alt="" class="size-6 object-contain" />
                <span class="text-body font-semibold">Leadership Portal</span>
            </span>
            <span class="mx-auto flex h-8 w-full max-w-[520px] items-center gap-2 rounded-md border border-input bg-background px-2.5 text-body text-muted-foreground">
                <PhMagnifyingGlass class="size-4" />
                <span class="flex-1">Find a trooper</span>
            </span>
            <span class="flex items-center gap-1">
                <span class="grid size-8 place-items-center text-muted-foreground"><PhQuestion class="size-[18px]" /></span>
                <span class="grid size-8 place-items-center text-muted-foreground"><PhBell class="size-[18px]" /></span>
                <span class="ml-2 flex h-9 items-center gap-2.5 rounded-md bg-muted pr-1.5 pl-1">
                    <RankAvatar :rank="chip.rank" :initials="chip.initials" size="sm" class="!size-7" />
                    <span class="grid leading-tight">
                        <span class="text-body font-medium">{{ chip.name }}</span>
                        <span class="text-caption text-muted-foreground">{{ scope }}</span>
                    </span>
                    <PhCaretDown class="size-3.5 text-muted-foreground" />
                </span>
            </span>
        </header>

        <div class="flex justify-end px-4 pt-1.5">
            <!-- Current: the live menu as of 0.8.x, for comparison. -->
            <div v-if="variant === 'current'" :class="[panel, 'w-[300px]']">
                <template v-if="viewing">
                    <div class="flex gap-3 px-4 pt-4 pb-3">
                        <RankAvatar :rank="viewed.rank" :initials="viewed.initials" />
                        <span><span class="block text-caption text-muted-foreground">Viewing as</span><span class="block text-body font-semibold">{{ viewed.name }}</span></span>
                    </div>
                    <div :class="sep" />
                </template>
                <div class="flex gap-3 p-4">
                    <RankAvatar :rank="me.rank" :initials="me.initials" />
                    <span class="min-w-0">
                        <span v-if="viewing" class="block text-caption text-muted-foreground">Signed in as</span>
                        <span class="block text-body font-semibold">{{ me.name }}</span>
                        <span class="block text-caption text-muted-foreground">{{ me.billet }}</span>
                        <span class="mt-1 flex items-start gap-1 text-caption text-muted-foreground"><PhArrowsClockwise class="mt-0.5 size-3.5 shrink-0" /><span>MOS 42A · Cav roster (api.7cav.us) · 2146Z</span></span>
                    </span>
                </div>
                <div :class="sep" />
                <div class="px-4 py-3">
                    <span class="block text-caption text-muted-foreground">Access scope</span>
                    <span class="mt-0.5 block text-body font-medium">{{ scope }} and all units under it</span>
                    <span class="block text-caption text-muted-foreground">{{ scopeSource }}</span>
                </div>
                <div :class="sep" />
                <div class="p-1">
                    <button :class="item"><PhEye :class="icon" />View as another leader</button>
                    <button v-if="viewing" :class="item"><PhArrowCounterClockwise :class="icon" />Exit view</button>
                    <button :class="item"><PhUserFocus :class="icon" />Act as</button>
                </div>
                <div :class="sep" />
                <div class="p-1">
                    <div class="px-2 py-1 text-caption text-muted-foreground">Appearance</div>
                    <button :class="[item, 'pl-8']" @click="setTheme('light')"><span v-if="theme === 'light'" class="absolute left-3 size-1.5 rounded-full bg-current" /><PhSun :class="icon" />Light</button>
                    <button :class="[item, 'pl-8']" @click="setTheme('dark')"><span v-if="theme === 'dark'" class="absolute left-3 size-1.5 rounded-full bg-current" /><PhMoon :class="icon" />Dark</button>
                    <button :class="item"><PhQuestion :class="icon" />Help and release notes</button>
                </div>
                <div :class="sep" />
                <div class="p-1"><button :class="item"><PhSignOut :class="icon" />Sign out</button></div>
            </div>

            <!-- A · Tidied: the same order, fewer boxes. Scope folds into the header as one line, the theme is a
                 segmented control on one row, the sync line drops to a quiet footer. -->
            <div v-else-if="variant === 'a'" :class="[panel, 'w-[288px]']">
                <div v-if="viewing" class="flex items-center gap-2 bg-muted/60 px-3 py-2 text-caption">
                    <PhEye class="size-3.5 text-muted-foreground" />
                    <span class="min-w-0 flex-1 truncate">Viewing as <span class="font-medium">{{ viewed.name }}</span></span>
                </div>
                <div class="flex items-center gap-3 px-3 py-3">
                    <RankAvatar :rank="me.rank" :initials="me.initials" />
                    <span class="min-w-0 leading-tight">
                        <span class="block truncate text-body font-semibold">{{ me.name }}</span>
                        <span class="block truncate text-caption text-muted-foreground">{{ me.billet }}</span>
                        <span class="block truncate text-caption text-muted-foreground">Sees {{ scope }} and below · {{ viewing ? 'preview' : 'Admin' }}</span>
                    </span>
                </div>
                <div :class="sep" />
                <div class="p-1">
                    <button :class="item"><PhEye :class="icon" />View as another leader</button>
                    <button v-if="viewing" :class="item"><PhArrowCounterClockwise :class="icon" />Exit view</button>
                    <button :class="item"><PhUserFocus :class="icon" />Act as</button>
                    <div class="flex items-center gap-2 px-2 py-1">
                        <PhSun v-if="theme === 'light'" :class="icon" /><PhMoon v-else :class="icon" />
                        <span class="flex-1 text-body">Theme</span>
                        <ToggleGroup :model-value="theme" type="single" variant="segment" aria-label="Theme" @update:model-value="(v) => v && setTheme(v)">
                            <ToggleGroupItem value="light">Light</ToggleGroupItem>
                            <ToggleGroupItem value="dark">Dark</ToggleGroupItem>
                        </ToggleGroup>
                    </div>
                    <button :class="item"><PhQuestion :class="icon" />Help and release notes</button>
                </div>
                <div :class="sep" />
                <div class="p-1"><button :class="item"><PhSignOut :class="icon" />Sign out</button></div>
                <!-- Admins only, and a preview follows the viewed leader, so no sync line while viewing as a non-Admin. -->
                <div v-if="!viewing" class="flex items-center gap-1.5 border-t px-3 py-2 text-caption text-muted-foreground">
                    <PhArrowsClockwise class="size-3.5 shrink-0" /><span class="truncate">{{ sync }}</span>
                </div>
            </div>

            <!-- B · Profile card: a shaded header with the person, billet and a scope badge; the theme is a sun/moon
                 icon toggle in the card's corner; a short action list under it. -->
            <div v-else-if="variant === 'b'" :class="[panel, 'w-[296px] overflow-hidden']">
                <div class="relative bg-muted/50 px-4 pt-4 pb-3">
                    <ToggleGroup class="absolute top-3 right-3" :model-value="theme" type="single" variant="segment" aria-label="Theme" @update:model-value="(v) => v && setTheme(v)">
                        <ToggleGroupItem value="light" aria-label="Light"><PhSun class="size-3.5" /></ToggleGroupItem>
                        <ToggleGroupItem value="dark" aria-label="Dark"><PhMoon class="size-3.5" /></ToggleGroupItem>
                    </ToggleGroup>
                    <RankAvatar :rank="me.rank" :initials="me.initials" size="lg" />
                    <span class="mt-2 block text-section font-semibold">{{ me.name }}</span>
                    <span class="block text-caption text-muted-foreground">{{ me.billet }}</span>
                    <span class="mt-2 inline-flex items-center rounded-md border bg-background px-1.5 py-0.5 text-caption">{{ scope }} and below · {{ viewing ? 'viewing' : 'Admin' }}</span>
                    <span class="mt-2 flex items-center gap-1 text-caption text-muted-foreground"><PhArrowsClockwise class="size-3.5 shrink-0" />{{ sync }}</span>
                </div>
                <div v-if="viewing" class="flex items-center gap-2 border-t px-4 py-2.5">
                    <RankAvatar :rank="viewed.rank" :initials="viewed.initials" size="sm" />
                    <span class="min-w-0 flex-1 leading-tight"><span class="block text-caption text-muted-foreground">Viewing as</span><span class="block truncate text-body font-medium">{{ viewed.name }}</span></span>
                    <button class="rounded-md border px-2 py-1 text-caption hover:bg-accent">Exit view</button>
                </div>
                <div class="border-t p-1">
                    <button :class="item"><PhEye :class="icon" />View as another leader</button>
                    <button :class="item"><PhUserFocus :class="icon" />Act as</button>
                    <button :class="item"><PhQuestion :class="icon" />Help and release notes</button>
                </div>
                <div class="border-t p-1"><button :class="item"><PhSignOut :class="icon" />Sign out</button></div>
            </div>

            <!-- C · Grouped: small group labels (Preview, Preferences), Help and Sign out as a two-button footer. -->
            <div v-else-if="variant === 'c'" :class="[panel, 'w-[288px]']">
                <div class="flex items-center gap-3 px-3 pt-3 pb-2">
                    <RankAvatar :rank="me.rank" :initials="me.initials" />
                    <span class="min-w-0 leading-tight">
                        <span class="block truncate text-body font-semibold">{{ me.name }}</span>
                        <span class="block truncate text-caption text-muted-foreground">{{ me.billet }}</span>
                    </span>
                </div>
                <dl class="mx-3 mb-3 grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 rounded-md border px-2.5 py-2 text-caption">
                    <dt class="text-muted-foreground">Scope</dt><dd class="truncate">{{ scope }} and all units under it</dd>
                    <dt class="text-muted-foreground">Access</dt><dd class="truncate">{{ viewing ? `As ${viewed.name} sees it` : 'Admin' }}</dd>
                    <dt class="text-muted-foreground">Roster</dt><dd class="truncate">{{ sync }}</dd>
                </dl>
                <div :class="sep" />
                <div class="p-1">
                    <div class="px-2 pt-1 pb-0.5 text-caption text-muted-foreground">Preview</div>
                    <button :class="item"><PhEye :class="icon" />View as another leader</button>
                    <button v-if="viewing" :class="item"><PhArrowCounterClockwise :class="icon" /><span class="flex-1">Exit view</span><span class="text-caption text-muted-foreground">{{ viewed.name }}</span></button>
                    <button :class="item"><PhUserFocus :class="icon" />Act as</button>
                </div>
                <div :class="sep" />
                <div class="p-1">
                    <div class="px-2 pt-1 pb-0.5 text-caption text-muted-foreground">Preferences</div>
                    <div class="flex items-center gap-2 px-2 py-1">
                        <span class="flex-1 text-body">Theme</span>
                        <ToggleGroup :model-value="theme" type="single" variant="segment" aria-label="Theme" @update:model-value="(v) => v && setTheme(v)">
                            <ToggleGroupItem value="light"><PhSun class="size-3.5" />Light</ToggleGroupItem>
                            <ToggleGroupItem value="dark"><PhMoon class="size-3.5" />Dark</ToggleGroupItem>
                        </ToggleGroup>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-1 border-t p-1">
                    <button :class="[item, 'justify-center']"><PhQuestion :class="icon" />Help</button>
                    <button :class="[item, 'justify-center']"><PhSignOut :class="icon" />Sign out</button>
                </div>
            </div>

            <!-- D · Minimal: the slimmest list. Name and billet on top, the actions, a Dark theme switch, and the
                 scope and sync lines together in a muted footer. -->
            <div v-else-if="variant === 'd'" :class="[panel, 'w-[264px]']">
                <div class="px-3 pt-3 pb-2 leading-tight">
                    <span class="block truncate text-body font-semibold">{{ me.name }}</span>
                    <span class="block truncate text-caption text-muted-foreground">{{ me.billet }}</span>
                </div>
                <div v-if="viewing" class="mx-1 mb-1 flex items-center gap-2 rounded-sm bg-muted px-2 py-1.5 text-caption">
                    <span class="min-w-0 flex-1 truncate">Viewing as <span class="font-medium">{{ viewed.name }}</span></span>
                    <button class="font-medium underline-offset-2 hover:underline">Exit</button>
                </div>
                <div :class="sep" />
                <div class="p-1">
                    <button :class="item"><PhEye :class="icon" />View as another leader</button>
                    <button :class="item"><PhUserFocus :class="icon" />Act as</button>
                    <button :class="item" role="switch" :aria-checked="theme === 'dark'" @click="setTheme(theme === 'dark' ? 'light' : 'dark')">
                        <PhMoon :class="icon" /><span class="flex-1">Dark theme</span>
                        <span class="relative h-4 w-7 rounded-full transition-colors" :class="theme === 'dark' ? 'bg-primary' : 'bg-input'">
                            <span class="absolute top-0.5 size-3 rounded-full bg-background transition-[left]" :class="theme === 'dark' ? 'left-3.5' : 'left-0.5'" />
                        </span>
                    </button>
                    <button :class="item"><PhQuestion :class="icon" />Help and release notes</button>
                    <button :class="item"><PhSignOut :class="icon" />Sign out</button>
                </div>
                <div class="border-t px-3 py-2 text-caption leading-snug text-muted-foreground">
                    <span class="block">Sees {{ scope }} and all units under it, {{ viewing ? `as ${viewed.name} sees it` : 'as an Admin' }}</span>
                    <span class="block">{{ sync }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
