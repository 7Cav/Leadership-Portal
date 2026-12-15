<?php

namespace App\Integration\Dragnet;

/**
 * Why the Dragnet seam could not say who was on a DCS server. Carried on {@see DragnetUnavailable} so a caller (the
 * capture run) can pick how to record the outage from a discriminator rather than by matching message text.
 */
enum DragnetFailureReason: string
{
    /** No base URL or token is configured: a deployment fault. */
    case Misconfigured = 'misconfigured';

    /** Connection failed: DNS, refused, timed out, or an unusable base URL. */
    case Unreachable = 'unreachable';

    /** Dragnet answered with an error status (401/403 for a bad token, 404 for a server it does not know, 429, 5xx). */
    case HttpError = 'http_error';

    /** Dragnet answered successfully with a body we could not use. */
    case Malformed = 'malformed';

    /** Dragnet has not copied the server's sessions up to the end of the window yet, so its answer may be short. */
    case Behind = 'behind';
}
