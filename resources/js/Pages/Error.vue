<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

// The portal's own error page (13DEC26), for a page opened directly that ends in an error (App\Http\ErrorPage): the
// code, one plain sentence and a way back, on the sign-in page's muted ground. Outside the app shell (resolveLayout):
// a 404 for an unknown address never reaches the session, so there is nobody signed in to draw it for.
const props = defineProps({
    status: { type: Number, required: true },
    // A server error's reference, the one its log line carries.
    reference: { type: String, default: null },
});

const TICKET_URL = 'https://7cav.us/tickets/categories/31/create';

const COPY = {
    403: ['You do not have access to this page', 'It belongs to a unit outside yours, or needs a billet you do not hold.'],
    404: ['This page does not exist', 'The link may be old or mistyped.'],
    419: ['Your session expired', 'Go back, reload the page and try again.'],
    429: ['Too many requests', 'Wait a minute, then try again.'],
    500: ['Something went wrong', 'The error was logged. Try again in a moment.'],
    503: ['The portal is being updated', 'It will be back in a few minutes.'],
};

const copy = computed(() => COPY[props.status] ?? COPY[500]);
const canGoBack = typeof window !== 'undefined' && window.history.length > 1;

function back() {
    window.history.back();
}
</script>

<template>
    <Head :title="`${copy[0]} · 7Cav Leadership Portal`" />

    <main class="flex min-h-screen flex-col items-center justify-center bg-muted px-6 py-16 text-body text-foreground">
        <div class="w-full max-w-[440px] rounded-lg border border-border bg-card px-10 pt-10 pb-8" data-testid="error-panel">
            <img src="/assets/cav-shield.png" alt="7th Cavalry" class="h-12 w-auto" />
            <p class="mt-6 font-mono text-compact text-muted-foreground" data-testid="error-status">Error {{ status }}</p>
            <h1 class="mt-1 text-heading leading-7 font-semibold" data-testid="error-title">{{ copy[0] }}</h1>
            <p class="mt-1 text-muted-foreground" data-testid="error-text">{{ copy[1] }}</p>

            <p v-if="reference" class="mt-4 text-compact text-muted-foreground" data-testid="error-reference">
                Still happening? <a :href="TICKET_URL" class="underline underline-offset-2 hover:text-foreground">Open a ticket for S6</a> with reference
                <span class="font-mono text-foreground">{{ reference }}</span>.
            </p>

            <div class="mt-6 flex gap-2">
                <!-- Full-page links: the page is outside the app, and Home sends anyone not signed in on to sign in. -->
                <Button href="/home" variant="primary" size="sm" data-testid="error-home">Home</Button>
                <Button v-if="canGoBack && status !== 503" variant="secondary" size="sm" data-testid="error-back" @click="back">Back</Button>
            </div>
        </div>
    </main>
</template>
