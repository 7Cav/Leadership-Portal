<?php

namespace App\Integration\MasterReportSheet\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * One record for the Master report sheet, as S6 HQ's endpoint takes it: `POST {url}` with the JSON body
 * `{apiKey, type, data}`, `type` being `battalion`, `staff` or `section` and `data` the record's fields in the sheet's
 * column order.
 */
class SendRecordRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    /**
     * @param  array<string, string>  $data
     */
    public function __construct(
        #[\SensitiveParameter] private readonly string $apiKey,
        private readonly string $type,
        private readonly array $data,
    ) {}

    public function resolveEndpoint(): string
    {
        return '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return ['apiKey' => $this->apiKey, 'type' => $this->type, 'data' => $this->data];
    }
}
