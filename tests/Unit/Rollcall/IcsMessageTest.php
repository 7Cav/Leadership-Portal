<?php

use App\Models\Trooper;
use App\Models\Unit;
use App\Rollcall\IcsMessage;

// The ICS message's section codes: the practice slot, the chain of command and the patch. Pure: no app or DB is booted.

it('takes the practice slot, chain of command and patch codes, so the regiment default can be saved', function () {
    expect(IcsMessage::problem("{{patch}}\nHello {{display_name}}, practice is {{sptime}}.\n{{coc}}\n{{sender}}"))->toBeNull()
        ->and(array_keys(IcsMessage::CODES))->toContain('sptime', 'coc', 'patch');
});

it('prints the practice slot as a weekday and Zulu time, and nothing without one', function (?array $slot, string $printed) {
    expect(IcsMessage::practiceTime($slot))->toBe($printed);
})->with([
    'thursday 0200Z' => [[4, 120], 'Thursdays 0200Z'],
    'sunday 1830Z' => [[0, 1110], 'Sundays 1830Z'],
    'none set' => [null, ''],
]);

it('prints the chain of command as the roll call does, vacant and acting included', function () {
    $chain = [
        ['role' => 'Section Leader', 'holders' => [['rank' => 'Sergeant', 'name' => 'Jay.JH', 'url' => 'https://7cav.us/rosters/profile?uniqueid=1']], 'acting' => false],
        ['role' => 'Platoon Sergeant', 'holders' => [], 'acting' => false],
        ['role' => 'Platoon Leader', 'holders' => [['rank' => 'First Lieutenant', 'name' => '[b]Odd.N', 'url' => 'not a link']], 'acting' => true],
    ];

    expect(IcsMessage::chainText($chain))->toBe(
        "Section Leader: [url=https://7cav.us/rosters/profile?uniqueid=1]Sergeant Jay.JH[/url]\n"
        ."Platoon Sergeant: Vacant\n"
        ."Platoon Leader: First Lieutenant [\u{200B}b\u{FF3D}Odd.N (acting)"
    );
});

it('prints the chain of command grouped by level under a bold heading each, for {{coc_levels}} (17DEC26)', function () {
    $chain = [
        ['role' => 'Assistant Section Leader', 'holders' => [], 'acting' => false, 'level' => 'section'],
        ['role' => 'Section Leader', 'holders' => [['rank' => 'Sergeant', 'name' => 'Jay.JH', 'url' => 'https://7cav.us/rosters/profile?uniqueid=1']], 'acting' => false, 'level' => 'section'],
        ['role' => 'Platoon Leader', 'holders' => [], 'acting' => false, 'level' => 'platoon'],
        ['role' => 'Battalion Commanding Officer', 'holders' => [], 'acting' => false, 'level' => 'battalion'],
    ];

    expect(IcsMessage::chainLevelsText($chain))->toBe(
        "[b]Section Leadership:[/b]\n"
        ."Assistant Section Leader: Vacant\n"
        ."Section Leader: [url=https://7cav.us/rosters/profile?uniqueid=1]Sergeant Jay.JH[/url]\n"
        ."[b]Platoon Leadership:[/b]\n"
        ."Platoon Leader: Vacant\n"
        ."[b]Battalion Leadership:[/b]\n"
        .'Battalion Commanding Officer: Vacant'
    )
        ->and(IcsMessage::problem('{{coc_levels}}'))->toBeNull()
        ->and(IcsMessage::sectionValues(null, $chain, null)['coc_levels'])->toBe(IcsMessage::chainLevelsText($chain))
        ->and(IcsMessage::chainLevelsText([]))->toBe('');
});

it('prints the patch as an image only for an address the post may carry', function () {
    expect(IcsMessage::sectionValues(null, [], 'https://portal.example/patches/12.png')['patch'])->toBe('[img]https://portal.example/patches/12.png[/img]')
        ->and(IcsMessage::sectionValues(null, [], null)['patch'])->toBe('')
        ->and(IcsMessage::sectionValues(null, [], 'https://x/a.png[/img][url=x]')['patch'])->toBe('');
});

it('fills the section codes for every trooper, and an empty value where the section has none', function () {
    $trooper = (new Trooper)->forceFill(['username' => 'Reyes.M', 'rank' => 'Private', 'rank_short' => 'PVT']);
    $section = (new Unit)->forceFill(['name' => '1st Section', 'callsign' => '1/1/A/1-7']);
    $values = IcsMessage::sectionValues([4, 120], [], 'https://portal.example/patches/12.png');

    expect(IcsMessage::render("{{patch}}\n{{display_name}}: {{sptime}}", $trooper, $section, null, 'SGT Vasquez.R', null, $values))
        ->toBe("[img]https://portal.example/patches/12.png[/img]\nPVT Reyes.M: Thursdays 0200Z")
        ->and(IcsMessage::render('{{patch}}{{sptime}}{{coc}}.', $trooper, $section, null, 'SGT Vasquez.R'))->toBe('.');
});
