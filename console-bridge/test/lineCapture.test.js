// @vitest-environment node
import { describe, expect, it } from 'vitest';
import { LineCapture } from '../src/lineCapture.js';

// The console records the line as the screen shows it at Enter (#834), not as the keys were pressed.
async function typed(capture, prompt, ...chunks) {
    await capture.write(prompt);
    capture.markStart();
    for (const chunk of chunks) await capture.write(chunk);

    return capture.capture();
}

describe('LineCapture', () => {
    it('reads the typed line without the prompt', async () => {
        const capture = new LineCapture(80, 24);

        expect(await typed(capture, '\x1b[33mwww-data@portal-app\x1b[0m:/var/www/html$ ', 'php artisan queue:failed')).toBe('php artisan queue:failed');
    });

    it('follows edits the keys alone cannot: backspace, cursor moves, a line redrawn by history recall', async () => {
        const capture = new LineCapture(80, 24);
        await capture.write('$ ');
        capture.markStart();
        // Typed "php artisn", backspaced twice, fixed it: the shell echoes BS SP BS and the new letters.
        await capture.write('php artisn');
        await capture.write('\b \b\b \b');
        await capture.write('san');
        expect(capture.capture()).toBe('php artisan');

        // Arrow up: the shell clears to the end of the line and redraws an older command after the prompt.
        await capture.write('\r$ \x1b[K');
        await capture.write('php artisan schedule:list');
        expect(capture.capture()).toBe('php artisan schedule:list');
    });

    it('joins a line the terminal wrapped', async () => {
        const capture = new LineCapture(20, 10);
        const long = 'grep -n SyncLoasJob storage/app/logs/today.log';

        expect(await typed(capture, '$ ', long)).toBe(long);
    });

    it('takes the whole line, prompt and all, when the cursor left the line that was started', async () => {
        const capture = new LineCapture(80, 24);
        await capture.write('$ ');
        capture.markStart();
        await capture.write('sleep 1\r\nbackground output\r\n> ');
        await capture.write("echo 'x'");

        expect(capture.capture()).toBe("> echo 'x'");
    });

    it('keeps the start of the line while the scrollback moves', async () => {
        const capture = new LineCapture(40, 4);
        for (let i = 0; i < 30; i += 1) await capture.write(`line ${i}\r\n`);

        expect(await typed(capture, '>>> ', '$user->count()')).toBe('$user->count()');
    });

    it('reads tinker lines the same way', async () => {
        const capture = new LineCapture(80, 24);

        expect(await typed(capture, '> ', "App\\Models\\Loa::where('updated_at', '>', now()->subHour())->count()")).toBe(
            "App\\Models\\Loa::where('updated_at', '>', now()->subHour())->count()",
        );
    });
});
