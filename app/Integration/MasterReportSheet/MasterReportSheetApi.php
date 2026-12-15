<?php

namespace App\Integration\MasterReportSheet;

use App\Integration\MasterReportSheet\Requests\SendRecordRequest;
use Saloon\Http\Response;
use Throwable;

/**
 * The single door out to S6 HQ's Master report sheet (AD-3, #185): it posts one sent report as a record and does
 * nothing else. The endpoint's address and API key come from env through config (AD-23), injected by the composition
 * root; the key goes in the body, as the endpoint asks, and never into a log or an error message.
 *
 * **Optional.** Without an https URL and a key {@see isConfigured()} is false and nothing is sent.
 *
 * **What counts as taken.** A 2xx answer, unless it says otherwise: JSON with `ok`, `success` or `status` saying it
 * failed, or with an `error`, is a refusal, and so is an HTML page (what Google shows for a script that failed, or for
 * a web app that asks to sign in). Anything else, plain text or other JSON, is taken.
 */
class MasterReportSheetApi
{
    public const TYPE_BATTALION = 'battalion';

    public const TYPE_STAFF = 'staff';

    public const TYPE_SECTION = 'section';

    public const TYPES = [self::TYPE_BATTALION, self::TYPE_STAFF, self::TYPE_SECTION];

    /**
     * `?array`: `config('services.master_report_sheet')` is null if the block is missing.
     *
     * @param  array{url?: string|null, api_key?: string|null}|null  $config
     */
    public function __construct(#[\SensitiveParameter] private readonly ?array $config = []) {}

    /** Whether the endpoint is set up: an https URL and a key. */
    public function isConfigured(): bool
    {
        return str_starts_with(strtolower($this->url()), 'https://') && $this->apiKey() !== '';
    }

    /**
     * Post one record.
     *
     * @param  array<string, string>  $data
     *
     * @throws MasterReportSheetUnavailable when it is not configured, cannot be reached or does not take the record
     */
    public function send(string $type, array $data): void
    {
        if (! $this->isConfigured()) {
            throw MasterReportSheetUnavailable::misconfigured();
        }

        if (! in_array($type, self::TYPES, true)) {
            throw MasterReportSheetUnavailable::refused("unknown record type {$type}");
        }

        try {
            $response = (new MasterReportSheetConnector($this->url()))->send(new SendRecordRequest($this->apiKey(), $type, $data));
        } catch (MasterReportSheetUnavailable $e) {
            throw $e;
        } catch (Throwable $e) {
            // A redirect refused in the connector arrives wrapped by the HTTP client.
            if ($e->getPrevious() instanceof MasterReportSheetUnavailable) {
                throw $e->getPrevious();
            }

            throw MasterReportSheetUnavailable::unreachable(class_basename($e));
        }

        self::judge($response);
    }

    /** @throws MasterReportSheetUnavailable when the answer is an error, a redirect, an HTML page or JSON saying it failed */
    private static function judge(Response $response): void
    {
        if ($response->redirect()) {
            throw MasterReportSheetUnavailable::refused("it answered with a redirect it was not followed through (HTTP {$response->status()})");
        }

        if ($response->failed()) {
            throw MasterReportSheetUnavailable::httpError($response->status());
        }

        $body = trim($response->body());
        $type = strtolower((string) $response->header('Content-Type'));

        if (str_contains($type, 'text/html') || str_starts_with(strtolower($body), '<!doctype html') || str_starts_with(strtolower($body), '<html')) {
            throw MasterReportSheetUnavailable::refused('it answered with a web page, not a result');
        }

        $json = json_decode($body, true);

        if (! is_array($json)) {
            return;
        }

        $said = static fn (string $key) => array_key_exists($key, $json) ? $json[$key] : null;
        $failed = $said('ok') === false
            || $said('success') === false
            || (is_string($said('status')) && in_array(strtolower($said('status')), ['error', 'failed', 'failure', 'fail'], true))
            || (filled($said('error')) && $said('error') !== false);

        if ($failed) {
            throw MasterReportSheetUnavailable::refused('it answered that the record failed');
        }
    }

    private function url(): string
    {
        return trim((string) ($this->config['url'] ?? ''));
    }

    private function apiKey(): string
    {
        return trim((string) ($this->config['api_key'] ?? ''));
    }
}
