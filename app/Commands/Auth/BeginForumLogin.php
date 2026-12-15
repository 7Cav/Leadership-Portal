<?php

namespace App\Commands\Auth;

use App\Integration\Forum\ForumApi;
use Illuminate\Support\Str;

/**
 * Staged action (AD-15): mints a single-use `state` nonce and builds the forum
 * authorize URL. The controller cannot reach the Forum seam directly (Deptrac:
 * Controller → CommandHandler → Integration), so even this read-shaped step is a
 * Command — it is the legitimate place the CSRF nonce is created. With PKCE on it
 * also mints the code verifier (64 chars, inside RFC 7636's 43–128) whose challenge
 * goes out on the URL.
 */
class BeginForumLogin
{
    public function __construct(private readonly ForumApi $forum) {}

    public function handle(): BeginForumLoginResult
    {
        $state = Str::random(40);
        $codeVerifier = $this->forum->usesPkce() ? Str::random(64) : null;

        return new BeginForumLoginResult(
            authorizeUrl: $this->forum->authorizeUrl($state, $codeVerifier),
            state: $state,
            codeVerifier: $codeVerifier,
        );
    }
}
