<?php

use App\Integration\GoogleDrive\GoogleDriveApi;
use App\Integration\GoogleDrive\Requests\RequestAccessTokenRequest;
use App\Integration\GoogleSheets\GoogleSheetsApi;
use App\Integration\GoogleSheets\GoogleSheetsConnector;
use App\Integration\GoogleSheets\GoogleSheetsUnavailable;
use App\Integration\GoogleSheets\Requests\AppendRowRequest;
use App\Integration\GoogleSheets\Requests\UpdateRowRequest;
use Saloon\Enums\Method;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;

/**
 * The reports sheet seam: a new row is appended, an edited report's row is overwritten where it is, and nothing else
 * leaves. Every call is faked with Saloon's MockClient; the key is generated for the test.
 */
function sheetsApi(): GoogleSheetsApi
{
    static $key = null;

    if ($key === null) {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $key);
    }

    return new GoogleSheetsApi(
        new GoogleDriveApi(['service_account_email' => 'portal@cav-test.iam.gserviceaccount.com', 'private_key' => $key]),
        ['spreadsheet_id' => 'sheet-123'],
    );
}

function sheetsMocks(): MockClient
{
    return MockClient::global([
        RequestAccessTokenRequest::class => MockResponse::make(['access_token' => 'ya29.test-token', 'expires_in' => 3599, 'token_type' => 'Bearer']),
        AppendRowRequest::class => MockResponse::make(['updates' => ['updatedRange' => "'Weekly Staff Report 2O26'!A57:V57"]]),
        UpdateRowRequest::class => MockResponse::make(['updatedRange' => "'Weekly Staff Report 2O26'!A57:V57"]),
    ]);
}

it('appends a new row and hands back the range it landed on', function () {
    $mock = sheetsMocks();

    expect(sheetsApi()->append('Weekly Staff Report 2O26', ['a', 'b']))->toBe("'Weekly Staff Report 2O26'!A57:V57");

    $mock->assertSent(AppendRowRequest::class);
});

it('overwrites the row an earlier append returned, so a re-sent report goes through', function () {
    $mock = sheetsMocks();

    sheetsApi()->update("'Weekly Staff Report 2O26'!A57:V57", ['a', 'c']);

    $mock->assertSent(function (Request $request, $response) {
        $pending = $response->getPendingRequest();

        return $request instanceof UpdateRowRequest
            && $pending->getMethod() === Method::PUT
            && $pending->body()->all()['values'] === [['a', 'c']];
    });
});

it('lets the Sheets connector send nothing but a row append or a row update', function (Method $method, string $path) {
    $mock = MockClient::global([MockResponse::make([])]);
    $request = new class($method, $path) extends Request
    {
        public function __construct(Method $method, private readonly string $path)
        {
            $this->method = $method;
        }

        public function resolveEndpoint(): string
        {
            return $this->path;
        }
    };

    expect(fn () => (new GoogleSheetsConnector('token'))->send($request))->toThrow(GoogleSheetsUnavailable::class, 'refused before sending');
    $mock->assertNothingSent();
})->with([
    'a read' => [Method::GET, '/v4/spreadsheets/sheet-123/values/A1%3AV9'],
    'a clear' => [Method::POST, '/v4/spreadsheets/sheet-123/values/A1%3AV9:clear'],
    'a clear by PUT' => [Method::PUT, '/v4/spreadsheets/sheet-123/values/A1%3AV9:clear'],
    'a batch update' => [Method::POST, '/v4/spreadsheets/sheet-123:batchUpdate'],
    'a delete' => [Method::DELETE, '/v4/spreadsheets/sheet-123/values/A1%3AV9'],
    'a PUT elsewhere' => [Method::PUT, '/v4/spreadsheets/sheet-123/developerMetadata/x'],
]);
