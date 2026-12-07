<?php

namespace App\Integration\Wiki\Requests;

use App\Integration\Wiki\WikiApi;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Reads one path on the wiki: a page (`/wiki/Charlie_Company_C/2-7`) or an image (`/images/3/3e/x.png`). The path is
 * checked by {@see WikiApi} before it gets here. The only request class in `Integration/Wiki`;
 * nothing that changes the wiki is modelled.
 */
class GetWikiPathRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly string $path) {}

    public function resolveEndpoint(): string
    {
        return $this->path;
    }
}
