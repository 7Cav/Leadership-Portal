<?php

use App\Http\Controllers\SecurityReportController;
use App\Models\Trooper;
use App\Models\TrooperStatus;
use Illuminate\Support\Carbon;

// The static security.txt and `/security/report`, its link to a prefilled 7cav.us direct message to the maintainers
// and whoever holds S6 1IC and S6 2IC now.

beforeEach(function () {
    config(['portal.security' => ['contacts' => ['Grayson.J', 'Laui.M'], 'contact_billets' => ['S6 1IC', 'S6 2IC']]]);
});

function reportQuery($response): array
{
    $location = $response->headers->get('Location');
    expect($location)->toStartWith('https://7cav.us/direct-messages/add?');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    return $query;
}

it('opens the forum message with the title and template to the fixed contacts and the serving S6 1IC and 2IC', function () {
    Trooper::factory()->create(['cav_id' => 701, 'username' => 'Corbin.R', 'billet' => 'S6 1IC', 'status' => TrooperStatus::Combat]);
    Trooper::factory()->create(['cav_id' => 702, 'username' => 'Markel.Z', 'billet' => ' s6 2ic ', 'status' => TrooperStatus::Combat]);
    Trooper::factory()->create(['cav_id' => 703, 'username' => 'Laui.M', 'billet' => 'S6 2IC', 'status' => TrooperStatus::Combat]);
    Trooper::factory()->create(['cav_id' => 704, 'username' => 'Gone.X', 'billet' => 'S6 1IC', 'status' => TrooperStatus::Inactive]);
    Trooper::factory()->create(['cav_id' => 705, 'username' => 'Other.Y', 'billet' => 'Regimental Technical Aide', 'status' => TrooperStatus::Combat]);

    $query = reportQuery($this->get('/security/report')->assertRedirect());

    expect($query['to'])->toBe('Grayson.J,Laui.M,Corbin.R,Markel.Z')
        ->and($query['title'])->toBe(SecurityReportController::TITLE)
        ->and($query['message'])->toBe(SecurityReportController::TEMPLATE);
});

it('goes to the fixed contacts alone while the S6 billets are empty', function () {
    expect(reportQuery($this->get('/security/report'))['to'])->toBe('Grayson.J,Laui.M');
});

it('ships a security.txt that has a contact and has not expired', function () {
    $text = (string) file_get_contents(public_path('.well-known/security.txt'));

    expect($text)->toMatch('/^Contact: https:\/\/\S+$/m');
    expect(preg_match('/^Expires: (\S+)$/m', $text, $match))->toBe(1);
    expect(Carbon::parse($match[1])->isFuture())->toBeTrue('security.txt has expired: set a new Expires date, less than a year ahead.');
});
