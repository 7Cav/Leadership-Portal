import xterm from '@xterm/headless';

const { Terminal } = xterm;

// What a line was when Enter was pressed (#834), read off a headless copy of the terminal rather than rebuilt from
// keystrokes. The shell, tinker or anything else draws the line it is about to run: history recall, tab completion,
// cursor edits and pastes all end up on screen, and none of them can be followed from the keys alone.
//
// The line starts where the cursor stood when the first key of it was typed, so the prompt is left out. A marker holds
// that row while the scrollback moves. When the cursor is no longer on that line (a full-screen program, output that
// arrived in between) the whole line under the cursor is taken instead, prompt and all: more than was typed, never
// less.

export class LineCapture {
    constructor(cols = 80, rows = 24) {
        this.terminal = new Terminal({ cols, rows, scrollback: 2000, allowProposedApi: true });
        this.start = null;
    }

    /** Feed it what the PTY printed; resolves once the copy has drawn it. */
    write(data) {
        return new Promise((resolve) => this.terminal.write(data, resolve));
    }

    resize(cols, rows) {
        this.terminal.resize(cols, rows);
    }

    /** Whether the next key begins a line (nothing typed since the last Enter or interrupt). */
    get awaitingStart() {
        return this.start === null;
    }

    /** The cursor's place now is where the line being typed begins. */
    markStart() {
        this.forget();
        const buffer = this.terminal.buffer.active;
        this.start = { marker: this.terminal.registerMarker(0), col: buffer.cursorX };
    }

    /** The next key begins a new line: after Enter, Ctrl+C or Ctrl+D. */
    forget() {
        this.start?.marker?.dispose();
        this.start = null;
    }

    /** The line under the cursor, from where it began when that is known. */
    capture() {
        const buffer = this.terminal.buffer.active;
        const cursorRow = buffer.baseY + buffer.cursorY;

        let first = cursorRow;
        while (first > 0 && buffer.getLine(first)?.isWrapped) first -= 1;
        let last = cursorRow;
        while (buffer.getLine(last + 1)?.isWrapped) last += 1;

        let from = first;
        let col = 0;
        const markRow = this.start?.marker?.line ?? -1;
        if (markRow >= first && markRow <= last) {
            from = markRow;
            col = this.start.col;
        }

        let text = '';
        for (let row = from; row <= last; row += 1) {
            const line = buffer.getLine(row);
            if (!line) break;
            text += line.translateToString(row === last, row === from ? col : 0);
        }

        return text.trimEnd();
    }

    dispose() {
        this.forget();
        this.terminal.dispose();
    }
}
