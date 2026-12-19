import { describe, it, expect } from 'vitest';
import { AUDIT_ACTIONS, actionLabel, actionPhrase, byDay, dayHeading } from '../auditActions';

// Every action key the server writes (grep app/ for the audited Commands' action strings and constants). A new key
// added there belongs here and in the map.
const WRITTEN = [
        'accountability.set',
        'act_as.started',
        'act_as.stopped',
        'admin_billet.approved',
        'admin_billet.rejected',
        'airframe.set',
        'airframe_list.removed',
        'airframe_list.set',
        'attendance.auto_marked',
        'attendance.auto_unmarked',
        'attendance.marked',
        'auth.refused',
        'auth.signed_in',
        'auth.signed_out',
        'billet.assigned',
        'billet.conflict_acknowledged',
        'billet.conflict_unacknowledged',
        'billet.left_unplaced',
        'billet.name_confirmed',
        'billet.unassigned',
        'callsign.set',
        'changelog.created',
        'changelog.deleted',
        'changelog.deleted_all',
        'changelog.imported',
        'changelog.outdated_dismissed',
        'changelog.restored',
        'changelog.technical_setting_changed',
        'changelog.updated',
        'course.created',
        'demo_history.generated',
        'demo_history.purged',
        'fireteam.leader_set',
        'fireteam.leader_unset',
        'fireteam.member_assigned',
        'fireteam.member_unassigned',
        'fireteam.options_set',
        'fireteam.policy_set',
        'flight.seat_cleared',
        'flight.seat_set',
        'game.added',
        'game.deleted',
        'game.event_calendars_set',
        'game.event_tags_set',
        'game.reinstated',
        'game.retired',
        'game.updated',
        'game_identity.account_backfilled',
        'game_identity.account_linked',
        'game_identity.account_removed',
        'game_identity.auto_rejected',
        'game_identity.imported',
        'game_identity.linked',
        'game_identity.removed',
        'game_identity.updated',
        'game_player.dismissed',
        'game_player.restored',
        'game_server.updated',
        'guest.recorded',
        'guest.removed',
        'ics.auto_add_ended',
        'ics.auto_add_off',
        'ics.auto_add_on',
        'ics.bot_failed',
        'ics.bot_joined',
        'ics.bot_queued',
        'ics.bot_sent',
        'ics.kind_cleared',
        'ics.kind_set',
        'ics.marked_sent',
        'ics.unmarked',
        'kept_game_identity.removed',
        'org_structure.imported',
        'platoon_training_topic.cleared',
        'platoon_training_topic.set',
        'portal_role_grant.expired',
        'portal_role_grant.expiry_set',
        'portal_role_grant.granted',
        'portal_role_grant.renewed',
        'portal_role_grant.revoked',
        'practice.capture_requested',
        'practice.captured',
        'practice.confirmed',
        'practice_slot.cleared',
        'practice_slot.clock_change_confirmed',
        'practice_slot.set',
        'practice_week.changed',
        'presence_minimum.set',
        'report_edit.approved',
        'report_edit.denied',
        'report_edit.requested',
        'retention.purged',
        'roadmap.epic_created',
        'roadmap.epic_deleted',
        'roadmap.epic_updated',
        'roadmap.topic_created',
        'roadmap.topic_deleted',
        'roadmap.topic_moved',
        'roadmap.topic_updated',
        'rollcall.created',
        'rollcall.discord.makeup',
        'rollcall.discord.unsigned',
        'rollcall.post_undone',
        'rollcall.posted',
        'rollcall.week_counted',
        'rollcall.week_excused',
        'sign_in_title.confirmed',
        'sign_in_title.unconfirmed',
        'staff_practice.recorded',
        'staff_practice.removed',
        'staff_report.edited',
        'staff_report.sent',
        'template.company_active_set',
        'template.created',
        'template.pick_cleared',
        'template.picked',
        'template.switched_off',
        'template.switched_on',
        'template_version.activated',
        'template_version.authored',
        'training_plan.approved',
        'training_plan.returned',
        'training_plan.saved',
        'trooper.placed',
        'trooper_course.status_set',
        'tutorial.exited',
        'tutorial.restarted',
        'tutorial.started',
        'unit.acting_lead_assigned',
        'unit.acting_lead_removed',
        'unit.created',
        'unit.deactivated',
        'unit.deleted',
        'unit.game_set',
        'unit.guidon_saved',
        'unit.labelled',
        'unit.moved',
        'unit.oversight_cleared',
        'unit.oversight_set',
        'unit.patch_imported',
        'unit.patch_removed',
        'unit.patch_saved',
        'unit.reactivated',
        'unit.renamed',
        'unit.settings_carried',
        'unit_arms.set',
        'user.admin_granted',
        'user.admin_revoked',
        'view_as.started',
        'view_as.stopped',
        'weekly_report.draft_saved',
        'weekly_report.reopened',
        'weekly_report.resent',
        'weekly_report.sent',
        'weekly_report.training_subject_set',
];

describe('auditActions', () => {
    it('has a readable label for every action the server writes', () => {
        const missing = WRITTEN.filter((key) => !AUDIT_ACTIONS[key]);

        expect(missing).toEqual([]);
        for (const key of WRITTEN) expect(actionLabel(key)).not.toBe(key);
    });

    it('still reads the counseling entries written before counseling was removed (#1091)', () => {
        for (const key of ['counseling.appealed', 'counseling.corrected', 'counseling.deleted', 'counseling.filed', 'counseling.overturned']) {
            expect(actionLabel(key)).not.toBe(key);
        }
        expect(actionLabel('counseling.filed')).toBe('Filed a counseling record');
        expect(actionPhrase('counseling.overturned')).toBe('overturned a counseling record');
    });

    it('labels no key twice the same way, so the Action filter never lists two alike', () => {
        const labels = Object.values(AUDIT_ACTIONS);

        expect(new Set(labels).size).toBe(labels.length);
    });

    it('reads a known key as words, in a list and mid-sentence', () => {
        expect(actionLabel('portal_role_grant.revoked')).toBe('Revoked a staff grant');
        expect(actionPhrase('portal_role_grant.revoked')).toBe('revoked a staff grant');
        expect(actionLabel('unit.moved')).toBe('Moved a unit');
    });

    it('falls back to the raw key for an action it does not know', () => {
        expect(actionLabel('something.new')).toBe('something.new');
        expect(actionPhrase('something.new')).toBe('something.new');
        expect(actionLabel('constructor')).toBe('constructor');
        expect(actionPhrase('toString')).toBe('toString');
    });

    it('names a day with its weekday in the portal format, read in UTC', () => {
        expect(dayHeading('2026-12-07T23:59:00Z')).toBe('Mon 07DEC26');
        expect(dayHeading('2026-12-08T00:30:00+02:00')).toBe('Mon 07DEC26');
    });

    it('groups rows by UTC day in the order given', () => {
        const rows = [{ at: '2026-12-07T19:42:00Z' }, { at: '2026-12-07T01:00:00Z' }, { at: '2026-12-06T22:40:00Z' }];

        expect(byDay(rows, (row) => row.at).map((group) => [group.label, group.rows.length])).toEqual([
            ['Mon 07DEC26', 2],
            ['Sun 06DEC26', 1],
        ]);
    });

    it('reads only its own keys, so a query value like constructor stays as typed (Story 10.22 review findings)', () => {
        expect(actionLabel('constructor')).toBe('constructor');
        expect(actionPhrase('__proto__')).toBe('__proto__');
    });
});
