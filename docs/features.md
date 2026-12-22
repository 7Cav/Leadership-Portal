# Features

## In short

The week's work, for a section leader: open Roll call, record who signed the roll call thread, mark who was at Section
Practice, copy the forum post the portal builds, mark it posted, then send the section's weekly report. Platoons,
companies, battalions and the regiment then review and send their own reports, which roll up the ones below them.
Home shows where every unit in your scope is in that cycle.

Weeks and dates: every Cav week is named "Week Ending 30OCT26 (24OCT26 to 30OCT26)" in page titles, headers, home
cards and browser tab titles, "the week ending 30OCT26 (24OCT26 to 30OCT26)" in sentences such as refusals, and
"24OCT26 to 30OCT26" in tables, pickers, badges, tooltips and lists of weeks (chart axes: "24 to 30OCT"). Dates use the
portal format with the month in capitals (23OCT26) and times read "23 59Z" on screen, "2359Z" in copied text. The roll
call forum post keeps its own dates ("Rollcall, week of 03Oct26"). The staff report Google Sheet keeps the Form's Week Ending
column, filled with the Friday alone.

Who may open or change each page is in [permissions.md](permissions.md). This file says what the pages do.

## Leadership menu

### Home

The dashboard for your scope, for the Cav week whose report cycle is running (the closing week stays current until its
report deadline, 2359Z on the Saturday after it ends, has passed).

- Week bar: the days of the week and the report due date, with five progress lanes added up over every section in
  scope: Roll call posted, Roll call signed, SP held, Attendance marked, Report sent. Each section's step links to the
  roll call step or report where it gets done.
- KPI tiles: the six KPIs (see "KPIs" below) live for your whole scope, with a sparkline of the last four weeks. A past
  week is only drawn when every section in scope with troopers sent its report that week.
- Needs attention: units holding up the report chain, at-risk troopers and LOA posts that need review, each linked to
  the place to fix it, with a makeup PM link for at-risk troopers. An LOA post that needs review is one the LOA sync
  could not read, in the reporting week or the running one, for a trooper on that week's roll call in your scope: it
  opens the trooper's card on that roll call and links to the post on the forum, where it is fixed. "Owe a make-up"
  lists the troopers who signed Make-up requested in a window week and have no make-up recorded yet, with those weeks,
  each opening their card on the roll call of the latest one.
- Subordinate units: the units directly under the top of your scope, with their report status and KPIs.
- Staff report: for platoon, company and battalion HQ staff, a line saying their own staff report for the week that just ended
  is not sent yet, with "Open staff report", from the Saturday the week ends until its deadline. It goes once they send
  it (see "Staff report" below).

Home only counts line units (regiment, battalions, companies, platoons, sections). Staff groups have no report chain.
A line unit with no troopers is left out (see "Units with no troopers" below).

### Roster

Your scope's units and troopers, from the cached Cav roster.

- Three views, kept in the URL (`?view=orbat|matrix|strength`), and an Admin tab (`?view=admin`, see below): ORBAT (the order of battle, by unit), Matrix (each
  trooper's SP marks for the last 20 Cav weeks, with LOA weeks shown) and Strength (see below).
- Strength tab (`/roster/<id>?view=strength`, also from "Strength" on Home's unit rows): the unit's headcount and in
  roll call per Cav week over 12, 26, 52 weeks or all (`&range=`), the change over the range, joins and departures per
  week (from the placement history, or from a sent snapshot that carries them), each week's headcount change from the
  week before (green up, red down, muted for none), a table of the same numbers, and the headcount of each unit under it as small multiples on one scale (a line unit with nobody in it now is left out of these, as on the ORBAT). For a
  battalion, each company's card also lists its platoons as compact sparkline rows on one shared scale, with each
  platoon's change. A sent week reads the report's frozen snapshot; another week from 2026-10-24 on is rebuilt from the
  placement history, and the running week is the live roster (a departure this week counts under Left); a week with
  neither is a gap. The numbers load only when the tab is open (a partial reload), in
  four reads whatever the range or the size of the subtree, grandchildren included. Scoped like the roster (view as
  previews it), read only. The old address `/roster/<id>/strength` redirects to the tab.
- A unit picker for any unit in scope, and a breadcrumb trail up the chain. The ORBAT and the picker leave out line
  units with no troopers (see "Units with no troopers"); one opened by its link still shows. The picker opens scrolled to the unit on screen, highlighted.
- Billet tags: a trooper who holds a command billet of their unit is tagged with its short name: CO, XO and 1SG on a
  company; PL and PSG on a platoon; SL and ASL on a section; CO, XO and SGM on a battalion; CO, XO and CSM at the
  regiment (DEVCOM's 1IC and 2IC as its CO and XO). An acting lead shows as acting ("Acting PL") while they lead the unit. Everyone else has no tag. The
  readiness matrix uses the same tags.
- Unit leads: the name under each unit is its commanding billet: the CO of a company, battalion or the regiment, the
  PL of a platoon, the SL of a section (or an acting lead, or a portfolio's officer). With that billet vacant the
  unit's lead shows as vacant; the XO, PSG or ASL is never named in its place and keeps their tag and rights.
- Billet order (the default): each unit lists its command team first, in chain-of-command order: CO, XO, then the
  senior NCO (1SG, SGM or CSM); PL then PSG; SL then ASL. An acting lead stands where the billet they act for does.
  Everyone else follows by rank, then name. A column sort puts everyone where they fall.
- Trooper sheet: click a trooper for their unit, their billet tag and who leads the unit ("leads this platoon as PL"
  for the lead themselves), KPIs and 20 weeks of marks with where each mark came from. It links to the trooper's
  milpac page and their section's roll call.
- Leave from: the trooper page shows a "Leave from 17OCT26" label when the trooper's leave starts the next Cav week.
- Acting leads and portfolio leads are marked; HQ staff appear on their HQ node (platoon, company, battalion or
  regiment).
- Guests at our practices: troopers from outside the unit recorded at its sections' practices, with visits, last week
  seen and their own section SP. Those who meet the JSAM thresholds are marked as candidates (see "JSAM guests").
- Practice presence minimum (a battalion): how many minutes on a practice's server during its hour count as attending
  it, 40 unless the battalion set its own. Its HQ staff and Admins can change it (1 to 60 minutes) or go back to the
  default; every change is in the audit log, and it applies to captures from then on.
- Sync: an Admin's "Sync now" refreshes the whole roster from Cav; a leader gets a sync of just the unit on screen. Both
  queue a job; reload after a minute. The page shows when the roster and the leave data last synced.
- Leave sync problems (Admins): under the leave note, what the latest LOA sync could not read: the problems reading the
  forum (each thread linked to the forum), how many posts it read that need review, or why a failed run stopped. Read
  from what the sync records; nothing extra is asked of the forum. There is no leave sync button.
- Guidon: a company, battalion or the regiment can have a guidon, the unit's flag. Its command (and the command
  above it, and Admins) opens "Edit guidon" on the unit's roster Admin tab to pick a format, the colors (a set palette or any
  custom color) and the text, with a live preview; nothing is saved until Save. Formats: diagonal (two colors split
  corner to corner, the text top left and bottom right), top and bottom (two colors split across the middle, like the
  wiki's Regimental HQ and 3-7 HQ guidons, each text left or centered on its half), quartered (four quarters like a
  checkerboard, the first color top left and bottom right, the top text in the top left quarter and the bottom text in
  the bottom right one, left or centered) and solid (one color). The top and bottom text always share one letter height. A guidon saved in the dropped band format draws as top
  and bottom. An optional
  large character (one or two letters or digits, like the 7 on the wiki's Reserve guidon) runs about two thirds of
  the flag's height at the hoist in the opposite color of each half, and the texts start about a third of the way
  across (further right after a wide character, never closer than a clear gap), on one ink left edge or one center
  line when both are a single character, and take the opposite color too (on the quartered format it fills the left quarters and the texts
  move to the right ones). Without one, text also takes the other color unless the two colors are too alike to tell apart, black or white otherwise and on a solid guidon. Switching format keeps the colors and
  text. The text starts as the battalion and the 7 on the top left ("2/7") and the company letter on the bottom right
  ("A"). The generator warns when the two colors are too close in a two color format. Every guidon saved before
  formats is diagonal and keeps its colors, split and text spots. All guidon text is set in Oswald Medium, a tall,
  narrow face of medium weight like the regiment's official guidons, drawn as outlines inside the SVG so the file and the PNG look
  the same anywhere with no font to load. It downloads as SVG or as a 300 pixel wide PNG for the wiki. A
  saved guidon shows next to the unit on the roster (and, small and plain, on the order of battle's company and
  platoon headers, its own or the nearest one above), in the unit picker, on Org structure, in the sidebar's unit
  switcher (in the crest spot, and next to each unit in its list), in the Home header, beside the unit name on roll
  call and the weekly report and roll-up pages, beside the trooper's section on the trooper page, and next to each
  HQ on Staff reports. Drawn under 20 pixels tall (the lists, Org structure, Staff reports and the 16 pixel flag
  beside a unit name in a page header) it shows only its colors, format and split, with no text. A unit with no guidon of its own shows the nearest one above it (a section's roll call shows
  its company's) everywhere but the lists, where each unit shows only its own. Each page reads every guidon in one
  query. It sits beside the wiki's own art and replaces nothing. Each save is audited. An Admin acting as
  someone who may save it gets the button and the save too, recorded as the Admin acting for them; view as hides it.

Related pages reached from the roster:

- Milpac page (`/troopers/<id>`): the trooper's ID block (rank, billet, MOS, time in service and grade, section),
  courses, a service record timeline, quick links to their section roster, roll call and platoon readiness matrix, and
  a makeup PM link when they missed a practice, and their transfers between units (newest first; also on the roster
  Sheet). Their attendance history follows them: after a transfer the new leadership sees the trooper's past roll call
  signing, practice attendance and leave, but never the old unit's sent reports. Transfers from before this was
  recorded do not show. Awards are not synced from Cav yet and the page says so. Departed troopers still render,
  marked departed. For staff, the page also lists the section practices they attended (see Staff practices below).
  Every trooper may open their own page, read only, whatever their billet (decided 2026-10-28): it shows their own
  DCSs and LORs, and a staff member records their own practices there. The links into their unit and the makeup PM
  show only when their scope reaches it.
- Training readiness matrix (`/readiness/<unit>`): troopers by courses for one unit.
- Find trooper: the search in the shell (also the `/` key) finds troopers in your scope, and yourself, and opens their
  milpac page.
  Type a username, with or without a leading rank and with a space for the dot ("SGT Vasquez R"), or a cav id
  ("#1234"). An empty result says whether it was limited to your units. Departed troopers are flagged.

- Admin tab (`?view=admin`): shown, and its data sent, only to a viewer who may change something on it; asked for
  otherwise, the roster opens on the order of battle. It holds the guidon generator (moved from the roster header) and
  what counts for accountability on the unit. On a company or platoon it also lists the platoons and sections under it
  the viewer may change, each behind its own disclosure. See "Accountability options".

### Accountability options

What counts for accountability, set per unit (`unit_accountability_settings`, one row per unit with a list of
options). The options: section practice in own unit, section practice elsewhere in the battalion, FTX, operation, S7
class, other official event, public or training server hour with a leader present, section practice in another game.
Every option may be ticked.

- On a battalion, company or platoon they set what counts for its HQ staff report: the report offers the section
  practice (with either SP option), FTX, operation, class and event as ticked, and its section picker follows the SP
  options and "another game". On a section they set what counts as a makeup for its troopers: an automatic makeup at
  another section's practice needs that practice in the section's own company or elsewhere in its battalion, each as
  ticked, and in the same game unless "another game" is ticked. Options with no automatic effect (the server hour,
  and on a section the FTX, operation, class and event) are stored and shown, and recorded by hand.
- A unit with nothing set uses its echelon's default, the rules from before: a battalion HQ a section practice in the
  battalion, an operation, a class or an event; a company or platoon HQ a section practice in its own unit or an FTX;
  a section any other section's practice. Every unit under a battalion is cut down to the battalion's set. With
  nothing set anywhere, nothing changes.
- A battalion is set on Settings, Org structure ("What counts for Battalion HQ accountability") by Admins and
  Regimental HQ staff; below it a greyed list shows what each company, platoon and section under it uses, marked set
  or default, each linked to its roster Admin tab. Its companies, platoons and sections are set on their roster Admin
  tab by the battalion's HQ staff, Admins and Regimental HQ staff. "Use the default" removes a unit's own set. Every
  change is audited; view as never changes anything.
- Notifications: when someone not on the battalion's HQ staff changes a company, platoon or section under it, each
  serving trooper placed on the battalion node with a portal account gets a notification (`notifications`, Laravel's
  database channel) naming who changed what, linked to the unit's Admin tab. A change to the battalion's own set
  notifies nobody, and the actor is never told. The bell in the header shows the signed-in user's own unread count
  and list (`/notifications`, mark one or all read); it is hidden during view as and while an Admin acts as someone.
  A notification read more than 14 days ago is deleted by `portal:prune-notifications` (see "Background jobs").

### Roll call

One section's week, in three steps. It opens on the last section you opened, else the section your billet commands,
else a section you are acting lead of, else the first section of the first platoon in your scope. It only lands on a
section with troopers, unless every section in your scope is empty. The section picker still lists empty sections,
marked "No troopers", so a leader can open one that is being stood up. A week selector moves back through past weeks (down to the week floor). The week list (All sections) shows every section in scope with its practice, signed and marked tallies and stage, beside a rail of the last five weeks that says how many sections still need action or are not closed.
Opened without a week, a section shows the closing week while its report is still due (until 2359Z on the
Saturday after the week) and that section has not sent it; "This week" opens the new week (grayed out while on it). A week chosen in the
selector or a link always wins.

Next week opens too (decided 2026-12-05, from the C/ACD and B/2-7 tests), one week ahead and no further, so a section
whose practice is early in the week can post its roll call days before: create it (date and topic), copy the post and
mark it posted with its thread link. The hourly reply reader reads that thread from then on. Signing and marking,
practice confirmation, capture, guests and the report stay closed until the week starts; the page says so.

A weekly class keeps its topic, so until a week's roll call is created its Create step offers the topic of the section's
most recent earlier week that had one (up to four weeks back), under the topic field with "Use it again". It never fills
the field on its own, and only the topic carries over: the date comes from the practice slot.

1. Signatures: for each trooper, Will attend, Will not attend, Make-up requested, Excused or Unsigned, as signed on the
   forum's roll call thread. Make-up requested counts as signed; Excused takes the week out of RC. Once the roll call
   is marked posted with its thread link, the replies in that thread are read every hour and each trooper is signed
   from their latest reply (see "Roll call replies" under "Background jobs"). A card signed that way says "Signed in
   the thread". A reply with no answer recognised stays unsigned and is listed under "Replied, but no answer
   recognised" with a link to the post. A signature a leader sets by hand is never overwritten by a reply; when the
   reply says something else, the card shows "Reply says" and the reply's answer, with a link. When a read finds a
   trooper's latest reply newly saying they cannot attend or asking for a make-up (a new post, or a new answer), the
   section's SL and ASL with a portal account get a bell notification linked to the trooper's card; a section with
   neither tells its PL and PSG. A re-read never tells twice, and demo practices tell no one. With CavBot set up
   (`CAVBOT_BASE_URL`, `CAVBOT_API_KEY`), each of those leaders also gets one Discord direct message per read listing
   every such reply; a CavBot that is down is logged and never fails the read. A signature a reply gave after the Cav
   week ended (posted from 0000Z on the next Saturday) shows a "Late" badge with when it was signed, on the roll call and in the trooper table of the section's report draft. Leadership only: never in the forum post,
   the result images or a template, and it still counts as signed for RC. A signature set by hand is not judged, since
   the portal keeps no time for it. The rule is one class, `App\Rollcall\LateSignature`.
2. Section practice: Attended, Not attended, Excused or Make-up complete. Make-up complete also covers a practice
   attended at another section (the old "Attached", merged into it). "Mark all attended", "Mark the rest not attended"
   and "use last week's marks" fill many rows at once, with Undo, and leave an excused first week alone. Number keys
   work as shortcuts, 1 to 5 for signatures and 1 to 4 for marks (press `?` for the list).
3. Review and post: the changes made on this visit, then the forum post as BBCode, built from the section's template
   and the current marks. Copy it, post it on the forum yourself, then click to mark it posted. The portal never posts
   to the forum. If marks change after you copied, the page tells you the copy is out of date. The section's leaders
   can pick the template here, from the section's own templates, the ones their company switched on and the regiment
   default; "Company default" follows the company's choice. The pick stays until changed and is written to the audit log.

Every change saves in the background as you click, and is written to the audit log.

On the same page:

- Events this week (listed on Home since 06DEC26, one box per game the units in scope play; the roll call no longer shows the box, but its post still prints them): the events on the 7Cav calendar (7cav.us/events) that start in the Cav week and are the section's
  game's (its own or the nearest unit's above it): filed in one of the game's forum calendars, or else carrying one of its
  calendar tags in the title. Earliest first, each with its start in
  Zulu (`Sat 21NOV26 1900Z`) and its name, linked to the forum. A weekly event shows once for each time it falls in the
  week. A section with no game lists none and says so; a week with none says so; a calendar the portal has never read
  says it could not be read, and one whose last read failed shows what was read before and says so. The post prints
  them with `{{events}}` (one line each, start then name), or one by one with `{{#events}}...{{/events}}` and its
  `{{event_name}}` and `{{event_start}}`. Once the week's report is sent, it keeps the events it had and the page shows
  those, whatever the calendar says later. Events are only listed: nothing marks anyone as having been at one.
  Classes (filed in the game's Classes calendar) are kept apart since 14DEC26: Home lists them under their own heading
  in each game's box, `{{events}}` leaves them out, and `{{classes}}` (or `{{#classes}}...{{/classes}}` with the same
  event values) prints them. A migration gave every template that printed `{{events}}` a `Classes this week` block after it.
- LOA: a trooper whose leave covers the week is locked, shows the LOA button pressed on both tabs (every other card shows it unpressed and disabled: it is set only from the LOA thread), is listed under "On LOA", and posts as `LOA`. A leave post the
  sync could not read shows a "needs review" badge but stays markable. An LOA posted in the wrong LOA forum shows an
  "LOA in wrong forum" badge naming where it belongs (see the LOA sync below), stays markable and excuses nothing. A trooper whose cleanly read leave starts the
  next Cav week shows a "Leave from 17OCT26" chip, read-only, so the next practice can be planned around it.
- Excused: like LOA, the week counts for nothing (out of RC or SP, accounted on the report), in the same yellow. A
  section's leader can set it on the signature, the practice mark or both. A trooper's first Cav week after being
  placed into a section (from the placement history) and a new recruit's first week (from the join date) are excused
  automatically: the card shows Excused pressed on each half nobody has recorded, with why ("Excused: joined this
  week", "Excused: transferred in this week", the date in its hover), and any button a leader picks overrides it. The
  post prints `EX`. "Count this week" makes the whole week count like any other (the KPIs, the post, the roster and
  the report all follow), and "Excuse again" undoes it. Both are audited, for the section's leaders and anyone above,
  and refused once the week's report is sent. The roster's week hover names the reason, or that the week was counted.
- Owes a make-up: a trooper signed Make-up requested shows "Owes a make-up" on their card, in the review step's
  "Owes a make-up" list (with the window weeks still owed) and on Home's Needs attention, until a Make-up complete is
  recorded for that week, from a guest entry or by hand. Attended, Excused or LOA for the week settle it too.
  Section staff and up (the section's leader and every command above it) can set Make-up complete. If a trooper still
  owes the week's make-up when the section's report is sent, the send dialog lists them under "Make-ups still owed" and
  will not send until the leader answers "Made it up" or "Did not" for each. "Made it up" records Make-up complete
  (an audited mark, in the sender's name) before the numbers freeze; "Did not" leaves the mark. The answers are frozen
  with the report and shown on it as "Make-ups checked at send".
- PM the unsigned (0.9.0): on the signatures step (Sign and mark, or Signatures on the three-step roll call) a line
  names how many are still unsigned this week (no signature, not on LOA, not excused automatically) with "PM on the
  forum", a link to the forum's own new conversation form (`conversations/add`, like the make-up PM) with all of them
  as recipients and the title "Roll call: please sign, Week Ending 18DEC26". A second line does the same for everyone
  who owes a make-up, titled for the weeks owed. A list longer than 5, XenForo's default cap on members one
  conversation invites, splits into "PM 1 to 5", "PM 6 to 10" and so on. A trooper with no forum account is left out
  and named. The unsigned line shows only for the running week. Only while CavBot is configured (`CAVBOT_BASE_URL` and
  `CAVBOT_API_KEY`), "Message on Discord" beside each line sends each of them a Discord direct message from cavbot2
  with a link to the roll call thread (or the portal roll call while it has none); the recipients are worked out again
  on the server. Section write scope; audited on the week's practice as `rollcall.discord.unsigned` or
  `rollcall.discord.makeup` with the outcome ("Sent to 8. 2 have no Discord linked: A, B."); refused for an hour after
  the same message went out for the section-week, naming who sent it and when. When CavBot cannot be reached the
  leader reads "CavBot could not be reached. Nothing was sent." and nothing is audited. Without CavBot the route
  answers 404.
- Find a make-up (0.9.0): each trooper in the review step's "Owes a make-up" list has **Find a make-up**, a popover
  of the other sections' practices this Cav week that play the section's game (its own or the nearest unit's above),
  in any battalion: designation, day and Zulu time ("Thu 17DEC26 0200Z") and the game's selected training servers.
  A practice moved this week shows at its moved time, a cancelled one and a section with no slot or nobody serving are
  left out. Practices still to come are listed first and the ones whose hour ended after them, dimmed; once every
  practice this week has ended it lists next week's. A section with no game says so instead. Picking a practice puts
  it in the makeup PM's title. The list is read once per page load (`Commands/Practices/MakeupPractices`).
- Practice slot: the header shows the section's weekly practice slot ("Practice Thu 02 00Z") with the viewer's own
  time beside it as a hint. A section practice is always one hour, so the slot is a weekday and a start time in Zulu,
  placed in the Cav week of its start (a Wednesday 2359Z practice ends on Thursday, a Friday 2330Z one still belongs
  to the week it starts in). Sections can share a slot. The section's leaders, the command above them and Admins set,
  change or remove it, and can move or cancel one week's practice without changing the slot; a week already captured,
  or whose report was sent, cannot be moved. The slot itself can always be set or changed: when the current week is
  held (its report sent or its practice captured), the new slot starts with the next Cav week and the current week
  keeps the slot it had, or none. The editor says "Takes effect from week 07NOV26 to 13NOV26", the header shows
  "Practice Wed 23 59Z from 07NOV26" and "Starts next week", and capture uses the slot in effect for each week.
  Every change is in the audit log. A captured practice keeps the window
  it was read for, so changing the slot later does not rewrite it. A section without a slot works as before. The slot
  is also shown under the section on the roster matrix and on Home's unit table.
- No practice slot warning: a section that plays a game (its own or the one above it) and has someone serving in it,
  but has no slot, is never captured from the game server, so nobody gets an automatic make-up there. Leaders (a
  synced billet, an acting lead or Admin) see a warning at the top of Home naming those sections in their scope, each
  linking to its roll call. The section's roll call shows the same warning to everyone who opens it, with a button
  that opens the slot editor for those who can change it. The roster shows a banner for the viewed unit and a warning
  icon on each section row without a slot, for leaders. Groups (ELOA, Reservists, New Recruits, staff departments)
  are left out. The warning cannot be dismissed and goes away once a slot is set. Each section says whether its game is
  read automatically, decided the way the capture decides it can read a game (`CaptureSources::isConfigured()`: an
  interface other than none and a training server, or the legacy env server, with credentials). For a game that is
  not, attendance is marked by hand, so the warning leaves out the line about captures and make-ups (Home and the
  roster when no listed section's game is read; the roll call for its own section).
- Setup gaps (0.9.0): a line section with someone serving in it that lacks setup its roll call needs says so once,
  at the top of its roll call, with a stable code to give S6 ("This section has no game set. Contact S6 with code
  RC-101."): no game, a retired game, game reading not set up, no game server selected, server keys not set, no
  practice slot (which its SL or ASL can set themselves, so the slot warning carries the code), no roll call template,
  or no company above it. One class works them out (`RollcallSetupGaps`). A gap replaces the practice step's "capture
  is not set up" notice and gives the empty forum post area its words. Admins also see where each is fixed. Leaders at
  battalion level or below get one Needs you row per code on Home, naming the sections it hits (the slot has its own
  Home warning). The codes are listed for S6 in docs/operations.md.
- Capture review: when game-server data was captured for the practice, marks it made show their source.
- Practice confirmation: on any section with troopers on its roll call, the leader confirms the week's practice as held
  ("Confirm practice took place", every trooper marked; leave and an automatic Excused count as marked) or as not held ("Practice did not take place",
  refused while a trooper is marked Attended), shown as "Practice took place" or "Practice did not take place" ("Confirmed by ..." in
  the title). Both are refused before the practice hour ends (the captured window, the week's move, or the slot); a
  section with no slot, or a cancelled week, can confirm any time in the week. Editing a mark by hand afterwards clears
  the confirmation. The capture never confirms. A practice counts as held only once its hour is over or it is
  confirmed: until then its Attended and Not attended marks stay out of the SP numbers and Home does not call it held.
  Confirmed held counts as held; confirmed not held never does, and its Attended and Not attended marks stay out.
  Leave, Excused and make-ups count as they are. A section's weekly report cannot be sent (not even with "Send
  anyway") until its practice is confirmed as held or not held; a section with nobody on its roll call is not asked.
  Practices confirmed before "not held" existed read as held; past weeks never confirmed count as before, since their
  hour is over.
  On a CRCON server selected on the Servers page, a player counts as present when they were connected to that server
  during the practice, read from its connect and disconnect log lines (each instance of a multi-server setup is asked
  only about its own server). On the server set in env with nothing selected, a player counts as present when one of
  their sessions overlaps the practice. The sessions come from each player's profile; if a profile cannot be read or
  has no sessions, the player's first and last seen times are used instead.
  For a practice read over its slot's hour, CRCON also gives each player's minutes inside the hour (their stays added
  up, so a reconnect counts once, and added across training servers). A trooper of the section counts as attended
  only with at least the presence minimum, 40 minutes unless their battalion set its own. A player read through
  BattleMetrics or Nightwatch, or through the first and last seen fallback, has no minutes and is marked as before.
- Make-ups from the game server: a trooper from another section who was on the server for at least the presence
  minimum during a practice's slot hour is recorded as a guest there ("seen on the game server") and gets an automatic
  Make-up complete on their own section's roll call for that week. Their own row then says which practice it came from.
  It is never given when their own section practises in the same window on the server they were seen on (a shared
  slot: that was their own practice); time on a server their own practice does not read still counts. Nor is it given
  from a capture of the week so far, from a source without minutes, to a trooper on leave, one who left, staff on no
  roll call or an unlinked player, or into a week whose own report was sent (the sighting is still recorded there). A
  leader's mark, Attended and LOA stay as they are; an empty row or an automatic Not attended becomes the make-up. A
  leader can change it like any mark, and a later capture does not put it back. The capture's run counts the make-ups
  it gave. Operators can run `php artisan portal:backfill-practice-captures` to capture past practices in unlocked weeks
  again over their slot's hour; `--dry-run` lists who would be marked and writes nothing.
- Unmatched players: players the capture saw that no trooper is linked to. Link one to a trooper (this also saves their
  game identity and marks them attended), dismiss them, or restore a dismissed one. A player may also be linked to any
  serving trooper outside the section (0.9.0): they are listed as a guest at the practice (a staff guest under their own
  HQ) with the make-up their own roll call takes, and a staff member's staff report and milpac see the server read through
  the linked ID. A trooper outside the leader's scope only gets a first ID on that game, never a replace; a player under
  the presence minimum is linked but not listed; Undo takes back the ID and the guest entry the link added. An ID the server reports in two letter cases is one
  player (an Epic ID is taken in lower case). A player linked to a trooper who has left is listed
  under "Departed", with the trooper named; they are not marked and there is nothing to link. A player of a retired game
  has no Link, since a retired game takes no new links; they can still be dismissed. A player seen through
  BattleMetrics while CRCON could not be read, for whom BattleMetrics had only its own player number, says so and has
  no Link either: that number is not their game ID. Linking never swaps a trooper's Steam or Epic ID for an ID of
  another kind; change that on the Game identities page if they really changed platform.
- Squad (#178): read through BattleMetrics from its selected training servers, by each player's EOS ID. When Squad also
  asks for a Steam ID, a player BattleMetrics knows only by a Steam ID is read by it, so a trooper who linked that Steam
  ID is found; a player with neither keeps the BattleMetrics number and is listed as unmatched. Hell Let Loose: Vietnam
  on a BattleMetrics server of its own reads the same way; a CRCON server's BattleMetrics twin keeps the EOS ID alone.
- DCS Dragnet (#155): DCS practices are read from a selected Dragnet server by UCID, with minutes. A pilot Dragnet already ties to a forum name or milpac is shown with that hint. A window Dragnet has not caught up with fails as `behind` instead of reading empty.
- Likely troopers (#177): the unmatched drawer suggests up to three troopers, each with why: the game server ties the player to their milpac or forum name (DCS Dragnet), or the name is close. The leader still picks; nothing links on its own.
- Telemetry banner: says when the section's game (the game it plays, else the one most of it has linked) has no capture source set up (or no training server selected), or
  when the last capture failed, naming the feeds tried. A capture that broke on an error inside the portal says so
  instead of blaming a feed. "Try again" queues a new capture of the practice's hour when the section has a practice
  slot, and of the week so far when it has none.
- Automatic capture: every ten minutes the portal looks for section practices that ended this Cav week and queues a
  capture of each, reading only that practice's hour from the game's training servers. It needs a practice slot, a game
  set on the section or a unit above it, and a training server the portal can read; a section missing any of these, a
  cancelled week and a week whose report was sent are skipped. A practice is captured once: a capture that failed is
  not tried again by itself, and "Try again" is there for it. Operators can run `php artisan portal:capture-practices
  --dry-run` to see what would be captured and why other sections are skipped.
- Guests: add a serving trooper from another section who attended this practice, or remove one you added. See "JSAM
  guests" and "Makeups". A guest added before the practice hour ends gets their make-up once it ends
  (`php artisan portal:guest-makeups`, scheduled every ten minutes); added after it, or at a section with no slot,
  straight away. The audit log names the guest on "guest.recorded" and "guest.removed" (the subject names the host
  section's practice). Removing a guest takes their make-up back and deletes the mark row it created when nothing
  else is on it; a row with a roll call signature or a leader's mark stays. Staff who said they attended (a staff practice entry, from their staff report or their milpac)
  are listed there too: "Staff guest" when the section is under the platoon or company HQ they were on when the week
  ended, "Guest" otherwise. They are shown only: they never count in the section's numbers, KPIs, strength, JSAM counts
  or makeups, are never on its roster, and the host leader cannot remove them.
- Fireteams: start as many fireteams as a section needs (each keeps its letter, Alpha to Zulu, and FTLs are listed in
  letter order), put troopers in them, and choose how the post shows them. A company
  command can set a policy for all its sections (show or hide FTLs, leaders first, and whether SL and ASL may lead a
  fireteam), which overrides the sections' own choices while it is set.
- Flights (17DEC26): a section that groups by flights seats its troopers instead of making fireteams (`flight_seats`,
  `SetFlightSeat`, audited `flight.seat_set` / `flight.seat_cleared`). A seat is a flight and a place in it, 1-1 to 9-4;
  seat 1 is the flight lead, a flight needs no lead, and the SL and ASL take a seat like anyone else. A section flies
  when its game (its own or the nearest above it) is DCS, unless its leaders or its company choose fireteams; any
  other section can be switched to flights the same way (`fireteam_settings.use_flights`, set on the section or as
  company policy). Fireteams and seats are both kept, so switching back brings the other back. With flights shown,
  the post lists the flight leads above the rest, or every seat in flight order. Templates print `{{flight}}` ("1-2"),
  `{{flight_number}}`, `{{#is_flight_lead}}` and `{{#flight_start}}` (the first trooper of each flight, for a break
  line) inside `{{#troopers}}`, and `{{#flights_shown}}` outside it. While flights are shown, `{{n}}` prints the seat
  ("-" without one) and `{{#fireteams_shown}}` holds, so a fireteam template's Role column lists the flight leads. `{{columns}}` prints the width of the table it sits
  in, counted when the post is written out, so a break row spans the table however many columns it has that week
  (`{td=colspan:{{columns}}}` in an `[XTABLE]`; in a plain `[TABLE]`, which the forum cannot merge, the cell is
  followed by empty cells instead). `{{group_bar}}` prints a bar row above each fireteam or flight (dark band in an `[XTABLE]`, name
  coloured per group: green, blue, orange, red, purple, teal), with `{{group}}` and `{{#group_start}}` for one's own.
- Report deadline banner with a link to the section's report.

Only troopers placed in a section are on a roll call. HQ staff, staff departments, ELOA, Reservists and New Recruits are
on none.

The running week's roll call lists who is placed in the section now. A week that has ended keeps the roster it ended
with, from the placement history, and so does everything that counts it: the section picker's progress, Home's step
matrix and unit table, the report chain, and a capture's pre-marks. A trooper who moved to another unit or left the
Cav after that week stays on it, can still be marked there and given a reason on its report, and counts in its KPIs and strength, while the section they
moved to cannot mark them for that week. A trooper who moved partway through a week is on the roll call of the section
they moved to, and their mark at either section counts (see "Makeups"). Such rows carry a small note: "Moved out",
"Departed", or "Joined" for one who moved in during the week. A trooper placed before the placement history began
(27OCT26) and never moved since is in their current section for every week since they joined the Cav: a recruit
is on no roll call of a week that ended before their join date. The roster sync records when a trooper
leaves the Cav; one who left before it began doing so has no date and is on no past week's roll call.

### Reports

- Roll-up workspace (`/reports`): the tree of every line unit in your scope for one Cav week (the current week and the
  12 before it), each with its send status, KPIs and change from last week. A section leader goes straight to their own
  report.
- A unit's report (`/reports/<unit>/<week>`):
  - Section report: KPIs and the change from last week, a "Before you send" checklist (Roll call complete, Practice marked,
    Practice slot set and Practice confirmed, which both block the send, Unaccounted troopers explained, Training subject filled, Notes reviewed), a reason for each unaccounted trooper from
    a fixed list, the training subject (last sent subject offered as a suggestion), notes, history and an 8 week trend.
  - Suggested reasons: where the portal's data says why a trooper is unaccounted, their reason is pre-selected:
    "Departed, no longer on the Cav roster", "Moved out of the section this week" (they left the section during the
    week and were not back in it when the week ended), or "LOA posted, the post needs review" (a leave post the LOA
    sync could not read), in that order when more than one applies. A suggestion is not saved, previewed or sent, and
    its check stays open, until the leader chooses "Keep suggested reason" or another reason; "Send anyway" leaves it
    out. A reason already saved is never replaced.
  - Platoon and higher: the same, but the KPIs are the sum of the direct children's sent reports, with each child's
    status. The "Every unit has sent" check names who is holding up the chain. A child with no troopers, or with only
    HQ staff, is not one of them (see "Units with no troopers").
  - Platoon training topic: the platoon's chain of command sets a subject for its sections for the week, either as a
    default the sections can change or enforced (locked on every section's report).
  - Monthly training plan (`/reports/<platoon>/plans/<YYYY-MM>`, "Training plan & FTX" on a platoon's report): the
    platoon's chain of command gives each Cav week of the month a training subject (every week whose Saturday falls
    in the month) and chooses whether the subjects are locked on the section reports. Each save goes to the company
    for approval. Company command (or above) approves it or sends it back with a comment the platoon leader sees.
    Approving writes each week's subject as the platoon training topic, so every section's report starts with it. A
    change after approval needs approval again; until then the approved subjects stay. A week the approved plan wrote
    can no longer be set, unlocked or cleared by hand on the report, only through the plan. Approving a revision that
    leaves a week blank clears the topic an earlier approval of the same plan wrote there (a topic set by hand stays).
    A week whose platoon report is sent, or that is before the week floor, keeps its subject. Above a platoon, the same address lists every
    platoon's plan for the month and where it stands.
  - Platoon FTXs (0.10.0): a platoon FTX is posted in the platoon forum, not on the calendar, so the platoon's chain
    of command (PL, PSG, anyone above them, Admins) schedules it on the training plan page with a name, start, end
    and an optional forum link (30 minutes to 12 hours, up to 12 months ahead, or after the fact for a week whose
    reports are not sent). They tick which of the platoon's sections' practices that Cav week it replaces (none by
    default). A replaced section's practice is read over the FTX window (`section_practices.replaced_by_ftx_id`,
    `slot_moved_to`/`slot_moved_until`), Present at the presence minimum, and the roll call says "Platoon FTX in place
    of SP". A section whose report is sent or whose practice was read cannot be ticked or unticked. After it ends,
    `portal:capture-events` reads the game's training and public servers over it (`event_captures.platoon_ftx_id`).
    Platoon members whose practice was not replaced and who were seen for at least an hour get an automatic FTX
    make-up; troopers outside the platoon get a "Seen at platoon FTX" hint their leader can accept. Change and delete
    stop once it is read. Audited as `platoon_ftx.saved` / `platoon_ftx.deleted`.
  - Send: freezes the KPIs, notes, subject and reasons with a reason for the record. When checks are open or children
    have not sent, the button becomes "Send anyway"; missing children are recorded and their numbers stay out.
  - A sent report is read back exactly as frozen and never recalculated. Sending a section's report locks that week's
    roll call.
  - Edit report: anyone who could send it reopens a sent report with a reason until its deadline, which opens that
    week's roll call again until it is sent again (the replaced version goes to History). Not sent again, it locks at
    the deadline as it was.
  - Request edit (a weekly or staff report past its deadline): whoever could send it asks, with a reason
    (`report_edit.requested`). The leaders one level above the unit (above the HQ, for a staff report) get it in the
    bell; with no leader with an account there, the next unit up does. Any leader higher up or an Admin may also
    decide it on the report, never the person who asked. Approving (`report_edit.approved`) unlocks the report until
    the coming Saturday 2359Z, so Edit report works again until then; denying (`report_edit.denied`) leaves it locked.
    The answer goes to the asker's bell. One request waits at a time.
  - Last week owed: while the week before has no sent report and this one is not sent, the page says so to anyone
    who could send it and links to that week, so a late report is not sent into the current week by mistake.
  - Weeks before the week floor open read-only.
  - HQ staff reports (a platoon's, company's or battalion's report only): each staff member on that HQ when the week ended (placed where they are now when their placement history began after it), with
    "Not sent", "Attended 2 practices", an FTX, operation, class or event with its name and date, or "Did not attend", with the presence answer, other events and notes, linked to their staff report. Read only and live: it is not
    frozen with the unit's report. It lists only the staff whose report the viewer may read (see "Staff report").

### Unit switcher and View as

- Unit switcher: the block at the top of the sidebar names the top unit of your scope (several for a staff grant over
  more than one unit, empty line units left out as in the list), and the breadcrumb starts there. Open it to list every unit in your scope as a tree, sections
  included and empty line units left out. Choosing one opens the page you are on for that unit (its roster on the same view: ORBAT, matrix or strength, a
  section's roll call, or its report or roll-up for the same week), else that unit's roster. It is navigation only: it
  never changes what you can see or do.
- View as (in the top bar): previews the portal as a unit's leader, or for an Admin as a person. Its list of units
  leaves out empty line units, except the one you are viewing as now. Starting or switching
  a preview opens the page you were on for the unit you picked when there is one (its roster, its roll call or the
  roll call landing, its report for the same week or the reports landing, its readiness matrix, and its roster from a
  trooper page), else the same page (Home only with no page to go back to). In a person preview, the roster and the
  roll call open where that person would land. Leaving the preview goes back to the page you were on. The gold bar says
  the preview is read only.
- While view as or act as is on, a page the previewed or acted-as identity may not open (a 403 or 404 for them) shows
  the shell with a short blocked note ("The trooper you are viewing as does not have permission to see this page.", or
  unit, or billet, or acting as) and the bar to leave, never the page's data.
- Both follow act as and View as: with either on, the switcher lists the units of the scope you are seeing.
- User menu (bottom of the sidebar): your rank, name, billet and where they came from, drawn with the 7Cav standard
  rank avatar for your rank (from the 7Cav wiki). A recruit, a trooper with no Cav profile, an unknown rank, an image
  that fails to load and act as (which shows no profile) get your initials instead.
- The same rank avatar, with the same initials fallback, sits on each trooper card in step 2 of roll call and on a
  trooper's page.
- The small rank insignia the roll call post prints before each name also sits before a trooper's rank in the roster
  (ORBAT and matrix), practice guests, the fireteams list in roll call, trooper search results and the lead line of a
  unit on Org structure. The portal serves its own copy of the forum's insignia images.
- Act as (user menu): runs the portal as another person, writes included, under a red bar. A leader's picker lists the
  serving billet holders below them and the billets junior to theirs in their own command team (an SL their ASL, a PL
  their PSG, a company CO their XO and 1SG, the RCO the RXO and RCSM), never anyone above or beside them. The full
  rules are in [permissions.md](permissions.md#act-as). Starting and stopping keep the page you were on.

### Units with no troopers

A line unit with nobody serving placed in it, or in any unit under it, has nobody to report on. Until someone is placed
in it, it is left out of:

- the report chain: it is not a child that has to send, so it is not in "Every unit has sent", not in "Sent without"
  and not listed as "Not in at send", and the roll-up workspace does not draw it;
- the roster's ORBAT and unit picker, the sidebar's unit switcher, and the View as list (the unit you view as now stays
  listed);
- the roll call's landing (its section picker still lists them, marked "No troopers");
- Home's progress lanes and step matrix, the unit table, the sparkline's "every section sent" test, and Needs attention.

It comes back on all of them as soon as a trooper is placed in it or under it, by the roster sync or by an Admin, with
no other step. Troopers on leave count: a section whose only members are on LOA still counts. A report already sent
keeps what it froze, so a unit listed as missing at send stays listed on that report. Org structure hides them too, by
the same rule, behind a "Show empty units" checkbox, so an Admin can still open one to rename, move or delete it. A
shown empty unit is muted and does not say "Lead: vacant".

HQ staff count for the roster and Home, but not for the report chain, because they are on no roll call and have no
report of their own. A platoon whose only troopers are its PL and PSG, with every section empty, is shown on the
roster and the unit switcher, but it has no report to send: it is not a child its company waits on, Home's unit table
and Needs attention leave it out as the report chain does, and its own report says there is nothing to roll up. The same goes for a company whose only troopers are its HQ. In
the report chain, a section counts when it has troopers, and a platoon, company or battalion counts when a unit under
it does.

The report chain asks about the report's own week: a section counts for a week when that week's roll call lists
someone (from the placement history, a trooper who ended the week in it), and any unit counts when it sent that week's
report. So a section a trooper left partway through a week, with nobody else in it, is not one that week waits on. Who is placed now counts only for
the running Cav week. So a section stood up or filled after a week is not one that week waits on, and a section that
sends and is then emptied by a move still rolls up into its platoon for that week, keeps its platoon and company in that
week's chain, and drops out from the first week it is empty. A trooper placed before the placement history began
(27OCT26) and never moved since counts in their current section for every week.

A trooper who leaves the Cav still counts in the chain for every week that opened before they left, as they stay on
those weeks' roll calls (see above), so a section whose last trooper leaves drops out from the first week after they
went. One who left before the roster sync recorded the date counts for no week. A week a section sent stays in the
chain. A trooper an Admin left unplaced still counts through their earlier placements, though no past roll call lists
them.

The same week rule decides which sections Home's step matrix lists for the running week, which sections each past
point of Home's sparkline waits on, and which of your top units the roll-up workspace and Home start from for a week
(a unit with troopers now, or one that took part in the week). The roster, the unit pickers and the unit switcher
always show who is placed now.

### Game identities

Link each trooper in your scope to their in-game identity, one per game. The games are the ones an Admin keeps on the
Games page (Hell Let Loose (WW2), Hell Let Loose: Vietnam, Arma Reforger and WARDOGS to start with; Vietnam is not
captured until an Admin picks its interface); a retired game keeps its links but takes no new ones. A trooper can hold
one link on each game, and the same ID on two games is not a collision. Only the game a trooper's unit plays is needed;
other games are optional. The count at the top is troopers linked on their unit's game, out of the troopers whose unit
plays one (on a game that names a kind, such as EOS on Vietnam, only that kind counts, as in the roll call warning), not
every game slot. The page opens on "Unit game missing" (or "Any game missing" where no unit plays a game); "Any game
missing" lists troopers missing a link on any game, marking the games other than their unit's as optional, so one
linked only on WW2 shows Vietnam as optional. Saving a trooper's unit game in the "Unit game missing" queue finishes
with them. The capture uses these links to recognise players. A
section's game is the game it plays as set on Org structure (its own or the nearest unit's above), and with none set, the
one most of its troopers have a link for. Add identity opens on the trooper's usual game while it is missing: the game
their unit plays when it is not retired, else the one most of their unit has linked, else the first game they are
missing. Each row starts with a tab for the game the trooper's line unit plays (the one the roll call warns about), such
as "HLLV linked" or "HLLV not linked", then a small chip for each other game they are linked on; a unit that plays no
game shows no tab. "Unit game missing" lists only the troopers whose tab says not linked. Choosing a trooper's name
shows their identities (game, kind, ID, gamertag, how it was made) with Edit, Remove and Fill in from game server; Add
identity, shown only while a game is missing, opens the form for adding. Every serving trooper placed in your scope is listed:
section members, HQ staff and group members (ELOA, Reservists, New Recruits, staff departments). Linking someone
outside a section only lets the capture recognise them; attendance is still marked in sections only.

Import identities: a leader who can change at least one trooper (and an Admin, anywhere) can add many identities at once
from a .txt or .csv file, or pasted text: one identity per line, `trooper, game, ID kind, ID`, separated by commas or
tabs. The trooper is their Cav name (Novak.E; a rank in front is ignored), the game its name or abbreviation (any case),
and the ID kind may be left out for the game's first kind. A header line, blank lines and lines starting with `#` are
ignored. At most 500 lines and 256 KB; the page reads the file and sends only its text, which is cleaned of hidden and
control characters and never stored. A preview shows each line as will add, will change, unchanged, skipped or refused,
with the reason: unknown trooper, trooper not serving or outside your units, unknown or retired game, ID kind the game
does not use, ID without its kind's shape, ID already linked to another trooper on that game (named), or a second line
for the same trooper and game or the same ID. A trooper who already holds a different ID is skipped unless "Replace
existing identities" is ticked. New Steam IDs are checked with Steam, at most 20 per preview; the rest, or all of them
when Steam has no key or does not answer, are shown as not checked and saved as a single save would save them. The
import checks every line again and saves all of them in one audited action (`game_identity.imported`, on the
audited-writes throttle), or none when anything changed since the preview. New rows are marked Imported. There is no
"link to every game" column: use the single form for that. A downloadable example file is offered. An optional fifth
column is the gamertag. On a game read through CRCON, a 32-character ID whose kind is `?`, empty or left out is looked
up on the game's servers (below): the line takes the kind for the reported platform, shown as "Xbox ID (from game
server)", and the server's name as its gamertag when the column is empty. A player no server has seen, a platform the
game has no kind for, or a server that cannot be asked refuses the line until a kind is given. At most 60 lookups per
preview, stopping after the first server that cannot be reached; an answer is kept for 10 minutes, so the import saves
what the preview showed without asking again. A `?` on any other game or ID is refused.

The trooper column is matched on the exact Cav name, ignoring case only, never by prefix: Atkins.D, Atkins.DS and
Atkins.DA are different people. Two lines are saved for an Admin only (anyone else is refused, with a reason saying an
Admin can save it). A trooper who is in the portal but not serving (they left after it began syncing) gets a normal
identity, shown as "Not serving, kept for if they rejoin"; it is used again if they come back, and the capture never
credits a trooper who is not serving. A Cav name with no trooper at all (they left before the portal began syncing) is
"Kept on file" in `kept_game_identities` (the name as written and its lower case key, game, kind, ID stored as a save
would store it, gamertag, who added it), in the same audited import. Kept lines check the game, kind, shape, Steam and
`?` lookup as any other; an ID a trooper or another kept name holds on that game is refused naming them, and a trooper
line is refused for an ID kept for a name. A capture never matches a kept identity. Each roster sync moves a kept
identity onto the trooper of exactly that name once one is in the portal, whatever their status, as an Imported identity
(one query when nothing matches, its own transaction after the trooper write, covered by the run's `sync_runs` row and
logged). When that trooper already has an identity on the game, or another trooper holds the ID, it stays kept and the
list shows why. Admins see Kept identities on Game identities (name, game, kind, ID, gamertag, added by and when) and
can delete one with an optional reason (`kept_game_identity.removed`).

Fill in from game server: on a game whose interface is CRCON, the page can ask the game's servers which platform a
32-character ID belongs to and the player's current name (`get_player_profile`, read-only). The game's selected CRCON
servers are asked in order, oldest first, and the first that knows the player answers; a game with no selected server
asks the CRCON env server only when that server is its own. The platform maps to a kind only when the game asks for it:
steam to Steam ID, epic to Epic ID, xbl to Xbox ID, psn to PlayStation ID; any other platform is shown but sets no kind.
On the add form a button appears after a 32-character ID and fills in the kind and gamertag (nothing is saved until Save
identity). On a saved identity the button shows when its kind is not one the game asks for, a Steam ID that is 32
characters, or a console or Epic identity with no gamertag; it saves the server's kind and gamertag in one audited
update, and writes nothing when the server says nothing new or has not seen the player. Both are scoped like an identity
write and throttled (`platform-lookup`, 20 a minute per user, which also covers the import preview). The capture does
not record platforms or gamertags: its connection logs carry only a name and ID, and it makes no extra calls for this.

Gamertag: an identity may hold the player's current in-game name, for Xbox, PlayStation and Epic players whose ID tells
a leader nothing. It is shown under the ID as "Gamertag (from game server)" when a server gave it and "Gamertag" when a
leader typed it, is optional on the form for those kinds, and is part of the audit entry. It is display only: a player
can change it at any time, so attendance is always matched by ID, never by gamertag. Saving a new ID clears it.

Missing identity alert: a trooper counts as missing when they have no identity on the game their own unit plays (its own
or inherited, not retired), whatever ID kind; departed troopers, troopers placed on groups and units with no game are
left out. A leader (synced billet, acting lead or Admin; view as shows the target's) sees a top-of-page warning on Home
for their scope, naming the troopers by game. The section's roll call and the roster show the same warning at the top
and an icon on each affected row. Not dismissible; read-only, with a fixed number of queries. Each game in the warning
says whether its server is read automatically (the same `CaptureSources::isConfigured()` check the capture makes); for
a game marked by hand (such as Battlefield 6) gets no warning at the top at all, since nothing is missed there: only the
icon on each row stays, and its label says attendance on that game is marked by hand.

Above battalion level: Home leaves out both leader warnings (missing identities, no practice slot) for a leader whose
commands hold no battalion or unit below one, such as the regiment or Regimental HQ and its staff departments. The
units are the ones the active view as anchors to (the topmost units of its scope; a previewed Admin counts as above),
else the leader's own commands (billet, acting lead, or the billet held while acting as someone). An Admin with no
command of their own does not see them unless viewing or acting as someone at battalion level or below. The roll call
and roster banners are about the page's own unit and stay.

The ID is checked against the shape of its kind when it is saved: a Steam ID is 17 digits starting 7656119, an Epic ID
32 characters of 0 to 9 and a to f (stored lower case, as the game server reports it), an EOS ID 32 characters of 0 to
9 and a to f starting 0002 (stored lower case; Hell Let Loose: Vietnam asks for it, and it differs per game, so it is
never a shared account). Other kinds, such as Xbox ID, PlayStation ID or
Arma's Player ID, take any value. The hint under the ID field says what the chosen kind looks like. An identity saved
with the same ID and kind it already has is not checked again, so an older one that does not fit its kind can still be
saved; changing its ID or kind checks it. IDs are stored without hidden characters (zero-width spaces, direction marks
and the like), normalised and trimmed; a value with nothing left is refused. An identity holds no player name (#174):
matching is by ID, so the page, Settings, Games and the replace question on the roll call show the ID. Player names stay
where they describe what a game server saw (captured players, unmatched players, dismissals). A new or changed Steam ID
(on one game or on every game) is looked up with Steam's Web API (ISteamUser/GetPlayerSummaries, key in
`STEAM_WEB_API_KEY`); an ID Steam has no account for is refused with "Steam has no account with this ID." With no key,
or Steam unreachable or slow (a few seconds), the ID is saved unchecked. Only kinds that are a Steam account are
looked up, and an ID a game server reported is not. Linking an unmatched player from the roll call takes the ID the server
reported as it is, saved as the first of the game's kinds whose shape it has (an Epic ID as an Epic ID), or as the
game's default kind when it fits none.

Shared Steam and Epic accounts: when the chosen kind is a Steam ID or an Epic (EOS) ID, the form offers "Link to every
game", naming the other games it covers. One audited action then writes an ordinary identity row on every active game
that asks for that account (matched by the kind's name, so "Steam ID" and "SteamID64" are one account), a game with no
server feed included, since an identity also helps marking by hand. It is all or nothing: if the ID belongs to another
trooper on any of those games, or the trooper already has a different ID of that account on one, nothing is written and
the error names each trooper and game. A game where the trooper already has that same ID is left as it is. Each identity
records how it was made (Typed, From account, or From rollcall for a link from an unmatched player); the page and the
audit log show it. Removing one game's identity removes only that row. "Remove <kind> everywhere" (such as "Remove
Steam ID everywhere"), offered when the same Steam or Epic ID is linked on more than one game for the trooper, removes
every identity of theirs with that ID and account after a confirmation naming each game, however each was made. On Settings, Games, a game that asks for a Steam or Epic ID shows an Admin "Apply
existing Steam links" (or Epic) with how many troopers it would link: one click links each trooper whose account is
already on another game, audited, and it never runs on its own. It only adds rows, never changes one: a trooper already linked on that game, one with two
different IDs of that account elsewhere, or one whose ID another trooper holds there, is left out.

### Airframes and vehicles on the roll call

A platoon's leadership, or anyone commanding a unit above a section, keeps a list of approved airframes or vehicles on
the unit roster's Admin tab (`airframe_lists`, `SetAirframeList`, audited `airframe_list.set` / `airframe_list.removed`).
A section uses the nearest list up its chain (`SectionAirframes::effective()`); a section has no list of its own. Where
a section has a list, its leaders and anyone above them pick one per trooper on the roll call's post step
(`trooper_airframes`, one row per trooper kept across moves, `SetTrooperAirframe`, audited `airframe.set`). Only a name
on the section's list can be picked; a name later taken off the list stays on the troopers who have it until changed.

Roll call templates print the pick with `{{airframe}}` or `{{vehicle}}` (the same value) inside `{{#troopers}}`, the
list's word with `{{airframe_label}}` (Airframe or Vehicle), and `{{#airframes_shown}}` is set only for a section that
has a list. The ICS message has `{{airframe}}` and `{{vehicle}}` too.

### Aviator callsigns

A trooper's aviator callsign belongs to an AO, the game their primary unit plays (`trooper_callsigns`, one row per trooper
per game, so a trooper with wings in several AOs keeps one in each, across transfers and a company turning into a
battalion). The AO's staff, whoever commands the unit that sets the game (`ScopeResolver::commandsUnit()`), so its HQ,
anyone above it and Admins, set it on the trooper's page with the story of where it comes from or an "Unknown" tick
(`SetTrooperCallsign`, audited `callsign.set` with the callsign but never the story's words). Only they receive the story;
everyone else who sees the trooper gets the callsign. A callsign asks for an Aviator or Aircrew badge earned in the AO's
game (read as `{{qualification}}` reads it), unless the HQ ticks the override (`wings_override`). Roll call templates
print it with `{{wings_callsign}}` inside `{{#troopers}}`.

### Skill badges on the roll call

`{{qualification}}` in a roll call template prints the image of each trooper's skill badge, and `{{qualification_name}}`
its name. The badges come from the awards on the milpacs, read from the full Cav roster once a day
(`portal:sync-qualifications`, `SyncQualificationsHandler`) into `trooper_qualifications`; only the badges in
`QualificationBadge` are kept. An Admin can queue a read at once with Read skill badges now on Settings > Roster sync,
which also shows when the last read finished. A bare `[img]{{qualification}}[/img]` shows the badge 60px wide
(`QUALIFICATION_WIDTH` in `bbcode.js`), since the milpac images are large; an `[img width="..."]` of the template's own
wins. Image in the editor's toolbar writes the 60px width into the template.

- Which badge: the trooper's MOS picks a ladder (aviation 15A, 153A, 155A, 155F, 15T: Master, Senior and Army Aviator,
  then the Aircrew badges; armor and cavalry 19A, 19C, 19D, 19K: Cavalry Spurs; medics 67A, 68W: Combat Field Medical, then
  Expert Field Medical), and the highest badge held is shown. Any other MOS shows none. Awards are matched by their name
  on the milpac (Senior Army Aviator Badge, Master Army Aviator Badge, Combat Field Medical Badge); the shorter names the
  wiki uses are accepted too.
- Which game: a badge counts only in a section that plays the game it was earned in. The award's citation names the
  game, or else the milpac records dated the day of the award do ("Passed DCS Ground School Evaluation"). When neither
  names a game, the badge counts.
- The image is the one Cav serves for the award, kept only when it is an https address on 7cav.us.

### Unit patches

Each unit can have a patch (#757), kept by the portal and shown from one public address, `/patches/{unit}.png`: the
unit's own patch, or the nearest one above it, and 404 when there is none. `{{patch}}` in a roll call template prints it
as an image, and the wiki and the forum can show the same address.

- Who may change one: whoever commands the unit (its command team, the command above it, and Admins), on the roster's
  Admin tab. Never in a view-as preview. Saved as `unit.patch_saved`, removed as `unit.patch_removed`.
- What is taken: a still PNG, JPEG or WebP, up to 2 MB and 2000 pixels on a side (4 million pixels in all). The type is
  read from the file's bytes, never its name or the type the browser sent. SVG, GIF, animated PNG and WebP, and anything
  else are refused, and a file whose header declares more pixels than that is refused before it is decoded.
- What is kept: never the file itself. The pixels are decoded and drawn onto a new canvas 100 pixels high (no wider
  than 300), and that canvas is saved as a new PNG, so metadata and anything hidden in the file are gone. It is stored on
  a private disk under a random name and only ever served through the patch route, as `image/png` with `nosniff` and a
  policy that runs nothing, with no cookie, cached for an hour.
- Uploads are limited to 10 a minute per person.
- The wiki import (`php artisan portal:import-wiki-patches {admin} [--dry-run] [--replace]`, Admins, once) reads each
  company's page on wiki.7cav.us (`Charlie_Company_C/2-7`) and ties an order-of-battle row to each unit by an image named
  after its designation (`1-1-C-2-7_1026.png`), else by its nickname. It fetches only wiki.7cav.us `/images/` files,
  follows no redirect, gives up after 15 seconds and reads at most 2 MB an answer. Each image goes through the same
  checks and redraw as an upload, audited as `unit.patch_imported` with the Admin as actor. A unit that already has a
  patch keeps it unless `--replace`.

### ICS

The ICS page (Leadership, ICS) helps a section send its welcome message to each new trooper and keeps track of who has
had it (asked for by B/2-7 in the October 2026 test). It opens on the viewer's own section; leaders of a platoon or
above pick any section in their scope, and a section outside it answers 404.

- The messages (06DEC26): templates like the roll call's, in three kinds: for a new trooper, a re-enlistment and an
  incoming transfer (`ics_new_trooper`, `ics_reenlistment`, `ics_transfer`). They are written on the Templates page's ICS
  tab with the same editor (visual and Source modes, code picker, preview with a sample trooper), versions, regiment
  default, company templates and section templates, and the same rules for who writes which. The codes are filled in per
  trooper: `{{display_name}}`, `{{name}}`, `{{rank}}`, `{{rank_short}}`, `{{unit}}`, `{{unit_name}}`, `{{nickname}}`,
  `{{sender}}` and `{{from_unit}}` (where a transfer came from, empty otherwise); an unknown code, an empty message or
  one over 10,000 characters is refused. A section uses its pick of each kind (on the ICS page, `template.picked`), else
  the company default, else the regiment default. A message saved on the first ICS page was moved into the templates.
- How a trooper arrived decides which message they get, read in this order: a **re-enlistment** when the roster sync saw
  them come back to a serving roster after leaving (`troopers.returned_at`, recorded from 06DEC26) no more than a week
  before their placement here began; an **incoming transfer** when the placement history has them in another unit just
  before this section; otherwise a **new trooper**. The row says "Re-enlisted 03DEC26", "Transferred in 02DEC26 from
  2/2/B/1-7" or "Joined 01DEC26", with what decided it on hover. A re-enlistment from before 06DEC26 is not known.
- The list: every trooper placed in the section, new ones (arrived in the last 30 days) who have not had it first. Each
  row has Copy message (the filled-in text), Open forum PM (a new conversation to the trooper with the title "ICS:
  {section}") and Mark sent. A mark is per trooper and section, so a trooper who moves to another section shows as not
  sent there. Marked as `ics.marked_sent`, taken back as `ics.unmarked`.
- The portal sends nothing itself unless Send PM is switched on: the leader sends the forum PM.
- Send PM (Epic 11, sent as the leader since 15DEC26): off unless `FORUM_PM_ENABLED` is true and `FORUM_PM_API_KEY`
  holds a forum super user key with the conversation scopes. Each call sends `XF-Api-User` with the forum account of the
  leader who pressed Send, so the PM comes from their own account. *Send PM* above the list lets a leader with the
  section in their write scope pick troopers, preview each message and, when sending one, edit it, then press Send. Not
  while acting as someone. A queued job (`SendIcsViaBotJob`) starts a forum conversation titled "ICS: {section}" with
  the trooper and whoever holds the section's SL and ASL billets at that moment. A PSG, PL or anyone above can turn on
  *Always add me to new ICS PMs* for a unit they command; it is kept per person and ends when they no longer command
  that unit (reassigned or discharged), audited `ics.auto_add_ended`. Invites are closed; the sender can invite, and
  leaders not on it get *Join the PM*. On success the trooper is marked sent by the sender, with *Open conversation*.
  One portal PM per trooper and section unless the first failed; a trooper marked sent by hand is not sent one. Only a
  request that never reached the forum is retried (up to 4 tries), so a trooper is never sent it twice; anything else
  fails with the reason on the row. A trooper with no forum account shows "No forum account". A leader may send 60 an
  hour. Audited: `ics.bot_queued`, `ics.bot_sent`, `ics.bot_failed`, `ics.bot_joined`, `ics.auto_add_on`,
  `ics.auto_add_off`, `ics.auto_add_ended`.

### Staff practices

Staff (troopers placed on an HQ node, or in a staff department such as S6) are on no section's roll call. ELOA,
Reservists and New Recruits are groups but not staff. On a staff member's milpac page, "Section practices attended"
lists the section practices they attended, newest week first; the roster does not repeat it.

- Add one: the section (any section of the regiment with troopers in it) and the Cav week (this week and up to 11 back, never before the
  week floor; the server refuses an older week too). One entry per staff member per section per week. A practice holds
  one entry per trooper of either kind, staff or guest: a trooper listed there as a guest before they moved to the
  staff is told so, and a trooper with a staff entry who has since moved into a section cannot be added there as a
  guest, with the refusal saying where the other entry is. Who may is in
  [permissions.md](permissions.md#staff-practices). Each entry says who entered it; one the staff member entered
  themselves reads "Self-reported by".
- Game server: when a practice capture sees a staff member through a linked game identity, the practice is listed as
  "Seen on the game server". The capture keeps them on that practice's own record of who it saw, as it does every
  linked trooper from elsewhere; it credits nobody. A capture over a practice's slot hour means they were on the server
  during that hour; one over the week so far (a section with no slot) only that they were on it that week. A practice
  with an entry shows the entry.
- Remove one: the same people. A game server sighting cannot be removed by hand. An entry on a section that had no
  practice that week creates one; removing the last such entry removes it again when nothing else is on it (no mark,
  signature, guest, capture, or posted or confirmed roll call), so it never keeps an Admin from deleting the section.
- Lock: once the HQ the staff member was placed on that week has sent its weekly report for it, that week's entries no
  longer change. It goes by where they were placed that week (the placement history), not where they are now, so a
  move afterwards neither opens nor locks a week; a week they spent in two units is locked by either. A staff
  department sends no weekly report, so its weeks stay open.
- Lock: once the staff member has sent their own staff report for a week (see below), that week's entries no longer
  change either, from anyone.
- An entry lists the staff member beside the host section's guests (see "Roll call"), shown only: it never puts them on
  the host's roster, never counts in its numbers, reports or JSAM counts, and gives no makeup. Adding and removing are
  audited.

### Staff report

Platoon, company and battalion HQ staff attend at least one section practice a week, preferably in their own unit,
and each files their own weekly staff report saying whether they did and which. "Staff" here is a serving trooper
placed on a platoon, company or battalion HQ node (the PL, PSG, CO, XO, 1SG, the battalion command team and anyone
else placed there, ACD included). Regiment HQ, staff departments, ELOA, Reservists and New Recruits file none. It is
not a line in the unit's report. It replaces the regiment's Weekly Staff Report and Weekly Battalion Report forms.

- Where: "Staff report" in the sidebar for platoon, company and battalion HQ staff opens
  `/staff-report/<trooper>/<week>` for the running week, always; the arrows move between weeks. While the week before
  is still owed (they filed one for it, it is not sent, and their LOA did not cover it) their own page says "The
  report for <week> is not sent." in red with "Open <week>", the notice the unit report page shows. Home's reminder still
  opens the week that ended while its report is due.
- Filling it in: the week, its dates and the deadline sit at the top. The form asks one question at a time, with a
  row of numbered steps above it and Back and Next below; a step opens once every step before it is answered. First
  the accountability question as two large choices, Yes and No. Yes moves on to "What was it?": "Section practice" or
  "FTX" on a platoon or company HQ; "Section practice", "Operation", "Class" or "Other official event" on a battalion
  HQ. Then its details: for an SP or an FTX the sections under the HQ (the platoon, the company, or for battalion HQ
  staff the battalion; the send refuses any other), in order of battle (company letter, then platoon, read from the
  callsign) under a platoon heading, with a search. When the list spans more than four platoons, every
  platoon but the staff member's own starts collapsed and opens on a click; a search opens them all. Only sections that play the HQ's game are offered (the unit's game, inherited down the tree): an HLL
  HQ sees HLL sections. A section, or an HQ, with no game on its chain is never left out for it. An SP needs one or
  more sections, each a practice whose time has passed that week (its hour is over), marked held or not. Each section
  shows its state next to its name: "Held", "Not marked yet", "Marked not held" or "Hasn't happened yet". A practice
  still to come is greyed out and cannot be ticked, as is a cancelled week, or a section with no practice time unless
  its practice is confirmed held; one ticked already (an entry) can be unticked, and holds the send back until it is.
  The send refuses such a pick by name (`not_over`); an FTX's sections are not checked. Reports sent before the rule
  are not rewritten. A sent SP report that claims a practice the section confirmed as not held (or cancelled), before
  or after the send, shows "Conflicting information" with a line per section ("<name> reports attending <section>'s
  practice, but the section marked it as not held."), on the report page and on its overview row. It only flags the
  report: what it met stands as sent. An FTX, an operation, a class or an event needs its name (up to 120 characters) and its date, a day
  in that Cav week; an FTX's sections are optional, the others take none. Then the presence question, for every level:
  "Public server hour", "Office hour" or "I did not", required on every send and edit. An office hour needs its date, a day in that Cav week, and a short note
  (up to 200 characters), and is never checked. No to accountability goes straight to presence. The last step is "Notes": free-text notes (up to 1000 characters) and other
  events attended (up to 500), optional for everyone. A summary card beside the steps (under them on a phone) reads the
  answer back as it will be sent, shows each picked section as a chip that removes it, says what is still missing, and
  holds "Send staff report". When the Notes step was never opened, Send first asks "Send without notes?" with
  "Send anyway" and "Go to Notes". Which HQ level the report is for (platoon, company or battalion) comes from the HQ and is
  never asked. The week's staff practice entries are ticked already, each saying who entered it, and the form then
  opens on the sections. A practice the game server saw them at says "Seen on the game server" and is never ticked
  for them: the capture reads the whole Cav week, so it only says they were on the server.
- Sending: from the start of the Cav week; the running week goes to the HQ they are on now. Only the staff member, signed in as themselves, sends it. Nobody sends it for them, Admins included, and
  never through act as or view as. It is due when the unit reports are, 2359Z on the Saturday after the week. Until
  then they may send it again with a reason ("Edit report", audited as `staff_report.edited`): the row is rewritten,
  the version it replaces is kept and listed under "Earlier versions", and its row on the reports sheet is overwritten.
  After the deadline it is locked, unless a leader above approves a request to edit it (see "Request edit"). The type,
  the name and date, the presence answer, the office hour's date and note,
  other events and notes are frozen with it. Reports sent before (an office hour or an FTX as a battalion's
  accountability) read back as sent. The sent report reads back with a check and when it was sent; once it can no
  longer be edited it shows Request edit instead. There is no draft: the picks stay
  on the page until it is sent.
- What sending writes: the staff report, and the week's staff practice entries set to exactly the practices picked
  (an entry for a section not picked, one a leader entered on the milpac say, is taken off, and the page warns before
  sending). "No" is a sent report with no practice, and takes off the week's entries. A guest entry from before they
  joined the HQ stays as it is. Each pick lists them on the host's roll call as a staff guest (see "Roll call"). Sending is audited as `staff_report.sent`, and each entry it takes off as `staff_practice.removed`,
  naming who had entered it.
- Game server check: sending a section practice report compares it with the game server's presence data and freezes
  the result on the report. When at least one picked practice was captured that week and none of the picked captures
  saw the staff member through a linked game identity, the report is still sent but carries a red "Self-report
  conflicts with CRCON data" (the capture system of the section's game: CRCON for Hell Let Loose, BattleMetrics or
  Nightwatch for others, "game server" when the game has none). When no picked practice was captured it reads "No
  CRCON data" and is never flagged. "No" and the named types are not checked. The check shows on the sent
  report, on the staff reports overview row and on the unit report's staff panel, and later captures do not change it.
- Public server check: a public server hour is compared with the game servers an Admin selected and marked public for
  the HQ's game, reading the staff member's linked game identity over the whole Cav week (so far, while it runs) and
  summing the minutes across those servers. 60 or more is confirmed; under it is a conflict, also when one of the
  servers could not be read, and reads the minutes found ("43 minutes of server data"), which are frozen with it.
  With no public server, no linked identity, or no server readable (a server that only knows who was seen counts as
  unreadable) it says why, from a reason frozen with it: "No game server data: no public server is set up", "No game
  server data: no game account linked for {name}" or "No game server data: the public servers
  couldn't be read this week". A report checked before the reason was kept reads "No public server data". It is frozen at send, never blocks it, and shows where the game server check does.
- The HQ's own weekly report does not lock it: a PSG still sends theirs after their platoon's report went. Once sent,
  that week's staff practice entries are locked.
- Past weeks: a week that has ended goes by who was on the HQ when it ended, from the placement history. A staff member
  who has since moved into a section still sends the past week's; someone who joined the HQ after it ended has none
  for it. The HQ staff panel on a past week's report keeps someone who has left the Cav since when they were still
  serving as the week ended, or sent their report for it. Weeks before the week floor open read-only.
- Who reads it: the staff member, whoever reads the unit above their HQ (its command and the chain above, a staff grant
  there, an overseer or the Regimental HQ read), and Admins. A peer on the same HQ (a PL and their PSG) does not. See
  [permissions.md](permissions.md#staff-report).
- Game server check: a reader (never the staff member about their own report) sees a small warning icon, with a
  tooltip, on the overview row, the HQ staff panel and the report page when the practice capture disagrees with a sent
  report: a section whose practice they reported was captured that week and the capture did not see them, or a captured
  practice that week saw them (through a linked game identity) at a section they did not report, all of them when they
  answered No. A practice with no capture says nothing, and a named type (FTX, operation, class, event) is never compared. The overview
  reads it for every row at once.
- Staff reports overview (`/staff-reports?week=<date>`): for anyone who reads some HQ staff's reports, the sidebar item
  reads "Staff reports" and opens this page instead of "Staff report". It opens the running week (on it, staff who still
  owe the week before's report are marked "Last week not sent", with a count and a link above the list), with
  arrows between weeks, and lists every platoon, company and battalion HQ staff member whose report the viewer reads,
  grouped by HQ down the tree, each with billet, status ("Sent", "Not sent yet", or "Not due yet" for the running
  week), what they attended (SP and sections, or an FTX, operation, class or event with its name and date), their
  presence, other events, notes, "1 SP met" or "Missed" (the named types count), and the sheet marker. The whole row opens their report
  (it tints on hover); by keyboard the name is the link, with a focus ring. Filters
  narrow it to "Not sent" or "Missed", each with its count. On a phone each line stacks into a card. A battalion HQ's staff are read by regiment
  command and Admins. Each HQ lists who was on it when the week ended,
  as the HQ staff panel does, its command team first (CO, XO, then the senior NCO; PL, then PSG). The viewer's own report, when they file one that week, sits on top (and in its HQ too) with "Send your staff
  report" while it is not sent. A PL or PSG, who reads only their own, keeps "Staff report" and gets a 404 here. Read
  only. In view as it shows what the target would see, without an own report.
- Unit health: the overview, and a reader's view of one report (never the staff member's own page), show a panel for
  the HQ's unit that week: its sections' SP attendance and roll call rate (the KPI window, the same numbers as Home and
  the roster), how many are in roll call of its headcount, the at-risk count, and how many of the HQ's staff sent a
  report that keeps to the one practice rule, each with a sparkline of the last 8 weeks (a week with no data is a gap).
  The overview shows one HQ at a time, the first listed to start with, with a link per listed HQ to switch
  (`?hq=<id>`); an HQ the viewer does not read falls back to the first. Its queries do not grow with the unit.
- Reports sheet: when the env names a Google Sheet (`GOOGLE_SHEETS_REPORTS_SPREADSHEET_ID`), each sent report is
  appended to it as one row by a queued job (`PushStaffReportToSheetJob`, up to 5 tries), in the column order the old
  Google Forms left: platoon and company reports to the staff tab, battalion reports (ACD's billet in "ACD Billet") to
  the battalion tab. The push never blocks or fails the send. The report page and the overview say "Sent to the sheet"
  once it is there, or "Not sent to the sheet yet" while the sheet is set up and the row is pending. Without the env
  key nothing is pushed and no marker shows. See [operations.md](operations.md#weekly-staff-reports-and-google-sheets).
- Master report sheet (#185): when the env names S6 HQ's endpoint (`MASTER_REPORT_SHEET_URL` and
  `MASTER_REPORT_SHEET_API_KEY`), each sent staff report, and each sent section report, is posted to it as one record
  (`battalion`, `staff` or `section`) by a queued job (`SendToMasterReportSheetJob`, up to 5 tries), and the Google
  Sheets copy above sends nothing. The markers read the same. A report sent again unchanged is not posted twice; an
  edited one is posted as its new version. `portal:send-to-master-sheet` sends those that never went. See
  [operations.md](operations.md#reports-to-the-master-report-sheet-s6-hq-endpoint).

## Tutorial

A hands-on tutorial: the portal itself, on practice data, where nothing counts. Started with **Start the tutorial** on
the docs home (the Getting started tutorial card). It looks and works exactly like the portal (same pages, buttons,
checks, messages, layout and theme toggle). Only the data and the consequences differ.

- Look: a solid blue frame (`--changelog`) round the whole portal, a blue bar at the top ("Works like the portal, with
  practice data. Nothing you do here counts.") with the step dots, the step, **Start over** and **Exit tutorial**, and
  the blue Cav shield as the tab icon (`public/tutorial-icons/`, not `public/tutorial/`, which would shadow the `/tutorial` route).
- Coach card, bottom right: the step's instruction, a checklist that ticks itself from what the person did, a note,
  **Back** and **Next step**, which stays disabled until every checklist item is done, with **Skip** beside it until then. The card reads the steps again every 4 seconds, as roll call marks save without a page
  visit. A finished step ticks the matching step of the Getting started guide list (`useTutorialProgress`).
- What to do next is shown in the tutorial blue: a filled button, a soft tint on a tab or a roll call step, an outline on
  anything else. Off the step's pages it is the sidebar link. Roll call points at each roll call step's tab while another
  step is open; Reports points at the unit's row on the roll-up, then Open report; the roster at Demo.K's row, then
  Open milpac.
- Steps by who the person is for real, read once at the start: roll call (signature, mark, confirm, roll call posted)
  and the weekly report for anyone who leads a unit and Admins; the staff report for platoon, company and battalion HQ
  staff; the roster with its Strength tab and a milpac for everyone; Org structure and the Audit log for Admins.
- Practice data: a fixed practice battalion 9-7 (Practice Regiment 9CAV, Alpha Company A/9-7, 1st Platoon 1/A/9-7, 1st
  and 2nd Section) with made-up troopers (Practice.L, Sample.R, Demo.K, Mock.T on leave, Trial.B and others), four
  weeks of sent reports, this week's practice already seen on a practice game server, and Demo.K unsigned and unseen.
  HQ staff were seen at both sections' practices this week, and a public server hour shows 75 minutes of practice
  server data (`PracticePublicServerHour`), so their staff report is backed up as the real servers would back it up.
  Two maintainers, Laui.M and Grayson.J, serve in it as ordinary troopers in every copy (approved). No other real
  member. The person is placed in it at their own echelon, under their own name: a Section Leader leads 1st Section,
  a Platoon Leader 1st Platoon, HQ staff sit on that HQ, an Admin keeps Admin.
- Private: each person has their own practice copy. **Start over** replaces it with fresh data. **Exit tutorial**
  removes it and goes back to the guides home.
- A second tutorial, Fixing problems (`TutorialTrack::FixProblems`, `track` on `POST /tutorial`), for anyone who leads a
  unit and Admins, started from its own card on the guides home. The practice week has CPL Sample.R not seen (mark
  Make-up complete), PFC Model.G of 2nd Section at 1st Section's practice unseen (add as a guest, which writes their
  make-up), PVT Trial.B who asked for a make-up and missed (1st Section's report waits on the confirmed practice, his
  reason and his make-up answer), and, for a Platoon Leader and above, 2nd Section's report not sent (copy the reminder,
  open its roll call). Copying leaves nothing on the server, so that item has a `click` selector and is ticked in the
  browser for the tab. Start over keeps the tutorial being run.
- Not in the tutorial: View as and Act as (refused while it is on; the start is refused while either is on).

### How the isolation works

The tutorial does not filter real data. It swaps the database and every way out for the whole request, so a leak
would have to get past the swap rather than slip through a missed check.

| Layer | What it does |
| --- | --- |
| Practice copy | One SQLite file per person, `storage/app/tutorial/user-{id}.sqlite`, copied from a migrated template (`template-{hash}.sqlite`, one per set of migrations). The path comes only from the signed-in user's id. |
| `RunInTutorial` middleware | While the session's tutorial flag is on (`TutorialSession`, bound to the user id), enters the sandbox right before route model binding (middleware priority), so every read and write of the request after that goes to the practice copy. The signed-in user is swapped for their copy in the practice database. Checks first, on real data, that the person may still be signed in. |
| `TutorialSandbox::enter()` | Sets the default database connection to the practice copy and puts a guard on the real connection that throws `RealDatabaseTouched` on any query. Swaps the bus, queue, mail and notifications for Laravel's fakes (jobs such as the staff Sheet push and Drive upload are dropped), answers every Saloon connector (forum, Cav, CRCON, BattleMetrics, Nightwatch, Steam, Google) from a global mock with a 503, makes Laravel's HTTP client refuse stray requests, and points the cache at a fresh array store. `leave()` puts it all back when the request ends. |
| Session and cache connection | The session and the database cache use their own connection, `portal_state`, a copy of the default one (`AppServiceProvider`), so the session can still be saved while the real default connection is guarded. Nothing else uses it. |
| Audit log and activity log | Written by the same code as always, to the practice copy. The Admin step shows them there. The real logs get nothing. |
| Start, Start over, Exit | `TutorialController`, outside the sandbox: reads who the person is, builds the copy (`PracticeWorld`, run inside the sandbox) and sets or clears the flag. Entering is a session flag, like view as, and is not audited. |

Tests in `tests/Feature/Tutorial/TutorialSandboxTest.php` prove the real tables and audit log stay unchanged, the guard
throws, jobs and connector calls go nowhere, one person cannot see another's copy, exit restores the real portal, and
the step list per echelon.

### Video walkthrough

Docs home shows leaders (not readers who lead nothing) a two minute video of one section leader's week, from Home to
the sent weekly report: **Watch a leader's week**, with its chapters to jump to and every caption written out under
**What the video says**. It has no sound; the captions are in the picture. Each tutorial step links it from beside the
step list (**Watch it as a video**, to `/docs#walkthrough`).

It is filmed by a script, not by hand: `tests/walkthrough` drives the hands-on tutorial as SGT Narrator.S, a made-up
leader, so every trooper on screen is a practice one. Film it again when a screen it shows changes (see
`tests/walkthrough/README.md`). The video, its poster and its chapter list are `public/guide-img/walkthrough/` and
`resources/js/lib/walkthrough.json`.

### Did this answer your question?

Every guide and tutorial step ends with **Did this answer your question?** and **Yes** / **No**. No also opens the
feedback link S6 set (`DOCS_FEEDBACK_URL`), or says to open a ticket with S6 when none is set. Each answer is logged with
who gave it and when (`guide_feedback`, only ever added to). Pressing the same answer again is not logged; a changed
answer is. Nothing is logged during a view as, or while an Admin
acts as someone.

Admins see an **Answers** box under the buttons on every guide: each answer's share of the people who answered, with
the count, such as "Yes 90% (9)" and "No 10% (1)". Each person counts once, by their latest press. **Who answered**
opens the log for that guide, newest first (the last 100 answers). Nobody else is sent the figures or the log.

## Changelog

- `/changelog`, under Help in the sidebar, for everyone signed in: what changed in the portal, written by hand, never
  pulled from git. Dates (Zulu days, shown as forum dates with a capital month like 30OCT26) are listed newest first, each with its entries
  as a compact list. An entry is one line of text (up to 300 characters). One with additional information (Markdown, up
  to 2000 characters, shown with any raw HTML stripped) has a chevron that opens it; it starts closed.
- The page has two columns, stacked on a phone with Major changes first. Major changes lists only the entries flagged
  major. Full changelog lists every entry, major ones included with a Major badge, and starts collapsed unless the
  viewer opened it before; that choice is remembered in the viewer's browser only (localStorage), and the page works
  without it.
- Technical entries are behind-the-scenes and security work (CI, tests, dependency updates, refactors, infrastructure,
  security hardening). An entry is never both major and technical. They never show under Major changes. Whether anyone
  but the editors gets them is an Admin setting on the changelog page, **Make technical and security items available to
  everyone**, in a popover behind the gear button (**Changelog settings**) in the page header, shown to Admins only, off by default and stored on the changelog's state row; changing it is audited as
  `changelog.technical_setting_changed`. While it is off, the server does not send technical entries to anyone but the
  editors. While it is on, the filter bar has a **Show technical and security items** tickbox, off by default and
  remembered in the viewer's browser (localStorage); ticked, technical entries show inline with a muted Technical badge.
  The editors always see them, marked, with no tickbox. Technical entries do not light the sidebar dot for anyone but
  the editors.
- A filter bar above both columns has single-select chips: All, Major, Added, Changed, Fixed, Removed, Security, and
  Technical while technical entries show. Added to Security match the patch-notes tag the entry's text starts with
  ("Fixed: ..."). The filter applies to both columns and is remembered in the viewer's browser (localStorage); without
  storage it starts on All. An entry whose text starts with "Security:" gets a Security badge, styled like Major, with
  its text unchanged. The header shows "N changes recorded since 24OCT26": the entries this viewer can see, whatever
  the filter, and the first date.
- The sidebar shows a dot on Changelog while an entry was written after the viewer last opened the page. Opening it
  clears the dot, but not during a view-as preview or while someone acts as the viewer.
- Only the changelog editors (`changelog_editors` in `config/portal.php`, matched without case), signed in as
  themselves, write it. **Add** takes one date (today in Zulu by default) and up to 50 rows at once, each with a tag picker
  (Added by default, Changed, Fixed, Removed, Security; saved as "<Tag>: <text>", a tag typed into the text is kept and
  not doubled, and Edit splits an entry's tag back into the picker), a
  **Major change** tickbox (off, so the entry is full changelog only), a **Technical** tickbox (ticking one clears the
  other; a technical or Security row shows the hint "Say what was fixed, not how it could be abused.") and an optional **Add additional information**
  tickbox; Enter in a row adds a row below it. A tickbox at the start of each row (shift-click ticks a range) and a
  **Select all** tickbox above them pick rows to change together: a bar shows the count, a **Set type** picker, **Mark
  major** / **Unmark major**, **Mark technical** / **Unmark technical**, **Remove** and **Clear selection**. The usual
  rules hold per row: Mark major skips Security rows and says how many it skipped, and Unmark technical leaves them
  ticked. The selection is only in the dialog; saving is unchanged. Each entry can be edited or
  deleted on its own (delete asks to confirm, with a reason). Bulk import takes pasted Markdown: a `## YYYY-MM-DD`
  heading per date, a `- ` bullet per entry, and an indented block under a bullet as its additional information. A bullet that starts with `[major]` (any case) is
  flagged major, and one that starts with `[technical]` (any case) is flagged technical, the marker dropped; both on
  one bullet is a line error (text
  after the date on the heading is taken as the first entry). It previews the result with any errors, can skip entries
  whose date and text already exist, and saves them in one batch. **Export** (editors only) downloads every entry as
  Markdown in the import's shape, each change ending with its id (`- [major] Added the roster. {#42}`). Importing a line
  with an id updates that entry in place (same id, same `created_at`, so it does not show as new and does not clear the
  "Changelog outdated" bar on its own); a line that already reads the same is left alone, an id no entry has (or one
  given twice) is refused with its line number, and a line without an id is added as before. The preview counts new,
  updated and unchanged lines, and the notice after an import says the same. An entry's text may italicize a feature
  name with `*Act as*` or `_Act as_` (`**bold**` too); the page renders only that emphasis, with everything else escaped
  as text, and audit labels and the delete dialog show the text without the asterisks. Writes are audited as `changelog.created` (one per
  added batch), `changelog.updated`, `changelog.deleted`, `changelog.imported` and `changelog.outdated_dismissed`.
- **Delete all** removes every entry after a confirm that states the count ("Delete all 265 entries? You can restore them
  for 72 hours."). The entries are only marked deleted (`deleted_at`), so they leave the page, the sidebar dot and the
  import's duplicate check at once. For 72 hours the editors see a bar such as "265 entries deleted on 31OCT26 18:20Z.
  Restore until 03NOV26 18:20Z." with **Restore**, which brings every entry back as it was: same text, details, date,
  flags and order. A second delete all inside the window joins the pending one, so one restore brings back both and the
  72 hours start again. After 72 hours the entries count as gone, and `portal:purge-changelog` (hourly) removes the rows.
  Deleting one entry still removes it at once. Audited as `changelog.deleted_all` and `changelog.restored`.
- After each redeploy (a new asset build version) the editors see a bright blue "Changelog outdated" bar with "Add entry" and
  "Dismiss". Adding an entry, an import, or a dismiss clears it for both editors until the next deploy.

## Roadmap

- `/roadmap`, under Help in the sidebar: what is planned for the portal, laid out by month like a Trello board
  (decided 06DEC26). Admins (read only, while `roadmap_open_to_admins` is on), the roadmap editors and S6 HQ open it,
  signed in as themselves; everyone else, and anyone acted as or in View as, gets a 403 on the page and on every write
  route, and no sidebar link.
- A Topics (not planned) column first, then one column per month (`YYYY-MM`) from the earliest month anything is planned
  or an epic starts in (or this month) to the latest (at least five months on), at most 36 columns. The current month is
  marked. A card shows only its title and status: Idea, Planned, In pre-development, In development, Development
  finished, Live. A planned topic is never an Idea: moving or adding one into a month makes it Planned.
- Epics are big features (such as "S2 addition"), not single issues or fixes. Each has an optional start month and
  GitHub issue. A legend lists every epic and filters the board to its topics; in a month, an epic's name sits above its
  run of cards. Removing an epic keeps its topics, without an epic.
- Who does what (`RoadmapAccess`): the roadmap editors (`roadmap_editors` in `config/portal.php`, forum user ids, not
  usernames) add topics straight into a month, drag and reorder them (or set the month in the edit dialog), set their
  status, edit and remove any topic and edit and remove epics. S6 HQ (a serving trooper on one of
  `roadmap_contributor_billets`, the S6 1IC and S6 2IC) add topics, which land in Topics as ideas whatever month or
  status they send, and add epics. Admins only read. Cards do not open for anyone who cannot edit them; the editors get
  a pencil on hover. Every write needs the person signed in as themselves: never while acted as, during View as, or in
  the tutorial.
- Writes are audited as `roadmap.topic_created`, `roadmap.topic_updated`, `roadmap.topic_moved` (a move to where the
  topic already is writes nothing), `roadmap.topic_deleted` (optional reason), `roadmap.epic_created`,
  `roadmap.epic_updated` and `roadmap.epic_deleted`, all on the audited-writes throttle. A data migration seeded the
  starting board.

## Settings menu (Admins)

| Page | What it does |
| --- | --- |
| Org structure | Two cards: the chain of command (the regiment, its battalions including ACD and DEVCOM, and everything below) and the regimental staff (the portfolios, their departments and the holding groups, New Recruits behind "Show New Recruits"), each unit with its callsign (sister units' callsigns line up in one column; an HQ row keeps its own spacing), its lead (commanding billet holder, portfolio officer, DEVCOM's 1IC or acting lead, or vacant) and headcount. Line units with nobody in them or under them are hidden until "Show empty units" is ticked. ACD and DEVCOM also show under Reserve & Development Command in the staff card (1-7 under the Chief of Staff, 3-7 and 2-7 under Deputy Chief of Staff 1 and 2), and DEVCOM Staff under DEVCOM in the chain of command, as reference rows that open the unit where it really sits; nothing moves. Each battalion and the Reservists show who oversees them ("Oversight vacant" for a battalion with nobody, said together with a vacant lead as "Oversight & CO vacant" or "Oversight & HQ vacant"; a vacant lead alone reads "CO vacant", "PL vacant", "SL vacant" or "HQ vacant" when nobody stands in, and the stand-in is named only in the details panel, such as "Lead: MAJ Dread.M (XO, acting CO)", the first serving holder in order: CO, XO, SGM on a battalion, Commander, XO, 1SG on a company, PL, PSG on a platoon, SL, ASL on a section; display only, the stand-in gets no extra rights); the overseer reads that unit and everything under it, read only, while they serve. Admins can set, change or clear an overseer (reason required; only a trooper on the active duty roster). The roster sync removes an overseer who left active duty (ELOA, the Reservists, discharged), audited as System with the reason "No longer found on active duty roster (ELOA, discharge, etc.)". Admins can add units anywhere; for now only Admins add (the scoped rule, Regimental HQ staff any unit below the regiment including battalions and a leader or overseer inside their own unit at least two echelons below it, is kept behind the `portal.unit_add_scope` setting, 'admin' by default, 'leaders' to switch it on) (a button such as "Add a platoon under Alpha Company", or "Add a battalion" with nothing selected, opens an "Add a unit" dialog, apart from the details panel, one echelon below the selected unit: Echelon, then the parent read-only, then a pick of the ordinals still free under that parent, 1st to 9th for battalions, platoons and sections and A to Z for companies, gaps included; the name and callsign are derived from the pick and the parent's callsign as the import does, such as "2nd Section" 2/1/A/3-7 or "Bravo Company" B/3-7, shown read-only and derived again on the server, which refuses a taken one), rename, move and delete them (a moved unit rebuilds its callsign from its new parent and keeps its number or letter, and everything under it follows, so platoon 1/A/1-7 moved under G/1-7 becomes 1/G/1-7 and its sections 1/1/G/1-7; a name that was the derived one follows the new number, a chosen name is kept; a "Move" dialog lists what changes as a short list: the troopers that move with it, then each unit with its name, parent and callsign, such as "1st Platoon, Alpha Company 1/A/1-7 becomes 1st Platoon, Golf Company 1/G/1-7", and the units under it behind an "Its 2 sections" link with each callsign before and after; when the new parent already holds the callsign it says so, such as "Golf Company already has a 1st Platoon (1/G/1-7)", and offers "Swap the two platoons" (the unit there takes the moved unit's old place and callsign), "Renumber the platoon already in Golf Company" or "Give the moved platoon a different number" (letter for a company), the After rows following the option and the free number picked, the swap and the first renumber only when the unit there is in the Admin's write scope; the server derives and checks every callsign again under lock and writes the move and every renumber in one audited entry listing each callsign before and after, or nothing; the import from the Cav roster matches units by callsign, so a renumber Cav does not also make is undone in effect by the next import, which adds the old designation again; a unit with anything attached cannot be deleted; while the add scope is 'leaders', a leader who added a unit may undo the add for 60 minutes while it is still empty, from Undo on the confirmation message or Undo add with the minutes left in its details panel, refused once anything happened in it, audited as a delete with the reason "Undo of an add"; with adding Admin only nobody gets the undo, since Admins delete), run Import from Cav roster (it names a new DEVCOM battalion Development Command), set the game a unit plays by picking it from the Games list (any unit while no unit above it has one; every unit under it inherits it and shows its game locked in the details panel, such as "Hell Let Loose: Vietnam (from 2-7)"; a game set on a unit under one with a game shows there and can be cleared, and no new one can be set; a unit with units under it that have their own is refused, naming them, until those are cleared; Admins and Regimental HQ staff may change any unit's game, an overseer the games of the units they oversee and those under them, and DEVCOM's 1IC and 2IC those of DEVCOM and its units; the tree shows the game only on the row of the unit that set it, as a chip with its abbreviation such as "HLLV", with no nickname in the tree), set a free-text nickname on a unit such as "Jaegers" (shown, muted, after its name in that unit's roster header and on its rows in a company, platoon or section roster, such as "2nd Platoon 2/A/3-7 · Jaegers", never in the tree, a battalion or regiment roster or the unit picker; the details panel lists name, callsign and parent first, then Nickname, then Game), assign or remove an acting lead (reason required; only on a line unit below the regiment or a staff portfolio, such as a Deputy Chief of Staff's, whose commanding billet nobody serving holds, and never themselves; the form is hidden on a unit a serving billet holder or portfolio officer leads), picking the trooper from a search whose box then shows the picked name, and place a trooper the sync could not place. Staff groups list their members; ELOA shows each trooper's last line unit ("was"). |
| Staff grants | Grant a non-Admin user read access to a unit and everything under it, or revoke it, with a reason. Lapsed grants (holder no longer serving) are flagged. A grant can have an end date (quick picks for 7, 30 or 90 days, or any date): it either ends there for good (revoked automatically, audited, by the scheduled `portal:expire-staff-grants` every five minutes) or needs renewing by then (it stops working until an Admin renews it, by the same period or to a new date). It gives no scope from the moment its date has passed (after 23 59Z on that day). Each grant shows its status (Ends 30NOV26, Renew by 30NOV26, Lapsed since 02NOV26, Ended), and grants ending or lapsing within 7 days are listed first with a warning. Admins can change or clear the end date, with a reason. Every billet in the Regimental HQ Cav group, and the S6 1IC and S6 2IC billets by title (the lists are `admin_billet_groups` and `admin_billet_titles` in `config/portal.php`), makes its holders Admins by billet once an Admin approves it, while they serve and hold it, wherever they are placed. Staff grants lists everyone with access beyond their billet by person (grant holders, Admins by billet with a shield, Regimental HQ staff), searchable, with a dot on anyone needing a look (including the holder of an Admin billet waiting for a decision), the Admins and Regimental HQ first, then the grant holders with those due within a week first; one person's access opens beside the list, each grant a card with Renew, Change end and Revoke opening in place with a reason. The Admin billets entry under the people (with its waiting count) shows Admins by billet, which lists the approved billets with their holders and who approved them when, each with Revoke (a reason is required); Waiting for a decision above it lists the waiting and rejected ones to approve or reject, with a reason. A billet whose title or group Cav changes waits for approval again, shows the names it was approved as, and its holder is not an Admin meanwhile. A billet moved out of Regimental HQ, or an S6 billet renamed to another title, is marked and cannot be approved. Nobody decides on their own billet. Regimental HQ staff placed on the regiment read the whole regiment without a grant while their billet is still in Regimental HQ, listed among the people with that read under what their billet gives. The sidebar shows Admins how many billets wait. |
| Who can sign in | Every serving trooper checked against the sign-in rule, by the roster the portal holds now, with each role that lets them in (Admin, Admin by billet, leads a unit, acting lead, Regimental HQ, battalion HQ, staff grant, oversight, leadership billet by title, S6 HQ, HQ staff who send a staff report), and Admins by the flag with no serving milpac. Searchable by name or billet, filtered by who can or cannot sign in and by role. Above the list, the titles that count by name (`portal.admin_billet_titles` and `portal.sign_in_billet_titles`) with who holds each now, and a warning for a title nobody serving holds. Admins only, read only; says so when `SIGN_IN_REQUIRES_ROLE` is off. |
| Templates | Roll call BBCode templates. A company keeps named templates of its own, and the regiment default (edited by Admins only) shows in every company's list. A company's command (CO, XO, 1SG, the battalion and regiment command above, an acting lead of the company) and Admins can add a template, edit it, roll it back, switch it on or off for the company's sections, and make a switched-on one the company default. A section can keep named templates of its own the same way: choose the section under "Templates of" to list them; its command (SL, ASL, the platoon, company, battalion and regiment command above, an acting lead) and Admins can add, edit and roll them back, and only that section's roll call can use them. A section uses its leader's pick (one of its own, a switched-on company template or the regiment default), else the company default while it is switched on, else the regiment default, so a section always has a post. A platoon moved to another company gets copies of the company templates its sections used, owned and managed by the new company (named like "Training (from A/1-7)"), so its posts read the same and the old company's later edits never reach them; if the new company later switches a copy off, the roll call says which template the post now uses. A section's own templates move with it and are not copied. A non-Admin sees only the companies in their scope, opening on their own, and only the sections in their scope. Each save is a new version with a reason, listed with who saved it ("Hale.S for Pike.S" when an Admin acted as them, "Hale.S acting as Company Commander A/1-7" when an Admin held the billet); any older version can be activated again. The preview fills itself from the company's first section in your scope (sample data when there is none), or any other section you pick. The editor has a Visual mode (formatted text, each code a chip that cannot be half deleted, the trooper loop a marked block of rows, a toolbar for bold, italic, underline, size, colour, centre, a divider line, link, image, a trooper table and its columns, and a code picker offering only the codes valid at the cursor) and a Source tab with the template as written; both edit the same text, so switching changes nothing. The page is a list and detail: the company, whose templates and the list on the left (the regiment default marked Default, the company default Company's, New template and Start from the default under it), and the open template on the right with Offer to sections and Make company default beside its name and two tabs, Edit (the editor, the preview beside it filled with a chosen section and following the typing, the template codes folded under them, a reason and Save as version N) and Versions (View, Compare with active, and Make active with its reason asked for in place). The template language is a small Mustache subset (`{{name}}`, repeated and conditional blocks, `upper` and `lower`); a mistake shows under the editor as it is typed, in the words the save would be refused with, and is refused on save. |
| Games | The games the regiment plays: name, abbreviation (2 to 6 uppercase letters or digits, unique, shown as the game chip on Org structure; made from the name when left blank), the kinds of player ID it asks for (the first is the default), and which telemetry interface reads its attendance (CRCON, BattleMetrics, Nightwatch or none). Add, edit, retire or reinstate a game; delete one only while nothing uses it. The kinds whose ID shape is checked are marked. A game that asks for a Steam or Epic ID offers Admins "Apply existing Steam links" (or Epic) while troopers have that account linked on another game. Admins also see "Identities to check": saved identities that break the ID shape or name rules, with what to check; nothing in it is changed, fix each on Game identities. Each game names its forum calendars, the 7Cav calendars its operations, classes and FTXs are filed in (Operations / Battlefield 6), each given as its link or id; an event filed there is the game's whatever its title says. The games the migrations create start with their calendars as the forum listed them on 16NOV26. Each game also has calendar tags, the fallback for events filed elsewhere: text in a 7Cav calendar event's title that marks it as the game's, such as `[HLL]` or `SQUAD |`, matched anywhere in the title, ignoring case. The games the migrations create start with the tags their events carried on 14NOV26: `[HLL]`; `[HLLV]` and `[HLL:Vietnam]`; `Arma Reforger`; `Wardogs`. Changing the calendars or the tags is audited. |
| Servers | The game servers the telemetry APIs list (#389) and how the portal last read them (#183), Admins only. Fetch servers asks each interface with credentials which servers it can see; an Admin selects a server, sets its game, marks it training or public and, for CRCON, a BattleMetrics fallback (audited). Only selected training servers are read. Per game, the page shows its telemetry interface (CRCON, BattleMetrics, Nightwatch or none), whether it is configured (`CaptureSources::isConfigured()`), its selected servers, and each server a capture reads (the selected training servers and their fallback, or the server set in env) with whether its credentials are set, when it was last read and when and why it last failed, with the typed reason such as "crcon: unreachable"; a failure newer than the last read is red. Those times are recorded by every capture run and every Test connection, never probed when the page opens. Test connection reads each server of one game over the last ten minutes through the same sources as a capture, writes nothing to a game server, keeps the outcome and lists it under the game; it is not audited, like fetching the servers, and is on the same per-Admin cap. A game read by none says its leaders mark attendance by hand. Credentials and server addresses are never shown. Feed failure alert: every read a capture or Test connection records also counts the source's failed reads in a row (`telemetry_connections.consecutive_failures`, from `failing_since`); when a run reaches `FEED_ALERT_AFTER_FAILURES` (3; 0 turns it off) the serving holders of `portal.feed_alerts.billets` (S6 1IC, S6 2IC) with a portal account get a bell notification linked to this tab, naming the game, the interface, the server, since when and the typed reason, once per run (`alerted_at`), and another when the source answers again. One answer ends the run. |
| Audit log | Every audited change (and every view as start and stop): who (System for an entry the portal wrote itself, with no person), what, when, the reason, filterable by user (a searchable list), action, target, date and unit (including everything under it). Each entry names its subject with its week or date ("Weekly report 1/1/A/1-7, week 24OCT26 to 30OCT26") and lists before and after values of the fields it changed; both are stored with the entry when written, free text is never stored, and older entries are named from their target in one query per type. |
| Activity log | The pages each user opened and when, newest first, filterable by user (a searchable list) and date range, to retrace a bug report. Shows when an Admin was acting as or viewing as someone. Addresses and times only (sensitive query values and every sign-in query are dropped), never form contents. Kept 30 days. |
| Placement changes (linked from Org structure's title line, Admins only) | Every move between units the roster sync or an Admin wrote over the last 7, 14 or 30 days, newest first, with who moved, from where to where and by what. A trooper moved and put straight back has both moves marked as a likely wrong milpac edit. A round trip inside one Cav week is not a transfer: it excuses nobody and the milpac page leaves it out; one undone in a later week stays on the milpac page, marked. |
| Demo data | Only when `DEMO_TOOLS=true`. Generate 1 to 12 completed weeks of demo signatures, marks and sent reports for a unit's real troopers, or purge them. Never touches a week that holds real records. A staff practice entry on a generated week is a real record: the purge clears the week's generated marks and keeps the entry. |

Non-Admins do not see the Settings menu, except Regimental HQ staff, who see Org structure there to set each battalion's accountability options. Non-Admins can still open Org structure, Staff grants, Templates and Games by URL, read only (Templates only for the companies and sections in their scope; a company's command can manage its own company's templates there, and a section's command its section's own).

## Background jobs

All run on the queue; a queue worker must be running. Times are Zulu.

| Job | When | What it does | Configured by |
| --- | --- | --- | --- |
| Roster sync | Hourly on the hour; Admin "Sync now"; leader unit sync | Reads the Cav roster, updates troopers (rank, billet, status), places each trooper by billet, marks leavers departed. A unit sync only writes that unit's troopers. | `CAV_API_KEY`, `CAV_API_BASE_URL` |
| LOA sync | Hourly at :15 (the last two weeks of LOA, new ELOA threads), daily at 03:30 (the whole year, and removal of leave whose thread is gone) | Reads dated leave (LOA) from the roster API (`GET /api/v1/loas`), which reads the forum live and has already matched each post to a member; ELOA, which that API does not list, is read from the configured forum section. ELOA start and end dates come from the linked PAF thread. Posts that cannot be read are stored as "needs review", never guessed: the roster API says which, and so does the portal for a member it does not know. An LOA posted in another LOA forum than the one the trooper's primary billet belongs in (the line battalion's, 1-7, 2-7, 3-7 or ACD, for a billet under one; Regimental for any other primary billet; a trooper on ELOA by the line unit they left) is stored as "needs review" too, naming the right forum. Unlike other posts that need review it excuses nothing and keeps no week out of RC or SP until it is reposted where it belongs. The first run, and the daily one, ask for the whole year; an hourly run for the last two weeks. ELOA's first run reads a year back, newest first, a share each hourly run (40 pages, ten minutes in all), carrying on next run where it stopped; until it is done, the leave note on the pages says how far back it has got. A forum thread that fails to read is kept and read again by id next run, so the rest moves on. A manual sync asked for while one of the same kind is queued or running queues one follow-up run after it, and the page says so in a notice. When the daily full read finishes cleanly, a stored leave whose thread is gone (deleted, hidden or moved out of the leave sections) is **deleted**, and stored again if the thread comes back. A record the API sent that cannot be used makes the run partial and deletes nothing, and an unclear answer from the forum about an ELOA thread deletes nothing that run. | `CAV_API_KEY` (with the `read:loas` scope) for LOA; `SEVENCAV_FORUM_API_KEY`, `SEVENCAV_FORUM_LOA_NODES`, `SEVENCAV_FORUM_PAF_NODE`, `LOA_SYNC_REQUEST_DELAY_MS` for ELOA. The whole sync is skipped while `CAV_API_KEY` is unset; ELOA is skipped while the forum key or section is unset. |
| Roll call replies | Hourly at :45; `portal:read-rollcall-replies --now` in the foreground | For each section week marked posted with a thread link, from the running week back four weeks (not before the week floor), whose report is not sent, reads the thread's replies through the forum API. A reply's author is matched to a trooper on that section's roll call by forum user id, or by their whole username while their forum id is not synced; anyone else is ignored, and so are the opening post and deleted replies. A trooper's latest reply counts. Keywords, any case, anywhere in the reply, quoted text left out: "makeup" or "make-up" is Make-up requested; "cannot attend", "can't attend" or "unable" is Will not attend; "will attend", "attending" or "present" is Will attend, checked in that order. A keyword with "not", "no", "never" or a word ending in "n't" just before it does not count. A signature a leader set by hand is never overwritten; one a reply set follows the latest reply, and goes back to Unsigned when that reply says nothing recognised or is deleted. The latest reply of each trooper is kept (the post, its date and the answer, not its text) for the roll call page. A week whose thread cannot be read (a link that is not a thread, the forum refusing it, over 20 pages) writes nothing and makes the run partial. The same read checks the roll call post itself, with no extra call to the forum: the thread's opening post has to be visible and written by a leader of the section or of a unit above it, up to the regiment (matched by forum user id, or by whole username while the forum id is not synced), or by the user who marked it posted. Otherwise the week is flagged: no opening post, one deleted or awaiting moderation, one by someone else (named), or a thread also linked as another section's or another week's roll call (named). A link that is not a thread, a thread over 20 pages and a thread the forum refuses for good are flagged too; a forum that does not answer leaves the last result. The result and when it was read are kept on the practice and cleared when the leader links another thread or undoes the posted mark. The roll call's post and close steps show it under the posted stamp ("Post found in the thread, checked ...", "Not checked yet", or "Check the roll call thread" with the reason), and the week list marks a flagged section with "Check the thread". Recorded in the sync runs as `rollcall-replies`. A leader can also read one posted week's thread at once with Read replies now on the Sign and mark step (their write scope, throttled, audited as `rollcall.replies.read`, recorded as its own `rollcall-replies` run for that practice; refused while another read runs). Demo mode, an Admin's switch on Settings > Demo data (only with the demo tools on, off until turned on, audited as `demo-mode.on` and `demo-mode.off`), lets an Admin set a test signer on a posted roll call: their own replies in that thread are read as one chosen trooper's on it, for 24 hours or until cleared (audited as `rollcall.test-signer.set` and `rollcall.test-signer.cleared`). While demo mode is on, Sign and mark also reads the thread by itself every 10 seconds; such a read leaves a sync run and an audit entry only when it changed a signature. For a screenshare, demo mode also takes Roster sync, Games and servers, Audit log, Activity log and Who can sign in out of the sidebar (the pages still open by URL) and leaves the sign-in source line out of the account menu. Staff reports also leaves out the call-outs naming staff who have not sent last week's report. In demo mode an Admin can also make up a server read from a roll call's More menu: they type who was seen and for how many minutes ("Alpha.A 60, Staff.S 45"), and the capture runs on that list in place of the game server, so the marks, make-ups and staff checks after it are the real ones (only for a week whose report is not sent, every name needs an identity on the section's game, audited as `demo-mode.server-faked`, captured as `demo`). And an Admin gets delete buttons, one record at a time, for what the demo made: the roll call (the practice, its marks, replies and guests, the make-ups they gave and the week's report), the week's report, the made-up server read (its automatic marks and make-ups; a leader's own marks stay) on the roll call's More menu, and a staff report on its page. A record from before demo mode went on stays. Audited as `demo-mode.rollcall-deleted`, `demo-mode.report-deleted`, `demo-mode.server-read-deleted` and `demo-mode.staff-report-deleted`. | `SEVENCAV_FORUM_API_KEY`. Skipped while it is unset. |
| Calendar sync | Hourly at :50 | Reads the 7Cav calendar's public iCalendar export (`GET /events/export` on the forum, no key) and stores when each event takes place from a week before the read to two weeks after, for the roll call's events. Then it reads the export of each forum calendar a game still played names (`GET /calendar/{id}/export`) to learn which calendar each event is filed in, which the whole export does not say, and stores an event only a calendar lists too. The export lists a weekly event once, with the date it first took place, and leaves out events that are over, so an event still listed more than a day after it ended is taken as weekly, on its weekday and at its time; a `RRULE` the export does give (daily or weekly) is followed. What took place before the read is kept; what is still to come and was not read again is deleted. A failed read of the whole calendar changes nothing; an export with no event deletes nothing and makes the run partial. A game calendar the forum has no event in answers with its "There are no events to export." page, which is read as an empty calendar. A game calendar that cannot be read for any other reason is skipped: the rest are stored, nothing filed in it is deleted or loses its calendar, and the run is partial, naming the calendar and why. Settings > Games and servers shows an Admin those calendars by the game that names them. `portal:sync-calendar --now` runs it in the foreground. | `SEVENCAV_FORUM_BASE_URL` |
| Practice capture | When a leader clicks "Try again" on the roll call. That button only shows after a failed capture, and nothing in the code schedules a first capture. | Reads who was on the game server during the Cav week so far, pre-marks linked troopers in the section as Attended (a leader's mark always wins), lists unmatched players. | Each game's telemetry interface, picked on the Games page. CRCON (`CRCON_SERVERS` or `CRCON_BASE_URL`, `CRCON_API_KEY`; one CRCON per game server) falls back to BattleMetrics; BattleMetrics (`BATTLEMETRICS_API_KEY`, `BATTLEMETRICS_SERVER_ID`); Nightwatch (`NIGHTWATCH_API_KEY`, `NIGHTWATCH_SERVER_IDS`). A game reads the training servers an Admin selected for it on the Servers page. With none selected, Hell Let Loose (WW2) on CRCON, Arma Reforger on BattleMetrics and WARDOGS on Nightwatch read the server set in env; any other game, or one of those switched to another interface, reads nothing until a server is selected, and its roll call says so. A game with no keys, or interface "none", shows "not configured". |

A capture over a practice's slot hour records other sections' troopers who were on the server for the presence
minimum as guests, with an automatic makeup (see "Makeups"). A capture over the week so far (no slot) does not: the
servers are shared, so being online that week does not mean being at that practice.

Activity log pruning runs from the scheduler itself, not the queue: daily at 04:15 `portal:prune-page-visits` deletes
page visits older than 30 days, in chunks. Daily at 04:30 `portal:prune-notifications` deletes notifications read
more than 14 days ago, in chunks; unread ones stay.

The sync failure alert also runs from the scheduler: every 10 minutes `portal:check-syncs` reads each sync's runs in
`sync_runs` (roster, LOA, calendar, roll call replies, skill badges, Discord links, game ID auto-link). When a sync's
runs since its last clean one, failed or partial, reach `SYNC_ALERT_AFTER_FAILURES` (3; a daily sync 1; 0 turns it off),
the serving holders of `portal.sync_alerts.billets` (S6 1IC, S6 2IC) with a portal account get a bell notification
naming the sync, how many runs, since when and the newest run's error, linked to the page that lists its runs. They are
told once per streak (`sync_alerts`) and again when a run is clean. A partial run counts too: a sync that stores what it
can but keeps hitting the same problem needs a person as much as one that stops.

The org import (Settings, Org structure, Import from Cav roster) is not scheduled; an Admin runs it. It repoints a billet mapping it wrote when Cav now lists the billet under another unit, and keeps (and counts) a mapping corrected by hand.

## JSAM guests

The Joint Service Achievement Medal is for a trooper who attends several practices of sections they are not assigned to
while still attending their own. The portal shows the evidence; it never awards.

- A host section's leader adds a guest on their roll call. The guest must be serving, placed in a section, and not in
  the host section. The picker searches by username across the whole roster and shows only name, rank and section.
- One visit per trooper per host practice.
- The roster's "Guests at our practices" panel marks a candidate when, over the last `JSAM_WINDOW_WEEKS` (default 12)
  Cav weeks, they made at least `JSAM_MIN_VISITS` (default 3) visits to the viewed unit's practices and their own
  section SP is at least `JSAM_MIN_OWN_SP_PERCENT` (default 75).
- The commander of the unit that benefited recommends the award.

## Makeups

A trooper is on exactly one roll call, their own section's. Attending another section's practice counts as a makeup for
their own section's practice that Cav week. For a week that has ended, their own section is the one whose roll call
lists them that week (see "Roll call"), so a trooper who moved since gets the makeup on that roll call, and a section
cannot add one of its own troopers of that week as a guest.

- Their own leader can mark Make-up complete by hand.
- When a host leader adds them as a guest, the portal writes an automatic Make-up complete on their own section's roll
  call for the same week, shown with an "auto" source dot. It never overwrites Attended, LOA or any mark a leader set by
  hand, and is never written into a sent, confirmed or before-floor week, or for a trooper on leave. Adding a guest
  already added by hand tries the makeup again, so a makeup that failed after the guest was saved can be finished; the
  guest is not listed twice. After a reload, the guest list says so on a hand-added guest whose makeup is missing and
  offers "Retry make-up", which does the same. It is offered only while a retry could write it: not once their own week
  is sent or confirmed, their own leader has marked them, they are on leave or no longer serve there, or an automatic
  makeup is already on any section's practice that week.
- Removing the guest takes the automatic makeup back, unless something else supports it or a leader has since changed
  or confirmed it. It is taken back from the section it was written to, even if the guest has moved section since.
- The game server gives the same automatic makeup when a capture of another section's practice, over its slot hour,
  saw them on the server for at least the presence minimum (40 minutes unless their battalion set its own), and their
  own section does not practise in the same window on that server. The host practice lists them as a guest seen on the game server,
  which no leader can remove. Their own roll call row says which practice the makeup came from and whether the server
  saw them or a host leader added them.
- A makeup marked by hand says what it was (#661): another section's practice, an operation, an S7 class or an FTX from
  the section's game calendar that week, another official event (calendar or note), or a server hour with a leader
  present (note). Only what the section's accountability options count is offered; the rest is shown with the reason,
  and the server refuses it too. A class also records how the leader confirmed it (with S7, or the graduation post and
  its link). The row then names the source and, where the portal read the servers for it, whether they saw the trooper
  there. The leader's word stands either way. A makeup marked before 0.10.0 reads "No source recorded".
- Every hand-marked makeup is also kept in `makeup_checks`, as entered, for Administration > Make-up checks (Admins
  only): per trooper and per leader who marked it, how many the servers did not back over the last 4, 12 or 26 weeks.
- Operations, FTXs and S7 classes (#891): once a calendar event filed in a game's operation, FTX or class calendar has
  ended, `portal:capture-events` (hourly) reads every training and public server of that game over the event's own
  length on the calendar (an event with no end time, or one only a title tag ties to the game, is not read) and keeps
  who was seen, with their minutes, in `event_captures` / `event_sightings`. A trooper seen at an operation or FTX for
  at least an hour gets an automatic makeup on their own roll call that names the event, under the same guards as a
  guest's makeup and only where their section counts that kind. A class gives none: the trooper's open row says
  "Seen during S7 class ...", and the leader confirms with S7 or the graduation post, then accepts it. A read that
  fails is kept with the reason, shown to Admins on Games and servers with Retry, and tried again hourly for 8 days.
  A guest's Undo never takes back an operation's makeup.
- A makeup counts for the trooper's SP. An automatic makeup alone does not make their own section's practice "held".

## KPIs

One definition, used by Home, the roster, the reports and the roll-ups. The window is the last 4 whole Cav weeks
including the current one. Only troopers placed in a section are measured: for the running week, those placed now; for
a week that has ended, those on that week's roll call (placed in the section when the week ended, departed ones
included). A deactivated section, or a section under a deactivated unit, counts nowhere for the weeks that had not
ended when it was deactivated, the running one included, so a week reads the same population while it runs and once it
has ended. It still counts for the weeks that ended before it was deactivated. Reactivating a unit makes it count for
every week again. Reports already sent keep what they froze.

| KPI | Definition |
| --- | --- |
| In roll call (`strength`) | Troopers placed in sections in the unit. (The Headcount on the org page and roster also counts HQ staff and staff departments; New Recruits, ELOA and Reservists count only on their own groups.) |
| RC % · 30d | Weeks with a signed roll call (Will attend, Will not attend or Make-up requested) divided by the weeks in the window that are not on leave or excused. |
| SP % · 30d | Practices marked Attended or Make-up complete, divided by the practices their own section held that are not on leave or excused. A practice is held once a leader put an SP mark other than Excused on anyone. A week the trooper attended always counts as eligible for them. |
| At-risk | Troopers with 2 or more practices explicitly marked Not attended in the window. Unmarked is never a miss. |
| On LOA | Troopers whose leave covers the current week. |
| Makeups | Makeup marks in the current week. |
| Own section SP (JSAM only) | SP as above, except a makeup never counts as attended, and a week their own section did not hold is left out. |

Leave covering a week takes that week out of both RC and SP for the trooper. Excused works the same way, one rate at a
time: an Excused signature leaves RC, an Excused practice mark leaves SP, and an automatic Excused (a first week after a
transfer into a section or after joining) leaves whichever of the two no leader recorded. A leave post that needs review takes its
weeks out too (no miss, not in either denominator) but does not count as On LOA: the weeks of the leave dates it gives
when they can be read, otherwise the week it was posted and the next. A non-leaf unit's reported KPIs are
the sum of its direct children's sent reports.

## Technical appendix

| Area | Code |
| --- | --- |
| Routes | `routes/web.php`, schedule and console commands in `routes/console.php` |
| Pages | `resources/js/Pages/*.vue`, navigation in `resources/js/Layouts/navigation.js` |
| Roll call logic, templates, guests | `app/Rollcall/`, `app/Commands/Attendance`, `app/Commands/Guests`, `resources/js/lib/rollcall.js`, `rollcallBbcode.js`; the template editor in `resources/js/components/templates/` with `templateDoc.js`, `templateDom.js` and `templateEdits.js` |
| KPIs, JSAM | `app/Kpi/KpiService.php`, `PracticeGuests`, `JsamCriteria`, `config/portal.php` (`jsam`) |
| Leave | `app/Loa/LoaCoverage.php`, `app/Sync/SyncLoasHandler.php` |
| Roster sync and placement | `app/Sync/SyncRosterHandler.php`, `RosterSyncScope*`, `app/Jobs/SyncRosterJob.php` |
| Capture | `app/Commands/Capture/` (`CaptureSources` maps each telemetry interface to its sources), `app/Commands/Games/`, `app/Jobs/CaptureSectionPracticeJob.php`, `app/Integration/` |
| Reports | `app/Commands/WeeklyReports/`, `app/Kpi/RollupKpis.php`, `ReportChain.php`, `resources/js/lib/report.js` |
| Master report sheet | `app/Commands/MasterReportSheet/`, `app/Integration/MasterReportSheet/`, `app/Jobs/SendToMasterReportSheetJob.php` |
| Training plans | `app/Commands/TrainingPlans/`, `TrainingPlanController`, `resources/js/Pages/Reports/TrainingPlan.vue`, `resources/js/lib/trainingPlan.js` |
| Staff practices | `app/Commands/StaffPractices/`, `app/Authorization/StaffPracticeAccess.php`, `app/Milpac/StaffPracticeHistory.php`, `resources/js/components/milpac/StaffPracticesPanel.vue` (stored in `cross_section_sightings` with source `staff`) |
| Accountability options | `app/Commands/Units/AccountabilityRules.php`, `SetAccountabilityOptions`, `AccountabilityChangeNotifier`, `RosterAccountabilityController`, `NotificationController`, `resources/js/components/roster/AccountabilityPanel.vue`, `resources/js/Layouts/partials/NotificationBell.vue` |
| Staff report | `app/Commands/StaffReports/`, `app/Authorization/StaffReportAccess.php`, `app/Milpac/StaffReportWeek.php`, `StaffReportController`, `resources/js/Pages/StaffReport.vue`, `resources/js/components/reports/StaffReportsPanel.vue` (`staff_reports`; the practices picked are `cross_section_sightings` rows with source `staff`) |
| Tutorial | `app/Tutorial/` (`TutorialSandbox`, `PracticeWorld`, `TutorialSteps`, `TutorialSession`, `TutorialPersonaResolver`), `app/Http/Middleware/RunInTutorial.php`, `TutorialController`, `TutorialPracticeRepository`, `resources/js/Layouts/partials/TutorialBanner.vue`, `TutorialCoach.vue`, `resources/js/composables/useTutorial.js`, `resources/js/lib/tutorial.js` |
| Units with no troopers | `app/Kpi/Headcount.php` (`withoutEmptyLineUnits` for the roster and Home, `reportingLineUnits` for the report chain) |
