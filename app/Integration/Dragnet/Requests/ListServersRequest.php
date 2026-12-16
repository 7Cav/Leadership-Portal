<?php

namespace App\Integration\Dragnet\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * The DCS servers Dragnet records attendance for, by the name it records them under (#155, #389): `GET {base}/servers`.
 */
class ListServersRequest extends Request
{
    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/servers';
    }
}
