<?php

namespace App\Support\Logs;

use Illuminate\Log\Logger;
use Monolog\Formatter\LineFormatter;
use Monolog\LogRecord;

/**
 * The `shared` log channel's tap (#834): portal-app, queue and scheduler all write one daily file under storage/app/logs,
 * so each line names the container that wrote it, as `[2026-12-09 19:31:07] queue.ERROR: …`. The developer console's
 * Logs panel reads that name back ({@see LogFeed}), and `grep` reads it as it is.
 *
 * The source is LOG_SOURCE when the environment sets it, otherwise the command the process runs: `queue:work` and
 * `queue:listen` are the queue, `schedule:work` and `schedule:run` the scheduler, anything else the app. A long-running worker puts what it
 * found into its own environment ({@see inherit()}), so the commands the scheduler starts as child processes log as the
 * scheduler too.
 */
class LogSource
{
    public const FORMAT = "[%datetime%] %extra.source%.%level_name%: %message% %context%\n";

    public function __invoke(Logger $logger): void
    {
        $source = self::current();

        foreach ($logger->getHandlers() as $handler) {
            $handler->pushProcessor(fn (LogRecord $record) => $record->with(extra: [...$record->extra, 'source' => $source]));
            $handler->setFormatter(new LineFormatter(self::FORMAT, 'Y-m-d H:i:s', false, true));
        }
    }

    public static function current(): string
    {
        $configured = getenv('LOG_SOURCE');
        if (is_string($configured) && preg_match('/^[a-z][a-z0-9-]{0,30}$/', $configured) === 1) {
            return $configured;
        }

        return self::fromArguments($_SERVER['argv'] ?? []);
    }

    /** @param  array<int, mixed>  $argv */
    public static function fromArguments(array $argv): string
    {
        $command = (string) ($argv[1] ?? '');

        return match (true) {
            str_starts_with($command, 'queue:work'), str_starts_with($command, 'queue:listen') => 'queue',
            str_starts_with($command, 'schedule:work'), str_starts_with($command, 'schedule:run') => 'scheduler',
            default => 'app',
        };
    }

    /** Hand the worker's source to the processes it starts. Called once at boot; LOG_SOURCE set by hand wins. */
    public static function inherit(): void
    {
        if (getenv('LOG_SOURCE') === false && ($source = self::current()) !== 'app') {
            putenv("LOG_SOURCE={$source}");
        }
    }
}
