<?php

use Illuminate\Support\Facades\DB;

// Classes print apart from the events since 14DEC26 (`{{classes}}`). The migration adds them after `{{events}}` on every
// roll call template that prints the events, so no post loses its classes.

function classesMigration(): object
{
    return require database_path('migrations/2026_12_14_000050_add_classes_beside_events_on_templates.php');
}

function regimentRollcallTemplate(string $body): int
{
    $template = DB::table('templates')->whereNull('company_id')->whereNull('section_id')->where('artifact_type', 'rollcall_bbcode')->sole();
    DB::table('template_versions')->where('id', $template->active_version_id)->update(['body' => $body]);

    return $template->id;
}

function activeBody(int $templateId): object
{
    return DB::table('template_versions')->where('id', DB::table('templates')->where('id', $templateId)->value('active_version_id'))->sole();
}

it('adds the classes under their own heading after the events, as a new version, and rolls back', function () {
    $template = regimentRollcallTemplate("[b]Roll call[/b]\n\n[b]Events this week[/b]\n{{events}}\n\nSigned: {{signed}}");

    classesMigration()->up();

    expect(activeBody($template))->toMatchObject([
        'version' => 2,
        'created_by' => null,
        'body' => "[b]Roll call[/b]\n\n[b]Events this week[/b]\n{{events}}\n\n[b]Classes this week[/b]\n{{classes}}\n\nSigned: {{signed}}",
    ]);

    classesMigration()->down();

    expect(activeBody($template))->toMatchObject(['version' => 1, 'body' => "[b]Roll call[/b]\n\n[b]Events this week[/b]\n{{events}}\n\nSigned: {{signed}}"])
        ->and(DB::table('template_versions')->where('template_id', $template)->count())->toBe(1);
});

it('copies a line that names the events itself, in its case and with its filter, and keeps Windows line ends', function () {
    expect(classesMigration()::withClasses("EVENTS: {{events|upper}}\r\nend"))->toBe("EVENTS: {{events|upper}}\r\n\r\nCLASSES: {{classes|upper}}\r\nend")
        ->and(classesMigration()::withClasses('{{events}}{{^events}}No events.{{/events}}'))->toBe("{{events}}{{^events}}No events.{{/events}}\n\nClasses this week\n{{classes}}{{^classes}}No classes.{{/classes}}");
});

it('leaves alone a template with no events value, only an events loop, or classes already', function (string $body) {
    $template = regimentRollcallTemplate($body);

    classesMigration()->up();

    expect(activeBody($template))->toMatchObject(['version' => 1, 'body' => $body]);
})->with([
    'no events' => ['{{#troopers}}{{name}}{{/troopers}}'],
    'a loop only' => ['[list]{{#events}}[*]{{event_name}}{{/events}}[/list]'],
    'classes already' => ["{{events}}\n{{classes}}"],
]);
