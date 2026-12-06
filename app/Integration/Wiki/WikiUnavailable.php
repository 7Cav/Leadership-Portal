<?php

namespace App\Integration\Wiki;

use RuntimeException;

/** The wiki could not be read: unreachable, an error or a redirect, an answer over the size cap, or a refused address. */
class WikiUnavailable extends RuntimeException
{
    public static function because(string $why): self
    {
        return new self("The wiki could not be read: {$why}.");
    }
}
