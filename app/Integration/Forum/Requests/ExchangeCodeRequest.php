<?php

namespace App\Integration\Forum\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasFormBody;

/**
 * Exchanges an OAuth2 authorization code for an access token.
 * `POST {base}/api/oauth2/token` (XenForo 2.3), form-encoded body. With PKCE on, the
 * verifier whose challenge went out on the authorize URL rides along as `code_verifier`.
 */
class ExchangeCodeRequest extends Request implements HasBody
{
    use HasFormBody;

    protected Method $method = Method::POST;

    public function __construct(
        #[\SensitiveParameter] private readonly string $code,
        private readonly string $clientId,
        #[\SensitiveParameter] private readonly string $clientSecret,
        private readonly string $redirectUri,
        #[\SensitiveParameter] private readonly ?string $codeVerifier = null,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/api/oauth2/token';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultBody(): array
    {
        $body = [
            'grant_type' => 'authorization_code',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
            'code' => $this->code,
        ];

        if ($this->codeVerifier !== null) {
            $body['code_verifier'] = $this->codeVerifier;
        }

        return $body;
    }
}
