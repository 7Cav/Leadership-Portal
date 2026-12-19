// Story 10.22: what each audit action key reads as in words, from one map, for the audit log's entries, its Action
// filter and its details flyout. The keys are the ones the server writes (`AuditEnvelope` callers under app/Commands,
// the sign-in recorder, the roster sync and the act-as and view-as middleware). A label reads as the rest of a sentence
// after the person ("MAJ P. Lund revoked a staff grant"), so it starts with a capital only for a list or a title.
// A key not in the map shows as it is, so a new action is never hidden.
import { forumDate } from '@/lib/forumDate';

export const AUDIT_ACTIONS = {
    'accountability.set': 'Set a unit’s accountability options',
    'act_as.started': 'Started acting as someone',
    'act_as.stopped': 'Stopped acting as someone',
    'admin_billet.approved': 'Approved an Admin billet',
    'admin_billet.rejected': 'Rejected or revoked an Admin billet',
    'airframe.set': 'Set a trooper’s airframe or vehicle',
    'airframe_list.removed': 'Removed a unit’s approved airframes or vehicles',
    'airframe_list.set': 'Set a unit’s approved airframes or vehicles',
    'attendance.auto_marked': 'Marked attendance from the game server',
    'attendance.auto_unmarked': 'Took back marks from the game server',
    'attendance.marked': 'Marked attendance',
    'auth.refused': 'Was refused sign-in',
    'auth.signed_in': 'Signed in',
    'auth.signed_out': 'Signed out',
    'billet.assigned': 'Placed a billet',
    'billet.conflict_acknowledged': 'Acknowledged a billet conflict',
    'billet.conflict_unacknowledged': 'Undid a billet conflict acknowledgement',
    'billet.left_unplaced': 'Left a billet unplaced',
    'billet.name_confirmed': 'Confirmed a renamed billet',
    'billet.unassigned': 'Unplaced a billet',
    'callsign.set': 'Set a trooper’s aviator callsign',
    'changelog.created': 'Added a changelog entry',
    'changelog.deleted': 'Deleted a changelog entry',
    'changelog.deleted_all': 'Deleted every changelog entry',
    'changelog.imported': 'Imported changelog entries',
    'changelog.outdated_dismissed': 'Dismissed an outdated changelog notice',
    'changelog.restored': 'Restored a changelog entry',
    'changelog.technical_setting_changed': 'Changed who sees technical changelog entries',
    'changelog.updated': 'Edited a changelog entry',
    // Counseling is gone (#1091). Its keys stay so the entries written before still read as words.
    'counseling.appealed': 'Appealed a counseling record',
    'counseling.corrected': 'Corrected a counseling record',
    'counseling.deleted': 'Deleted a counseling record',
    'counseling.filed': 'Filed a counseling record',
    'counseling.overturned': 'Overturned a counseling record',
    'course.created': 'Added a course',
    'demo_history.generated': 'Generated demo history',
    'demo_history.purged': 'Purged demo history',
    'fireteam.leader_set': 'Made a fireteam leader',
    'fireteam.leader_unset': 'Took a fireteam leader off',
    'fireteam.member_assigned': 'Put a trooper in a fireteam',
    'fireteam.member_unassigned': 'Took a trooper out of a fireteam',
    'fireteam.options_set': 'Set a section’s fireteam display',
    'fireteam.policy_set': 'Set a company’s fireteam policy',
    'flight.seat_cleared': 'Took a trooper out of a flight',
    'flight.seat_set': 'Put a trooper in a flight seat',
    'game.added': 'Added a game',
    'game.deleted': 'Deleted a game',
    'game.event_calendars_set': 'Set a game’s event calendars',
    'game.event_tags_set': 'Set a game’s event tags',
    'game.reinstated': 'Reinstated a game',
    'game.retired': 'Retired a game',
    'game.updated': 'Changed a game',
    'game_identity.account_backfilled': 'Backfilled shared game accounts',
    'game_identity.account_linked': 'Linked a shared game account',
    'game_identity.account_removed': 'Removed a shared game account',
    'game_identity.imported': 'Imported game identities',
    'game_identity.linked': 'Linked a game identity',
    'game_identity.removed': 'Removed a game identity',
    'game_identity.auto_rejected': 'Undid an automatic game identity link',
    'game_identity.updated': 'Changed a game identity',
    'game_player.dismissed': 'Dismissed an unmatched player',
    'game_player.restored': 'Restored a dismissed player',
    'game_server.updated': 'Changed a game server',
    'guest.recorded': 'Added a guest to a practice',
    'guest.removed': 'Removed a guest from a practice',
    'ics.auto_add_ended': 'Always add me ended (no longer in the billet)',
    'ics.auto_add_off': 'Turned off Always add me to ICS PMs',
    'ics.auto_add_on': 'Turned on Always add me to ICS PMs',
    'ics.bot_failed': 'An ICS PM could not be sent',
    'ics.bot_joined': 'Joined an ICS PM',
    'ics.bot_queued': 'Sent an ICS PM from the portal',
    'ics.bot_sent': 'An ICS PM went out',
    'ics.kind_cleared': 'Cleared an ICS kind',
    'ics.kind_set': 'Set an ICS kind',
    'ics.marked_sent': 'Marked an ICS sent',
    'ics.unmarked': 'Unmarked an ICS as sent',
    'kept_game_identity.removed': 'Removed a kept game identity',
    'org_structure.imported': 'Imported the org structure',
    'platoon_training_topic.cleared': 'Cleared a platoon’s training topic',
    'platoon_training_topic.set': 'Set a platoon’s training topic',
    'portal_role_grant.expired': 'Let a staff grant expire',
    'portal_role_grant.expiry_set': 'Changed a staff grant’s end date',
    'portal_role_grant.granted': 'Gave a staff grant',
    'portal_role_grant.renewed': 'Renewed a staff grant',
    'portal_role_grant.revoked': 'Revoked a staff grant',
    'practice.capture_requested': 'Asked for a practice capture again',
    'practice.captured': 'Captured a practice from the game server',
    'practice.confirmed': 'Confirmed a practice',
    'practice_slot.cleared': 'Cleared a section’s practice slot',
    'practice_slot.clock_change_confirmed': 'Confirmed a practice slot through a clock change',
    'practice_slot.set': 'Set a section’s practice slot',
    'practice_week.changed': 'Changed a practice for one week',
    'presence_minimum.set': 'Set a battalion’s presence minimum',
    'report_edit.approved': 'Approved a report edit',
    'report_edit.denied': 'Denied a report edit',
    'report_edit.requested': 'Asked to edit a sent report',
    'retention.purged': 'Removed departed troopers’ data past its retention period',
    'roadmap.epic_created': 'Added a roadmap epic',
    'roadmap.epic_deleted': 'Deleted a roadmap epic',
    'roadmap.epic_updated': 'Changed a roadmap epic',
    'roadmap.topic_created': 'Added a roadmap topic',
    'roadmap.topic_deleted': 'Deleted a roadmap topic',
    'roadmap.topic_moved': 'Moved a roadmap topic',
    'roadmap.topic_updated': 'Changed a roadmap topic',
    'rollcall.created': 'Created a roll call',
    'rollcall.discord.makeup': 'Messaged the troopers owing a make-up on Discord',
    'rollcall.discord.unsigned': 'Messaged the unsigned on Discord',
    'rollcall.post_undone': 'Undid a roll call post',
    'rollcall.posted': 'Posted a roll call',
    'rollcall.week_counted': 'Counted an automatically excused week',
    'rollcall.week_excused': 'Excused a counted week again',
    'sign_in_title.confirmed': 'Confirmed nobody holds a sign-in title',
    'sign_in_title.unconfirmed': 'Took back that nobody holds a sign-in title',
    'staff_practice.recorded': 'Recorded a staff practice',
    'staff_practice.removed': 'Removed a staff practice',
    'staff_report.edited': 'Edited a staff report',
    'staff_report.sent': 'Sent a staff report',
    'template.company_active_set': 'Set a company’s active template',
    'template.created': 'Created a template',
    'template.pick_cleared': 'Cleared a section’s template pick',
    'template.picked': 'Picked a section’s template',
    'template.switched_off': 'Switched a template off',
    'template.switched_on': 'Switched a template on',
    'template_version.activated': 'Made a template version active',
    'template_version.authored': 'Saved a template version',
    'training_plan.approved': 'Approved a training plan',
    'training_plan.returned': 'Returned a training plan',
    'training_plan.saved': 'Saved a training plan',
    'trooper.placed': 'Placed a trooper',
    'trooper_course.status_set': 'Set a trooper’s course status',
    'tutorial.exited': 'Left the tutorial',
    'tutorial.restarted': 'Restarted the tutorial',
    'tutorial.started': 'Started the tutorial',
    'unit.acting_lead_assigned': 'Named an acting leader',
    'unit.acting_lead_removed': 'Removed an acting leader',
    'unit.created': 'Created a unit',
    'unit.deactivated': 'Deactivated a unit',
    'unit.deleted': 'Deleted a unit',
    'unit.game_set': 'Set the game a unit plays',
    'unit.guidon_saved': 'Saved a unit’s guidon',
    'unit.labelled': 'Set a unit’s label',
    'unit.moved': 'Moved a unit',
    'unit.oversight_cleared': 'Cleared a unit’s overseer',
    'unit.oversight_set': 'Set a unit’s overseer',
    'unit.patch_imported': 'Imported a unit patch from the wiki',
    'unit.patch_removed': 'Removed a unit patch',
    'unit.patch_saved': 'Saved a unit patch',
    'unit.reactivated': 'Reactivated a unit',
    'unit.renamed': 'Renamed a unit',
    'unit.settings_carried': 'Carried a unit’s settings to its new company',
    'unit_arms.set': 'Ticked what a unit flies or drives',
    'user.admin_granted': 'Made someone an Admin',
    'user.admin_revoked': 'Took Admin away from someone',
    'view_as.started': 'Started viewing as someone',
    'view_as.stopped': 'Stopped viewing as someone',
    'weekly_report.draft_saved': 'Saved a report draft',
    'weekly_report.reopened': 'Reopened a report',
    'weekly_report.resent': 'Sent a report again',
    'weekly_report.sent': 'Sent a report',
    'weekly_report.training_subject_set': 'Set a section’s training subject',
};

/** The action as a title or list row ("Moved a unit"), or the key itself when it is not in the map. */
export function actionLabel(key) {
    // Own keys only: a query value such as `constructor` is not an action (Story 10.22 review findings).
    return Object.hasOwn(AUDIT_ACTIONS, key) ? AUDIT_ACTIONS[key] : key;
}

/** The action mid-sentence, after the person ("moved a unit"); an unknown key stays as it is. */
export function actionPhrase(key) {
    const label = Object.hasOwn(AUDIT_ACTIONS, key) ? AUDIT_ACTIONS[key] : null;
    if (!label) return key;
    return label.charAt(0).toLowerCase() + label.slice(1);
}

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

/** A day heading in the portal's format, read in UTC: `Mon 07DEC26`. */
export function dayHeading(value) {
    return `${WEEKDAYS[new Date(value).getUTCDay()]} ${forumDate(value)}`;
}

/**
 * Rows grouped by their UTC day, in the order given (the logs come newest first): `[{ day, label, rows }]`. `at` reads
 * a row's ISO 8601 instant.
 */
export function byDay(rows, at) {
    const groups = [];
    for (const row of rows) {
        const day = new Date(at(row)).toISOString().slice(0, 10);
        let group = groups[groups.length - 1];
        if (!group || group.day !== day) groups.push((group = { day, label: dayHeading(at(row)), rows: [] }));
        group.rows.push(row);
    }
    return groups;
}
