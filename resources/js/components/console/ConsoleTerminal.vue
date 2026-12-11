<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Terminal } from '@xterm/xterm';
import { FitAddon } from '@xterm/addon-fit';
import { SearchAddon } from '@xterm/addon-search';
import '@xterm/xterm/css/xterm.css';
import { TERMINAL_THEME, endingText, socketUrl } from '@/lib/console';

// One developer console tab (#834): xterm.js on a WebSocket to the PTY bridge. The first message claims the session
// with the single-use token the page was handed; after that keys go to the shell and its output comes back. Every line
// is recorded by the bridge before it runs, so nothing here decides what is recorded. When the session closes the
// scrollback stays readable, and takes no more input, until the page is left. A reload never reattaches.
const props = defineProps({
    session: { type: Number, required: true },
    token: { type: String, required: true },
    fontSize: { type: Number, required: true },
    active: { type: Boolean, default: true },
    // For tests: what opens the socket.
    connect: { type: Function, default: (url) => new WebSocket(url) },
});

// `state`: { status: 'connecting' | 'open' | 'closed', ended, message }; `idle`: closes in ms; `input`: a key was sent;
// `palette`: Ctrl+K in the terminal.
// `clipboard`: a copy or paste the browser refused, in words.
const emit = defineEmits(['state', 'idle', 'input', 'palette', 'clipboard']);

const host = ref(null);
let terminal;
let fit;
let search;
let socket;
let observer;
let closed = false;

function send(message) {
    if (socket?.readyState === 1) socket.send(JSON.stringify(message));
}

function close(ended, message = null) {
    if (closed) return;
    closed = true;
    terminal.options.disableStdin = true;
    terminal.options.cursorBlink = false;
    // The bridge's own words when it has them (a line not recorded and not run, say), else how this kind of ending reads.
    terminal.write(`\r\n\x1b[33m${message ?? endingText(ended)} The scrollback stays here until you leave the page.\x1b[0m\r\n`);
    emit('state', { status: 'closed', ended, message });
}

function handle(raw) {
    let message;
    try {
        message = JSON.parse(raw.data);
    } catch {
        console.warn('An unreadable message from the console bridge was ignored.');
        return;
    }

    if (message.t === 'out') terminal.write(message.d);
    else if (message.t === 'ready') emit('state', { status: 'open', ended: null, message: null, expiresAt: message.expiresAt });
    else if (message.t === 'idle') emit('idle', message.closesInMs);
    else if (message.t === 'closed') close(message.ended, message.message);
}

function refit() {
    if (!props.active || !host.value?.offsetParent) return;
    fit.fit();
    send({ t: 'resize', cols: terminal.cols, rows: terminal.rows });
}

onMounted(() => {
    terminal = new Terminal({
        theme: TERMINAL_THEME,
        fontFamily: "ui-monospace, 'SF Mono', 'Cascadia Mono', Menlo, Consolas, monospace",
        fontSize: props.fontSize,
        cursorBlink: true,
        scrollback: 5000,
        allowProposedApi: true,
    });
    fit = new FitAddon();
    search = new SearchAddon();
    terminal.loadAddon(fit);
    terminal.loadAddon(search);
    terminal.open(host.value);
    fit.fit();

    // Ctrl+K (Cmd+K on a Mac) opens the command list; Ctrl+Shift+C and Ctrl+Shift+V copy and paste where Ctrl+C must stay
    // an interrupt. A clipboard the browser refuses is said in the terminal's own line, not lost.
    terminal.attachCustomKeyEventHandler((event) => {
        if (event.type !== 'keydown') return true;
        const key = event.key.toLowerCase();
        if ((event.ctrlKey || event.metaKey) && !event.shiftKey && key === 'k') {
            event.preventDefault();
            emit('palette');
            return false;
        }
        if (event.ctrlKey && event.shiftKey && key === 'c') {
            if (terminal.hasSelection()) navigator.clipboard?.writeText(terminal.getSelection()).catch(() => emit('clipboard', 'The browser did not allow copying.'));
            return false;
        }
        if (event.ctrlKey && event.shiftKey && key === 'v') {
            navigator.clipboard
                ?.readText()
                .then((text) => text && !closed && terminal.paste(text))
                .catch(() => emit('clipboard', 'The browser did not allow pasting. Use the browser’s own Paste, or Shift+Insert.'));
            return false;
        }
        return true;
    });

    terminal.onData((data) => {
        if (closed) return;
        send({ t: 'in', d: data });
        emit('input');
    });

    socket = props.connect(socketUrl());
    socket.onopen = () => send({ t: 'auth', session: props.session, token: props.token, cols: terminal.cols, rows: terminal.rows });
    socket.onmessage = handle;
    socket.onclose = () => close('dropped');
    emit('state', { status: 'connecting', ended: null, message: null });

    observer = new ResizeObserver(() => refit());
    observer.observe(host.value);
    if (props.active) terminal.focus();
});

watch(
    () => props.fontSize,
    (size) => {
        terminal.options.fontSize = size;
        refit();
    },
);
watch(
    () => props.active,
    (active) => {
        if (!active) return;
        requestAnimationFrame(() => {
            refit();
            terminal.focus();
        });
    },
);

onBeforeUnmount(() => {
    observer?.disconnect();
    if (socket && socket.readyState <= 1) socket.close();
    terminal?.dispose();
});

defineExpose({
    /** Put a snippet at the prompt, as typed; it runs only when Enter is pressed. */
    insert(text) {
        if (closed) return;
        send({ t: 'in', d: text });
        emit('input');
        terminal.focus();
    },
    find(term, backwards = false) {
        if (!term) return false;
        return backwards ? search.findPrevious(term) : search.findNext(term);
    },
    clearFind: () => search?.clearDecorations(),
    stay: () => send({ t: 'stay' }),
    end: () => send({ t: 'end' }),
    focus: () => terminal?.focus(),
    refit,
});
</script>

<template>
    <div ref="host" class="console-terminal size-full bg-[hsl(75_10%_7%)] px-3 py-2" data-testid="console-terminal" />
</template>

<style scoped>
.console-terminal :deep(.xterm-viewport) {
    scrollbar-color: hsl(75 6% 26%) transparent;
}
</style>
