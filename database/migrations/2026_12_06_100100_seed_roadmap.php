<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The roadmap's starting board, so it opens with what is already known, as big features rather than single issues:
     * the work planned but not given a month (in Topics), the C/ACD test feedback (development finished this month) and
     * what went live last month. Written once; from here on the Admins keep it on the page. Skipped when the board
     * already has anything.
     */
    public function up(): void
    {
        if (DB::table('roadmap_items')->exists() || DB::table('roadmap_epics')->exists()) {
            return;
        }

        $now = now();
        $epics = [];
        foreach ([
            'feedback' => ['Leader feedback from the C/ACD test', '2026-12', null, 'What the C/ACD leaders asked for: roll calls that fit how sections work, fewer IDs to link, and clear answers about the data the portal keeps.'],
            'discord' => ['Discord bot integration', null, 777, 'The portal and cavbot2 working together: reminders, pings and notifications on Discord.'],
            'calm' => ['A calmer, simpler portal', null, null, 'Fewer and quieter banners, less on each page, and shorter ways to learn it.'],
            'attendance' => ['Attendance from more game servers', null, null, 'Read who played from more servers, so fewer marks are typed by hand.'],
            'loa' => ['One leave source', null, null, 'One place for leave that the portal, the forum and cavbot2 all read.'],
            's2' => ['S2 addition', null, null, null],
        ] as $key => [$title, $starts, $issue, $details]) {
            $epics[$key] = DB::table('roadmap_epics')->insertGetId([
                'title' => $title,
                'details' => $details,
                'starts_month' => $starts,
                'issue_number' => $issue,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // [title, epic, issue, details] per column, top to bottom.
        $columns = [
            [null, 'planned', [
                ['A page on what the portal keeps and who can see it', 'feedback', null, 'Linked from the sign-in screen.'],
                ['Reminders and pings on Discord', 'discord', null, 'Before roll call signatures close, before the weekly report is due, and when clocks change.'],
                ['Portal notifications on Discord', 'discord', 781, null],
                ['Squad attendance from the server', 'attendance', 178, null],
                ['DCS attendance from the server', 'attendance', 155, null],
                ['One leave list for the portal, the forum and cavbot2', 'loa', 782, null],
                ['Open the docs to the whole regiment', 'calm', 419, null],
                ['A short video walkthrough of a leader\'s week', 'calm', null, null],
                ['Send reports to the Master report sheet', null, 185, null],
            ]],
            [null, 'idea', [
                ['A quieter layout with fewer banners', 'calm', null, 'Leaders in the C/ACD test found the pages crowded and the warnings loud.'],
                ['Counseling (DCS and LOR) in the portal', null, 565, 'Switched off for now. If it comes back, it follows the SOP and syncs to Google Drive.'],
            ]],
            ['2026-11', 'live', [
                ['Sign troopers from their roll call replies', null, null, null],
                ['Staff accountability from staff reports', null, null, null],
                ['Bookmarks in the sidebar', null, null, null],
            ]],
            ['2026-12', 'finished', [
                ['Post next week\'s roll call early', 'feedback', null, 'For sections that practise early in the week, so troopers get days to sign instead of one.'],
                ['Only the unit\'s game ID is required', 'feedback', null, 'Other games are optional and say so.'],
                ['Richer roll call templates', 'feedback', null, 'Nickname and milpac link codes, forum tables in the preview, and a clear way to start a section\'s own template.'],
                ['This week\'s events on Home', 'feedback', null, null],
            ]],
        ];

        $positions = [];
        foreach ($columns as [$month, $status, $items]) {
            foreach ($items as [$title, $epic, $issue, $details]) {
                $column = $month ?? 'topics';
                $positions[$column] = ($positions[$column] ?? -1) + 1;
                DB::table('roadmap_items')->insert([
                    'title' => $title,
                    'details' => $details,
                    'month' => $month,
                    'position' => $positions[$column],
                    'status' => $status,
                    'epic_id' => $epic === null ? null : $epics[$epic],
                    'issue_number' => $issue,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('roadmap_items')->delete();
        DB::table('roadmap_epics')->delete();
    }
};
