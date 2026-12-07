<?php

namespace App\Integration\Wiki;

use App\Integration\Wiki\Requests\GetWikiPathRequest;
use Throwable;

/**
 * The single door out to the 7Cav wiki (AD-3), for the one-time patch import (#757): a company's page, and an image
 * the page shows. Read-only, and only ever `https://wiki.7cav.us` ({@see WikiConnector}).
 *
 * An image address is taken only when it is on the wiki host itself and under `/images/` with a PNG, JPEG or WebP
 * name ({@see imagePath()}), so a page cannot send the import anywhere else. Every failure leaves as
 * {@see WikiUnavailable}.
 */
class WikiApi
{
    /** The largest answer read, page or image. */
    public const MAX_BYTES = 2 * 1024 * 1024;

    private const IMAGE_PATH = '#^/images/[A-Za-z0-9/._%()-]{1,300}\.(?:png|jpe?g|webp)\z#i';

    private const PAGE_TITLE = '#^[A-Za-z0-9_/().-]{1,120}\z#';

    public function __construct(private readonly ?WikiConnector $connector = null) {}

    /** The HTML of the page `$title` (`Charlie_Company_C/2-7`). */
    public function page(string $title): string
    {
        if (preg_match(self::PAGE_TITLE, $title) !== 1 || str_contains($title, '..')) {
            throw WikiUnavailable::because('the page title is not allowed');
        }

        return $this->get('/wiki/'.$title);
    }

    /** The bytes of the image at `$url`, which must be a wiki image ({@see imagePath()}). */
    public function image(string $url): string
    {
        $path = self::imagePath($url) ?? throw WikiUnavailable::because('the image address is not on the wiki');

        return $this->get($path);
    }

    /**
     * The path of a wiki image address, as a page writes it (`/images/...`, `//wiki.7cav.us/images/...` or the full
     * `https://wiki.7cav.us/images/...`), or null for an address anywhere else, with a query, or of another type.
     */
    public static function imagePath(string $url): ?string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5));
        foreach (['https://wiki.7cav.us', '//wiki.7cav.us'] as $prefix) {
            if (str_starts_with(strtolower($url), $prefix.'/')) {
                $url = substr($url, strlen($prefix));
                break;
            }
        }

        return preg_match(self::IMAGE_PATH, $url) === 1 && ! str_contains($url, '..') ? $url : null;
    }

    private function get(string $path): string
    {
        try {
            $response = ($this->connector ?? new WikiConnector)->send(new GetWikiPathRequest($path));
        } catch (Throwable) {
            throw WikiUnavailable::because('the wiki did not answer');
        }

        if ($response->failed() || $response->status() !== 200) {
            throw WikiUnavailable::because('the wiki answered '.$response->status());
        }

        $body = $response->body();
        if (strlen($body) > self::MAX_BYTES) {
            throw WikiUnavailable::because('the answer is too large');
        }

        return $body;
    }
}
