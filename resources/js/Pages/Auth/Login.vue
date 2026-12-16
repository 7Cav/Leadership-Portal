<script setup>
import { Head } from '@inertiajs/vue3';
import { PhLockSimple } from '@phosphor-icons/vue';
import Notice from '@/components/Notice.vue';
import { Button } from '@/components/ui/button';

// Sign-in (Story 1.4; the picked Enterprise console card since Story 10.6): one centred panel on the muted page, one
// gold "Continue with 7Cav SSO". A failed or cancelled callback flashes `error` (AC #5), shown as the page's critical
// notice with the reason the app gives and a way to try again. Outside the app shell (resolveLayout), so it themes from
// the pre-paint class on <html> alone.
defineProps({
    error: { type: String, default: null },
});
</script>

<template>
    <Head title="Sign in · 7Cav Leadership Portal" />

    <main class="flex min-h-screen flex-col items-center justify-center bg-muted px-6 py-16 text-body text-foreground">
        <!-- No shadow (the system's rule): a hairline border sets the panel off the muted page. -->
        <div class="w-full max-w-[400px] rounded-lg border border-border bg-card px-10 pt-10 pb-8" data-testid="sign-in-panel">
            <img src="/assets/cav-shield.png" alt="7th Cavalry" class="h-12 w-auto" />
            <h1 class="mt-6 text-heading leading-7 font-semibold">Sign in to Leadership Portal</h1>
            <p class="mt-1 text-muted-foreground">Weekly roll call, section practice and reports for 7Cav leaders, in one place.</p>

            <Notice v-if="error" tone="critical" title="We couldn’t sign you in" class="mt-6" data-testid="sign-in-error">
                {{ error }}
                <template #action>
                    <!-- Full-page navigation (not an Inertia visit): it leaves the app for 7cav.us. -->
                    <Button href="/auth/redirect" variant="secondary" size="sm" data-testid="sign-in-retry">Try again</Button>
                </template>
            </Notice>

            <!-- Full-page navigation (not an Inertia visit): it leaves the app for 7cav.us. -->
            <Button href="/auth/redirect" variant="primary" size="lg" class="mt-6 w-full" data-testid="sso-button">Continue with 7Cav SSO</Button>
            <p class="mt-4 flex items-start gap-2 text-caption text-muted-foreground">
                <PhLockSimple class="mt-px size-3.5 shrink-0" aria-hidden="true" />
                <span>You will be sent to 7cav.us to authorize. The portal reads only your forum identity, never your password.</span>
            </p>
        </div>

        <nav class="mt-6 flex max-w-[400px] flex-col items-center gap-1.5 text-center text-caption text-muted-foreground" aria-label="Help with signing in">
            <a href="https://7cav.us/help/" class="underline underline-offset-2 hover:text-foreground">Trouble signing in?</a>
            <p>New to the regiment? Visit <a href="https://7cav.us/enlist" class="underline underline-offset-2 hover:text-foreground">recruitment</a> first.</p>
            <p>Still stuck? <a href="https://7cav.us/tickets/categories/31/create" class="underline underline-offset-2 hover:text-foreground">Open a ticket for S6</a>.</p>
            <p>Found a bug or a security issue? See <a href="/.well-known/security.txt" class="underline underline-offset-2 hover:text-foreground">how to report it</a>.</p>
        </nav>
    </main>
</template>
