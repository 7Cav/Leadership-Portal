<?php

namespace App\Integration\Cav\Requests;

use App\Integration\Cav\Data\RosterType;
use App\Sync\SyncQualificationsHandler;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Plugins\HasTimeout;

/**
 * Fetches one roster with each trooper's full profile, awards included, as a map of milpac relation id → profile.
 * `GET {base}/api/v1/roster/{roster}`.
 *
 * Only the daily qualification sync reads it ({@see SyncQualificationsHandler}): the hourly roster sync keeps
 * to the much smaller `/lite` variant ({@see FetchRosterRequest}), which leaves the awards out. A full roster is many
 * times larger, so it gets a longer timeout than the connector's ten seconds; it runs on the queue, never on a page.
 *
 * Takes the enum, not a string, for the same reason as {@see FetchRosterRequest}: the name goes into the URL path.
 */
class FetchFullRosterRequest extends Request
{
    use HasTimeout;

    public const TIMEOUT_SECONDS = 90;

    protected Method $method = Method::GET;

    protected int $requestTimeout = self::TIMEOUT_SECONDS;

    public function __construct(private readonly RosterType $roster) {}

    public function resolveEndpoint(): string
    {
        return "/api/v1/roster/{$this->roster->value}";
    }
}
