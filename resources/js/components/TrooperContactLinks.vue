<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { PhChatCircleText, PhDiscordLogo, PhIdentificationCard } from '@phosphor-icons/vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useDiscordTarget } from '@/composables/useDiscordTarget';
import { discordUrl, pmUrl } from '@/lib/contactLinks';

// The small links beside a trooper's name (#1228): their milpac on 7cav.us, a new forum PM to them, and their Discord
// profile. Each is drawn only when there is something to link to: no PM without a forum account (`pmTo`), no Discord
// without a Discord id. Discord opens in the browser or the app as the viewer chose (`useDiscordTarget`); before they
// have chosen, its icon is a button that asks, remembers the answer and opens the link.
const props = defineProps({
    // `milpacUrl`, `pmTo` and `discordId` as the server sends them (`trooperRow()`, `TrooperMilpac`).
    trooper: { type: Object, required: true },
    // The trooper's name for the links' labels ("Ruiz.B").
    name: { type: String, required: true },
    // Off where a page already links the milpac (the trooper page's "7cav.us" button).
    milpac: { type: Boolean, default: true },
});

const page = usePage();
const { target, setTarget } = useDiscordTarget();

const milpacHref = computed(() => (props.milpac && /^https:\/\//.test(props.trooper.milpacUrl ?? '') ? props.trooper.milpacUrl : null));
const pmHref = computed(() => pmUrl(page?.props?.forum?.baseUrl, props.trooper.pmTo));
// Whether there is a Discord profile to link to at all, whichever way it opens.
const hasDiscord = computed(() => discordUrl(props.trooper.discordId, 'browser') !== null);
const discordHref = computed(() => discordUrl(props.trooper.discordId, target.value));
const discordInApp = computed(() => target.value === 'app');

// The answer to "Open Discord in": saved, then the link opens as it will from now on. The app opens in this window, so
// no empty tab is left behind.
function openDiscord(choice) {
    setTarget(choice);
    const url = discordUrl(props.trooper.discordId, choice);
    if (!url) return;
    if (choice === 'app') window.location.assign(url);
    else window.open(url, '_blank', 'noopener,noreferrer');
}

const link = 'inline-flex size-5 shrink-0 items-center justify-center rounded-sm text-muted-foreground/70 outline-none hover:bg-muted hover:text-foreground focus-visible:text-foreground focus-visible:ring-2 focus-visible:ring-ring';
</script>

<template>
    <span v-if="milpacHref || pmHref || hasDiscord" class="inline-flex shrink-0 items-center gap-0.5" data-testid="contact-links">
        <a v-if="milpacHref" :href="milpacHref" target="_blank" rel="noopener noreferrer" :class="link" :title="`${name}'s milpac on 7cav.us`" data-testid="contact-milpac">
            <PhIdentificationCard class="size-3.5" aria-hidden="true" /><span class="sr-only">{{ name }}'s milpac on 7cav.us (opens in a new tab)</span>
        </a>
        <a v-if="pmHref" :href="pmHref" target="_blank" rel="noopener noreferrer" :class="link" :title="`Send ${name} a forum PM`" data-testid="contact-pm">
            <PhChatCircleText class="size-3.5" aria-hidden="true" /><span class="sr-only">Send {{ name }} a forum PM (opens in a new tab)</span>
        </a>
        <template v-if="hasDiscord">
            <a
                v-if="discordHref"
                :href="discordHref"
                :target="discordInApp ? undefined : '_blank'"
                :rel="discordInApp ? undefined : 'noopener noreferrer'"
                :class="link"
                :title="`${name} on Discord`"
                :data-target="target"
                data-testid="contact-discord"
            >
                <PhDiscordLogo class="size-3.5" aria-hidden="true" /><span class="sr-only">{{ name }} on Discord ({{ discordInApp ? 'opens the Discord app' : 'opens in a new tab' }})</span>
            </a>
            <DropdownMenu v-else :modal="false">
                <DropdownMenuTrigger :class="link" :title="`${name} on Discord`" :aria-label="`${name} on Discord: choose where Discord opens`" data-testid="contact-discord-ask">
                    <PhDiscordLogo class="size-3.5" aria-hidden="true" />
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" class="w-52">
                    <DropdownMenuLabel class="text-caption font-normal text-muted-foreground">Open Discord in</DropdownMenuLabel>
                    <DropdownMenuItem data-testid="contact-discord-browser" @select="openDiscord('browser')">Browser</DropdownMenuItem>
                    <DropdownMenuItem data-testid="contact-discord-app" @select="openDiscord('app')">Discord app</DropdownMenuItem>
                    <DropdownMenuLabel class="text-caption font-normal text-muted-foreground">Remembered on this device. Change it in the account menu.</DropdownMenuLabel>
                </DropdownMenuContent>
            </DropdownMenu>
        </template>
    </span>
</template>
