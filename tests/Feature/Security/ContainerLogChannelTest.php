<?php

use Illuminate\Support\Facades\Log;

// #1083: the production stack logs through the `container` channel. It writes to stderr as before, and adds the
// Slack channel only when `LOG_SLACK_WEBHOOK_URL` is set. `config/logging.php` is evaluated again here with a
// chosen environment, then the environment is put back (see ForumLoaConfigTest for why all three stores).

const SLACK_WEBHOOK_ENV = 'LOG_SLACK_WEBHOOK_URL';

function loggingConfigWithWebhook(?string $value): array
{
    $env = $_ENV[SLACK_WEBHOOK_ENV] ?? null;
    $server = $_SERVER[SLACK_WEBHOOK_ENV] ?? null;
    $process = getenv(SLACK_WEBHOOK_ENV);

    try {
        if ($value === null) {
            unset($_ENV[SLACK_WEBHOOK_ENV], $_SERVER[SLACK_WEBHOOK_ENV]);
            putenv(SLACK_WEBHOOK_ENV);
        } else {
            $_ENV[SLACK_WEBHOOK_ENV] = $_SERVER[SLACK_WEBHOOK_ENV] = $value;
            putenv(SLACK_WEBHOOK_ENV.'='.$value);
        }

        return require config_path('logging.php');
    } finally {
        $env === null ? $_ENV = array_diff_key($_ENV, [SLACK_WEBHOOK_ENV => 1]) : $_ENV[SLACK_WEBHOOK_ENV] = $env;
        $server === null ? $_SERVER = array_diff_key($_SERVER, [SLACK_WEBHOOK_ENV => 1]) : $_SERVER[SLACK_WEBHOOK_ENV] = $server;
        putenv($process === false ? SLACK_WEBHOOK_ENV : SLACK_WEBHOOK_ENV.'='.$process);
    }
}

it('writes to stderr alone while no webhook is set', function (?string $value) {
    expect(loggingConfigWithWebhook($value)['channels']['container']['channels'])->toBe(['stderr']);
})->with([null, '']);

it('adds Slack once a webhook is set', function () {
    $config = loggingConfigWithWebhook('https://hooks.slack.test/services/x');

    expect($config['channels']['container']['channels'])->toBe(['stderr', 'slack'])
        ->and($config['channels']['slack']['url'])->toBe('https://hooks.slack.test/services/x');
});

it('sends warnings and worse to Slack by default, not the info lines stderr keeps', function () {
    expect(loggingConfigWithWebhook('https://hooks.slack.test/services/x')['channels']['slack']['level'])->toBe('warning');
});

it('posts the message without its context, which holds user ids and exception details', function () {
    expect(loggingConfigWithWebhook('https://hooks.slack.test/services/x')['channels']['slack']['context'])->toBeFalse();
});

it('does not fail the request when Slack cannot be reached', function () {
    $config = loggingConfigWithWebhook('http://127.0.0.1:1/unreachable');
    config([
        'logging.channels.container' => $config['channels']['container'],
        'logging.channels.slack' => $config['channels']['slack'],
        // Keeps the warning out of the test output. Not a NullHandler: that stops the record before Slack.
        'logging.channels.stderr.handler_with.stream' => 'php://memory',
    ]);

    $thrown = rescue(fn () => Log::channel('container')->warning('Forum OAuth callback rejected: state missing or mismatched.'), fn (Throwable $e) => $e, report: false);

    expect($thrown)->toBeNull();
});

it('runs the production stack on the container channel', function () {
    expect(file_get_contents(base_path('docker-compose.yml')))->toContain('LOG_CHANNEL: container');
});
