<?php

use App\Rollcall\TemplateSyntax;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `{{events}}` printed the week's classes with its operations and FTXs. Classes now print apart, with `{{classes}}`
 * (14DEC26), so a roll call template that prints `{{events}}` would lose them. This publishes a new active version of
 * each such template with the classes beside the events: after the line that prints `{{events}}`, a blank line, a copy
 * of the heading above it when it names events ("Events this week" becomes "Classes this week"), and a copy of that line
 * printing `{{classes}}`. A template with no `{{events}}` value (none, or only a `{{#events}}` loop) or that names
 * classes already is left alone, and so is any body the change would not leave valid.
 */
return new class extends Migration
{
    /** `{{events}}` printed as a value, with or without a filter, not a `{{#events}}` or `{{^events}}` section. */
    private const EVENTS_VALUE = '/\{\{\s*events\s*(?:\|\s*[a-z]+\s*)?\}\}/';

    public function up(): void
    {
        DB::transaction(function () {
            foreach ($this->activeTemplates() as $template) {
                $body = self::withClasses((string) $template->body);

                if ($body === null) {
                    continue;
                }

                $now = now();
                $latest = (int) DB::table('template_versions')->where('template_id', $template->id)->max('version');
                $versionId = DB::table('template_versions')->insertGetId([
                    'template_id' => $template->id,
                    'company_id' => $template->company_id,
                    'section_id' => $template->section_id,
                    'artifact_type' => $template->artifact_type,
                    'version' => $latest + 1,
                    'body' => $body,
                    'created_by' => null,
                    'created_at' => $now,
                ]);

                DB::table('templates')->where('id', $template->id)->update(['active_version_id' => $versionId, 'updated_at' => $now]);
            }
        });
    }

    /** Puts each template back on the version before, for those still on the version this migration added. */
    public function down(): void
    {
        DB::transaction(function () {
            foreach ($this->activeTemplates() as $template) {
                if ($template->created_by !== null) {
                    continue;
                }

                $previous = DB::table('template_versions')->where('template_id', $template->id)->where('version', (int) $template->version - 1)->first(['id', 'body']);

                if ($previous === null || self::withClasses((string) $previous->body) !== (string) $template->body) {
                    continue;
                }

                DB::table('templates')->where('id', $template->id)->update(['active_version_id' => $previous->id]);

                // A report sent on the new version keeps it: the version it froze is history.
                if (! DB::table('weekly_reports')->where('template_version_id', $template->version_id)->exists()) {
                    DB::table('template_versions')->where('id', $template->version_id)->delete();
                }
            }
        });
    }

    /**
     * `$body` with the classes printed after the events, or null when it has no `{{events}}` value, names classes
     * already, or would not be a valid template after.
     */
    public static function withClasses(string $body): ?string
    {
        if (preg_match('/\{\{\s*[#^\/]?\s*classes\b/', $body) === 1) {
            return null;
        }

        $lines = explode("\n", $body);
        $at = null;
        foreach ($lines as $i => $line) {
            if (preg_match(self::EVENTS_VALUE, $line) === 1) {
                $at = $i;
                break;
            }
        }

        if ($at === null) {
            return null;
        }

        // The heading: the nearest line above with words on it, when it names the events and prints nothing itself.
        $heading = null;
        for ($i = $at - 1; $i >= 0; $i--) {
            if (trim($lines[$i]) === '') {
                continue;
            }
            if (preg_match('/\bevents?\b/i', $lines[$i]) === 1 && ! str_contains($lines[$i], '{{')) {
                $heading = $lines[$i];
            }
            break;
        }

        $eol = str_ends_with($lines[$at], "\r") ? "\r" : '';
        $line = self::asClasses($lines[$at]);
        $added = [$eol];
        if ($heading !== null) {
            $added[] = self::asClasses($heading);
        } elseif (preg_match('/\bevents?\b/i', (string) preg_replace('/\{\{[^}]*\}\}/', '', (string) preg_split(self::EVENTS_VALUE, $lines[$at], 2)[0])) !== 1) {
            // Nothing above or before the events names them, so the classes get a heading of their own.
            $added[] = 'Classes this week'.$eol;
        }
        $added[] = $line;

        array_splice($lines, $at + 1, 0, $added);
        $result = implode("\n", $lines);

        return TemplateSyntax::check($result) === null ? $result : null;
    }

    /** A line with its events named as classes, the codes included, in the same case. */
    private static function asClasses(string $line): string
    {
        return (string) preg_replace_callback('/\b(events|event)\b/i', function (array $m) {
            $word = strtolower($m[1]) === 'events' ? 'classes' : 'class';

            return match (true) {
                $m[1] === strtoupper($m[1]) => strtoupper($word),
                ctype_upper($m[1][0]) => ucfirst($word),
                default => $word,
            };
        }, $line);
    }

    /**
     * Every roll call template, with its active version.
     *
     * @return list<object>
     */
    private function activeTemplates(): array
    {
        return DB::table('templates')
            ->join('template_versions', 'template_versions.id', '=', 'templates.active_version_id')
            ->where('templates.artifact_type', 'rollcall_bbcode')
            ->select('templates.id', 'templates.company_id', 'templates.section_id', 'templates.artifact_type', 'template_versions.id as version_id', 'template_versions.version', 'template_versions.body', 'template_versions.created_by')
            ->get()
            ->all();
    }
};
