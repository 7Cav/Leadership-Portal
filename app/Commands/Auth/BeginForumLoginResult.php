<?php

namespace App\Commands\Auth;

/**
 * The output of {@see BeginForumLogin}: where to send the browser, and the CSRF
 * `state` nonce the controller must stash in the session to verify on callback, and,
 * with PKCE on, the code verifier it stashes beside it for the token exchange (null when off).
 */
readonly class BeginForumLoginResult
{
    public function __construct(
        public string $authorizeUrl,
        public string $state,
        #[\SensitiveParameter] public ?string $codeVerifier = null,
    ) {}
}
