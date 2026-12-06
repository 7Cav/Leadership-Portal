<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The roadmap's starting board, so it opens with what is already known: the open GitHub issues (in Topics, planned
     * but not given a month), the fixes from the C/ACD test feedback (in progress this month) and what shipped last
     * month. Written once; from here on the Admins keep it on the page. Skipped when the board already has anything.
     */
    public function up(): void
    {
        if (DB::table('roadmap_items')->exists() || DB::table('roadmap_epics')->exists()) {
            return;
        }

        $now = now();
        $epics = [];
        foreach ([
            'access' => ['Epic 2: Access and foundation', null, null],
            'rollcall' => ['Epic 4: Weekly roll call and attendance', null, null],
            'reports' => ['Epic 6: Weekly reports and command roll-up', null, null],
            'records' => ['Epic 7: Trooper records and training readiness', null, null],
            'docs' => ['Epic 8: Documentation and onboarding', null, 407],
            'discord' => ['Epic 9: Discord bot integration', null, 777],
            'feedback' => ['C/ACD test feedback', '2026-12', null],
        ] as $key => [$title, $starts, $issue]) {
            $epics[$key] = DB::table('roadmap_epics')->insertGetId([
                'title' => $title,
                'starts_month' => $starts,
                'issue_number' => $issue,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // [title, epic, issue, details] per column, top to bottom.
        $columns = [
            [null, 'idea', [
                ['A quieter layout with fewer and calmer banners', 'feedback', null, 'Leaders in the C/ACD test found the pages crowded and the warnings loud. To be discussed before it is planned.'],
                ['Decide on counseling (DCS and LOR) in the portal', null, 565, 'Switched off for now. If it comes back, it follows the SOP and syncs to Google Drive rather than replacing either.'],
            ]],
            [null, 'planned', [
                ['A page listing what the portal keeps and who can see it, linked from the sign-in screen', 'feedback', null, null],
                ['Template guide: blocks, and which template a section uses', 'feedback', null, null],
                ['A short video walkthrough of a leader\'s week', 'feedback', null, 'Three to five minutes, linked from Getting started: roll call, post, marks, send the report. Recorded once the layout settles.'],
                ['Open the unit switcher on the unit on screen', 'access', 792, null],
                ['Stop the page jumping down when Find trooper closes', 'access', 785, null],
                ['Tie calendar events to a game by its forum calendar', 'rollcall', 788, null],
                ['A {{patch}} template code for the section\'s unit patch', 'rollcall', 757, null],
                ['Check hand-marked makeups against the section\'s accountability options', 'rollcall', 661, null],
                ['Offer the week\'s FTXs and events on the staff report', 'reports', 553, null],
                ['Send submitted reports to the Master report Google Sheet', 'reports', 185, null],
                ['Send each new trooper their ICS from a standard template', 'records', 537, null],
                ['Game connections panel on the trooper profile', 'records', 175, null],
                ['Suggest likely troopers for an unlinked player', 'records', 177, null],
                ['Read Squad server presence by EOS ID', 'records', 178, null],
                ['Read DCS server presence', 'records', 155, null],
                ['Compile the list of courses across every AO in Cav history', 'records', 136, null],
                ['Open the docs to the whole regiment after testing', 'docs', 419, null],
                ['Ping a trooper on Discord from the portal', 'discord', 778, null],
                ['Remind platoon leaders on Discord to confirm practice slots when clocks change', 'discord', 779, null],
                ['Remind on Discord before roll call signatures close and before the weekly report is due', 'discord', 780, null],
                ['Send portal notifications to Discord too', 'discord', 781, null],
                ['One leave source for the portal and cavbot2', 'discord', 782, null],
            ]],
            ['2026-11', 'done', [
                ['Sign troopers from their replies in the roll call thread', 'rollcall', 752, null],
                ['List the week\'s events for the section\'s game on the roll call', 'rollcall', 751, null],
                ['Ask platoon leaders to keep or move practice slots when clocks change', 'records', 773, null],
                ['Show HQ staff accountability on the roster from their staff reports', 'reports', 729, null],
                ['Bookmark pages in the sidebar', 'access', 731, null],
                ['Make alerts solid and bright by urgency', 'access', 775, null],
            ]],
            ['2026-12', 'in_progress', [
                ['Create and post next week\'s roll call before the week starts', 'feedback', null, 'For sections that practise early in the week, so troopers get days to sign instead of one.'],
                ['Count game identity coverage by each trooper\'s unit game only', 'feedback', null, 'Only the game a trooper\'s unit plays is needed. Other games are optional and say so.'],
                ['{{nickname}} and per-trooper {{milpac_url}} template codes', 'feedback', null, null],
                ['Say on Roll call that the regiment default template is only a starting point, with a link to make your own', 'feedback', null, null],
                ['Wrap long words and links in typed text instead of running off the page', 'feedback', null, null],
                ['Preview a forum [XTABLE] pasted into a roll call template as a table', 'feedback', null, null],
                ['Switch DCS and LOR counseling off unless it is turned on', 'feedback', null, null],
                ['This week\'s calendar events on Home, one box per game', 'feedback', null, null],
                ['Show the missing game identity warning only for games whose server is read', 'feedback', null, null],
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
