<?php

namespace App\Support\Logs;

/**
 * The developer console's Logs panel (#834) follows the shared daily log file: the first read takes the end of the
 * file, each later one what was written after the offset it was given. Lines are parsed from the `shared` channel's
 * format ({@see LogSource::FORMAT}); a line in any other shape still shows, as its raw text. An entry may run over
 * several lines (an exception's stack trace): a line that does not start a new entry belongs to the one before it.
 */
class LogFeed
{
    /** The most a read returns at once: the end of the file on the first read, the next stretch after that. */
    public const MAX_BYTES = 256 * 1024;

    private const STARTS_ENTRY = '/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] /';

    private const LINE = '/^\[(?<at>\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] (?<source>[A-Za-z0-9_-]+)\.(?<level>[A-Z]+): (?<message>.*?)(?: (?<context>\{.*\}|\[.*\]))?\s*$/s';

    public function __construct(private readonly string $directory) {}

    public static function file(string $date): string
    {
        return "laravel-{$date}.log";
    }

    /**
     * @param  string  $date  `Y-m-d`, the day of the file
     * @param  ?int  $offset  where the last read ended; null for the end of the file
     * @return array{file: string, offset: int, reset: bool, entries: list<array{id: int, at: ?string, level: string, source: ?string, text: string, context: ?string}>}
     *
     * @throws \InvalidArgumentException for a date that is not `Y-m-d` or a negative offset: the date names a file
     */
    public function read(string $date, ?int $offset): array
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || ($offset !== null && $offset < 0)) {
            throw new \InvalidArgumentException('A log is read by its Y-m-d date, from an offset of 0 or more.');
        }

        $file = self::file($date);
        $path = $this->directory.DIRECTORY_SEPARATOR.$file;
        $size = is_file($path) ? (int) filesize($path) : 0;

        // A smaller file than the offset means it was replaced: start again from its end.
        $reset = $offset !== null && $offset > $size;
        $from = $offset === null || $reset ? max(0, $size - self::MAX_BYTES) : $offset;
        $to = min($size, $from + self::MAX_BYTES);

        if ($to <= $from) {
            return ['file' => $file, 'offset' => $from, 'reset' => $reset, 'entries' => []];
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            // Gone or unreadable since it was measured (rotated, permissions): said, not shown as an empty day.
            throw new \RuntimeException("The log file {$file} could not be opened.");
        }
        fseek($handle, $from);
        $chunk = (string) fread($handle, $to - $from);
        fclose($handle);

        // Starting mid-file, the first line is cut: skip to the next whole one.
        $skip = 0;
        if ($from > 0 && ($offset === null || $reset)) {
            $newline = strpos($chunk, "\n");
            $skip = $newline === false ? strlen($chunk) : $newline + 1;
        }
        // A line still being written stays for the next read.
        $end = strrpos($chunk, "\n");
        $end = $end === false ? $skip : $end + 1;

        $entries = [];
        $position = $skip;
        foreach (explode("\n", substr($chunk, $skip, max(0, $end - $skip))) as $line) {
            $id = $from + $position;
            $position += strlen($line) + 1;
            if (trim($line) === '') {
                continue;
            }
            if ($entries !== [] && preg_match(self::STARTS_ENTRY, $line) !== 1) {
                // The rest of the entry before (a stack trace line): kept with it, so its level filters it too.
                $last = array_key_last($entries);
                $more = mb_scrub($line, 'UTF-8');
                $entries[$last]['context'] = $entries[$last]['context'] === null ? $more : $entries[$last]['context']."\n".$more;

                continue;
            }
            $entries[] = ['id' => $id, ...self::parse($line)];
        }

        return ['file' => $file, 'offset' => $from + max($end, $skip), 'reset' => $reset, 'entries' => $entries];
    }

    /** @return array{at: ?string, level: string, source: ?string, text: string, context: ?string} */
    public static function parse(string $line): array
    {
        $line = mb_scrub($line, 'UTF-8');

        if (preg_match(self::LINE, $line, $match) !== 1) {
            return ['at' => null, 'level' => 'info', 'source' => null, 'text' => $line, 'context' => null];
        }

        $context = $match['context'] ?? '';

        return [
            'at' => $match['at'],
            'level' => match ($match['level']) {
                'WARNING' => 'warning',
                'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY' => 'error',
                default => 'info',
            },
            'source' => $match['source'],
            'text' => $match['message'],
            'context' => $context === '' || $context === '[]' ? null : $context,
        ];
    }
}
