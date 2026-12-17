<?php

use App\Rollcall\TemplateSyntax;

// Story 3.10: the grammar an Admin's rollcall template must follow. The cases live in tests/Fixtures/bbcode-templates.json
// and the browser renderer (resources/js/lib/bbcode.js) is tested against the same file, so the two accept and refuse
// the same templates with the same messages.

function bbcodeCases(): array
{
    return json_decode(file_get_contents(__DIR__.'/../../Fixtures/bbcode-templates.json'), true, flags: JSON_THROW_ON_ERROR);
}

it('accepts every well-formed template in the shared cases', function () {
    foreach (bbcodeCases()['valid'] as $case) {
        expect(TemplateSyntax::check($case['template']))->toBeNull("accepted: {$case['name']}");
    }
});

it('refuses every malformed template in the shared cases, saying what is wrong', function () {
    foreach (bbcodeCases()['invalid'] as $case) {
        $error = TemplateSyntax::check($case['template']);

        expect($error)->not->toBeNull("refused: {$case['name']}")
            ->and(str_contains($error, $case['error']))->toBeTrue("message for: {$case['name']} was: {$error}")
            // Word for word: the template editor shows the browser's message before a save, so it must be this one.
            ->and($error)->toBe($case['message'], "full message for: {$case['name']}");
    }
});

it('has a case for every name it lets a template use, so the lists cannot drift from the tests', function () {
    $valid = implode("\n", array_column(bbcodeCases()['valid'], 'template'));

    foreach ([...TemplateSyntax::TOP_STRINGS, ...TemplateSyntax::TOP_FLAGS, ...TemplateSyntax::ROW_STRINGS, ...TemplateSyntax::ROW_FLAGS, ...TemplateSyntax::EVENT_STRINGS] as $name) {
        expect($valid)->toContain($name);
    }
});

it('ships a starter template that follows its own grammar and uses every status', function () {
    expect(TemplateSyntax::check(TemplateSyntax::STARTER))->toBeNull();

    foreach (['sp_present', 'sp_missed', 'sp_excused', 'sp_makeup', 'sp_loa', 'sp_unmarked', 'rc_yes', 'rc_no', 'rc_makeup_requested', 'rc_excused', 'rc_unsigned'] as $flag) {
        expect(TemplateSyntax::STARTER)->toContain("{{#{$flag}}}");
    }

    // Attached merged into Make-up complete (2026-10-30): the starter no longer prints it.
    expect(TemplateSyntax::STARTER)->toContain('{{^troopers}}')
        ->and(TemplateSyntax::STARTER)->not->toContain('sp_attached');
});

it('ships the same starter the browser tests render and edit, word for word', function () {
    // The browser's tests keep a copy (resources/js/lib/__tests__/templateStarter.js) to render and to open in the
    // template editor; this holds it to the starter the server ships, so the two cannot drift.
    $copy = file_get_contents(__DIR__.'/../../../resources/js/lib/__tests__/templateStarter.js');

    expect($copy)->toContain('export const STARTER = `'.TemplateSyntax::STARTER.'`;');
});

it('still accepts a template saved with the retired sp_attached flag, so it keeps rendering', function () {
    expect(TemplateSyntax::check('{{#troopers}}{{#sp_attached}}ATT{{/sp_attached}}{{/troopers}}'))->toBeNull();
});

it('starts each trooper with their rank insignia, only when Cav has one, so a missing icon prints no empty [IMG]', function () {
    expect(TemplateSyntax::STARTER)->toContain('[td]{{#rank_icon}}[img width="{{rank_icon_width}}" height="auto"]{{rank_icon}}[/img] {{/rank_icon}}{{rank}} {{name}}[/td]');
});

it('adds a Role column to the starter only when the section shows fireteam leaders', function () {
    expect(TemplateSyntax::STARTER)->toContain('[th]Name[/th]{{#fireteams_shown}}[th]Role[/th]{{/fireteams_shown}}[th]Signed RC[/th]')
        ->and(TemplateSyntax::STARTER)->toContain('{{name}}[/td]{{#fireteams_shown}}[td]{{role}}[/td]{{/fireteams_shown}}[td]');
});

it('accepts the fireteams flag as a section anywhere, never printed', function () {
    expect(TemplateSyntax::check('{{#fireteams_shown}}x{{/fireteams_shown}}{{^fireteams_shown}}y{{/fireteams_shown}}'))->toBeNull()
        ->and(TemplateSyntax::check('{{#troopers}}{{#fireteams_shown}}{{role}}{{/fireteams_shown}}{{/troopers}}'))->toBeNull()
        ->and(TemplateSyntax::check('{{fireteams_shown}}'))->toContain('is a yes-or-no value');
});

it('accepts the rank icon width only inside the trooper list', function () {
    expect(TemplateSyntax::check('{{#troopers}}[IMG width="{{rank_icon_width}}" height="auto"]{{rank_icon}}[/IMG]{{/troopers}}'))->toBeNull()
        ->and(TemplateSyntax::check('{{#troopers}}{{#rank_icon_width}}x{{/rank_icon_width}}{{/troopers}}'))->toBeNull()
        ->and(TemplateSyntax::check('[IMG width="{{rank_icon_width}}"]x[/IMG]'))->toContain('can only be used inside {{#troopers}}');
});

it('accepts the rank icon only inside the trooper list', function () {
    expect(TemplateSyntax::check('{{#troopers}}[IMG]{{rank_icon}}[/IMG]{{/troopers}}'))->toBeNull()
        ->and(TemplateSyntax::check('[IMG]{{rank_icon}}[/IMG]'))->toContain('can only be used inside {{#troopers}}');
});

it('knows exactly three lists, the troopers and the events and classes of the week, and two filters', function () {
    expect(TemplateSyntax::LISTS)->toBe(['troopers', 'events', 'classes', 'events_and_classes'])->and(TemplateSyntax::FILTERS)->toBe(['upper', 'lower']);
});

it('prints the events of the week as a value, and repeats for each one as a list, its values only inside it (#751)', function () {
    expect(TemplateSyntax::check('{{events}}'))->toBeNull()
        ->and(TemplateSyntax::check('{{#events}}{{event_start}} {{event_name}}{{/events}}{{^events}}None{{/events}}'))->toBeNull()
        ->and(TemplateSyntax::check('{{event_name}}'))->toBe('"event_name" can only be used inside {{#events}}.')
        ->and(TemplateSyntax::check('{{#events}}{{name}}{{/events}}'))->toBe('"name" can only be used inside {{#troopers}}.')
        ->and(TemplateSyntax::check('{{#events}}{{#troopers}}x{{/troopers}}{{/events}}'))->toBe('"{{#troopers}}" cannot go inside "{{#events}}".');
});

it('keeps the starter template as it was, without the events', function () {
    expect(TemplateSyntax::STARTER)->not->toContain('events');
});

it('checks a very long run of spaces inside a tag quickly, and never reads a failed match as valid', function () {
    $started = microtime(true);
    $error = TemplateSyntax::check('{{'.str_repeat(' ', 19000).'!');

    expect($error)->not->toBeNull()->and(microtime(true) - $started)->toBeLessThan(0.5);
    expect(TemplateSyntax::check('{{'.str_repeat(' ', 19000).'#troopers}}x'))->toContain('is never closed');
});

it('cannot be made to run code: nothing but its fixed names is accepted', function (string $attack) {
    expect(TemplateSyntax::check($attack))->not->toBeNull();
})->with([
    'php' => ['{{ system("ls") }}'],
    'a function call' => ['{{unit()}}'],
    'an attribute' => ['{{troopers.0.name}}'],
    'a script-style tag' => ['{{#troopers}}{{name}}{{/troopers}}{{ exec }}'],
    'a nested open' => ['{{#troopers}}{{#troopers}}{{/troopers}}{{/troopers}}'],
]);
