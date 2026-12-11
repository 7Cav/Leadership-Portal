<?php

use App\Support\Logs\LogFeed;
use App\Support\Logs\LogSource;

// #834 — the shared log file's lines name their container, and the console's Logs panel reads them back.

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/logfeed-'.bin2hex(random_bytes(4));
    mkdir($this->directory);
    $this->file = $this->directory.'/'.LogFeed::file('2026-12-11');
});
afterEach(function () {
    @unlink($this->file);
    @rmdir($this->directory);
});

it('names the container from the command the process runs', function () {
    expect(LogSource::fromArguments(['artisan', 'queue:work', '--sleep=3']))->toBe('queue')
        ->and(LogSource::fromArguments(['artisan', 'schedule:work']))->toBe('scheduler')
        ->and(LogSource::fromArguments(['artisan', 'schedule:run']))->toBe('scheduler')
        ->and(LogSource::fromArguments(['artisan', 'tinker']))->toBe('app')
        ->and(LogSource::fromArguments([]))->toBe('app');
});

it('parses a line of the shared format, and keeps any other line as text', function () {
    expect(LogFeed::parse('[2026-12-11 19:31:07] queue.ERROR: SyncLoasJob failed: 429 {"attempt":3}'))->toBe([
        'at' => '2026-12-11 19:31:07', 'level' => 'error', 'source' => 'queue', 'text' => 'SyncLoasJob failed: 429', 'context' => '{"attempt":3}',
    ])
        ->and(LogFeed::parse('[2026-12-11 19:31:07] app.WARNING: Slow page  ')['level'])->toBe('warning')
        ->and(LogFeed::parse('[2026-12-11 19:31:07] app.NOTICE: Hello []')['context'])->toBeNull()
        ->and(LogFeed::parse('PHP Fatal error: out of memory'))->toBe(['at' => null, 'level' => 'info', 'source' => null, 'text' => 'PHP Fatal error: out of memory', 'context' => null]);
});

it('reads the end of the file first, then only what was written after, never a half-written line', function () {
    $feed = new LogFeed($this->directory);
    expect($feed->read('2026-12-11', null))->toBe(['file' => 'laravel-2026-12-11.log', 'offset' => 0, 'reset' => false, 'entries' => []]);

    file_put_contents($this->file, "[2026-12-11 19:30:00] scheduler.INFO: one \n[2026-12-11 19:30:02] queue.INFO: two \n[2026-12-11 19:30:03] queue.INFO: thr");
    $first = $feed->read('2026-12-11', null);
    expect(array_column($first['entries'], 'text'))->toBe(['one', 'two']);

    file_put_contents($this->file, "ee \n", FILE_APPEND);
    $next = $feed->read('2026-12-11', $first['offset']);
    expect(array_column($next['entries'], 'text'))->toBe(['three'])
        ->and($feed->read('2026-12-11', $next['offset'])['entries'])->toBe([]);
});

it('starts again from the end when the file was replaced', function () {
    file_put_contents($this->file, "[2026-12-11 19:30:00] app.INFO: fresh \n");

    $read = (new LogFeed($this->directory))->read('2026-12-11', 999999);

    expect($read['reset'])->toBeTrue()->and(array_column($read['entries'], 'text'))->toBe(['fresh']);
});

it('reads no more than its limit from a large file, from a whole line', function () {
    $line = '[2026-12-11 19:30:00] app.INFO: '.str_repeat('x', 200)." \n";
    file_put_contents($this->file, str_repeat($line, (int) ceil(LogFeed::MAX_BYTES / strlen($line)) + 50));

    $read = (new LogFeed($this->directory))->read('2026-12-11', null);

    expect($read['offset'])->toBe(filesize($this->file))
        ->and(count($read['entries']))->toBeLessThanOrEqual(intdiv(LogFeed::MAX_BYTES, strlen($line)))
        ->and($read['entries'][0]['source'])->toBe('app');
});

it('keeps a stack trace with the entry it belongs to, so the level filter keeps it too', function () {
    file_put_contents($this->file, implode("\n", [
        '[2026-12-11 19:31:07] queue.ERROR: SyncLoasJob failed {"exception":"[object] (RuntimeException(code: 0): 429',
        '[stacktrace]',
        '#0 /var/www/html/app/Jobs/SyncLoasJob.php(41): fail()',
        '"}',
        '[2026-12-11 19:31:08] app.INFO: Next',
        '',
    ]));

    $entries = (new LogFeed($this->directory))->read('2026-12-11', 0)['entries'];

    expect($entries)->toHaveCount(2)
        ->and($entries[0]['level'])->toBe('error')
        ->and($entries[0]['context'])->toContain('#0 /var/www/html/app/Jobs/SyncLoasJob.php(41): fail()')
        ->and($entries[1]['text'])->toBe('Next');
});

it('refuses a date that is not a day, or a negative offset: the date names the file', function () {
    $feed = new LogFeed($this->directory);

    expect(fn () => $feed->read('../../.env', null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $feed->read('2026-12-11', -1))->toThrow(InvalidArgumentException::class);
});
