# Changelog

Every release of the portal, newest first. The release script adds each one when it publishes it
([docs/versioning.md](docs/versioning.md)). The same notes are on the GitHub release of each tag.

## 0.10.2 (20DEC26)

### New

- Confirm a sign-in title nobody holds (#1221).
- Airframes and vehicles for units ticked aviation, armor or combined arms (#1223).
- Unit settings overview beside the tabs (#1225).
- Rewrite the guides as plain prose (#1230).
- Show an [XTABLE] template as a table in the visual editor (#1232).
- Milpac, forum PM and Discord links next to a trooper's name (#1228) (#1233).
- Screenshots in the longer guides (#1235).

### Fixed

- Acting lead's own roster row shows their billet instead of Acting SL or Acting PL (#1203).
- Re-filmed walkthrough video stays stale behind the cache (#1205).
- Missing callsigns notice hidden on Home for Admins and leaders above battalion (#1207).
- Make-up picker lists sections that have no game (#1209).
- Hide empty platoons on the training plan page (#1211).
- Show readable game IDs whole on Game identities (#1213).
- Log a guide answer only when it changes (#1215).
- Open the running week in the held marks report E2E test (#1217).
- Stray scrollbar beside the current page tab (#1219).
- Drop the sign-in guide (#1227).
- Tutorial Create step fails on Saturdays (#1237).

## 0.10.1 (18DEC26)

### New

- Who can sign in under Staff grants, with secondary billets (#1167).
- Coloured bars above each fireteam or flight (#1171).
- Add a divider line to the template editor (#1173).
- Drag table column widths in the template editor (#1177).
- Filter game identities by game for Admins (#1185).
- Log guide feedback and show Admins the answers (#1187).
- {{sp_attendance}} template code lists who attended practice (#1189).
- Server stats as a Games and servers tab, for AO leadership only (#1191).
- Unit settings page in the sidebar (#1193).
- Alert the AO's HQ about winged troopers with no callsign (#1195).
- Rename Training plan to Training plan & FTX (#1199).
- Film the leader's week video in dark mode (#1200).

### Fixed

- Flight numbers and leads missing from roll call posts (#1169).
- Keep the sidebar open on Ctrl+B in the template editor (#1175).
- Make-up section picker shows sections from other games (#1179).
- Unsigned and make-up PMs come with a drafted message (#1181).
- Acting leads in an HQ come from its own team first (#1183).
- Roster rank and link icons sit off the name text (#1197).

## 0.10.0 (18DEC26)

### New

- Hand-marked make-ups say what they were, checked against the section's options (#986).
- Read operations, FTXs and S7 classes from the game servers as make-up data (#987).
- One type scale of seven steps across the portal (#988).
- Guidons in Storybook (#989).
- The roll call plays the picked Closed animation, ring check and sparks (#990).
- Error pages in the portal's look (#991).
- Find a trooper also finds units, pages and game names (#992).
- Bell reminders for reports due and roll calls not posted (#993).
- CSV downloads of the roster, readiness matrix and roll-up (#994).
- Print layout for reports and the readiness matrix (#995).
- Server stats from the public and training servers (#999).
- Schedule platoon FTXs and let them stand in for section practice (#1001).
- Check the docs are ready to open to the regiment (#1063).
- Alert S6 when an attendance feed keeps failing (#1065).
- Add a Who can sign in page for Admins (#1067).
- Post sent reports to the Master report sheet (#1068).
- Read Squad players by EOS or Steam ID (#1069).
- Read DCS attendance from DCS Dragnet (#1070).
- Suggest likely troopers for unmatched players (#1071).
- Game connections panel on the trooper page (#1072).
- Course census tooling for the course list review (#1073).
- Ping a trooper on Discord (#1074).
- The wiki shows guidons and the order of battle from the portal (#1075).
- Send the ICS PM from the leader's own forum account (#1076).
- A short video walkthrough of a leader's week (#1077).
- Emoji button in the template editor toolbar, forum-supported only (#1121) (#1122).
- Undo and Redo buttons in the template editor toolbar (#1120) (#1131).
- Template code styles for the chain of command, events and rank (#1146).
- Fill an empty unit HQ from the HQ above (#1150).
- Airframes and vehicles per trooper (#1158).
- Flight numbers for aviation sections (#1160).
- Aviator callsigns with their stories (#1162).

### Fixed

- Bring the guides and the tutorial up to date with 0.10.0 (#1126).
- A sent section report shows no attendance (#1128).
- Security: Bump the symfony http and mail packages past open advisories (#1130).
- Make-up complete dialog runs off the edge with long class names (#1133).
- Roll call fireteams reorder FTLs by rank after you pick them (#1135).
- Re-sending an edited staff report to the reports sheet fails (#1138).
- Clock change card shows a moved Saturday practice a week early (#1140).
- Kept game ID with no exact trooper match is flagged as a shared name (#1142).
- Show skill badges 60px wide by default (#1144).
- Security: Bump guzzle past a new advisory (#1148).
- Audit log links to ICS templates answer 404 (#1152).
- Senior and master wings missing from roll calls (#1154).
- Show the rank insignia on the Oversight line in Org structure (#1156).
- Update the runtime image to PHP 8.4.29 (#1164).

### Other

- Bump vlucas/phpdotenv to 5.8.1 (#1119).
- Point the operations guide to the backup steps (#1124).
- Bump vite from 8.3.5 to 8.4.4 (#1136).

## 0.9.2 (15DEC26)

### Fixed

- Show text in backticks as code on the changelog (0.9.2) (#1109).

## 0.9.1 (15DEC26)

### New

- List classes apart from events on roll call posts and Home (#1037).
- One trooper search composable, and debounced Org structure pickers (#1030) (#1044).
- Index the growing tables and read them through the indexes (#1032) (#1049).
- Roster loads only serving troopers and those who left inside its history window (#1051).
- Remove dead code found in the repo audit (#1054).
- Security: Tighten up the public pages and the tutorial (#1057).
- A release script that picks the version, writes the notes and checks the deploy (#1061).
- Dump the database before a deploy recreates the containers (#1087) (#1093).
- No-new-privileges, dropped capabilities and resource limits on the compose services (#1085) (#1094).
- Operator overrides for the roster and LOA sync guards (#1095).
- Run Semgrep static analysis on every pull request (#1078) (#1096).
- Add PKCE to the forum sign-in behind SEVENCAV_OAUTH_PKCE (#1080) (#1098).
- Log refused access to a security channel (#1081) (#1099).
- Remove the counseling feature (#1091) (#1100).
- Bound container logs and send security warnings somewhere they are seen (#1083) (#1101).
- Use invented profiles in the roster test fixtures (#1102).
- Scheduled, encrypted, off-host backups with a restore procedure (#1079) (#1103).
- Run the app with a DML-only database account (#1088) (#1104).
- Purge or anonymise departed troopers' data after a retention period (#1089) (#1105).

### Fixed

- Second phone pass over roll call, roster, logs and the shell bars (#1039).
- Refuse a partial roster answer that would depart much of the regiment (#1020) (#1040).
- Scheduler and sync locks left by a killed run expire within minutes, not a day (#1041).
- No week-over-week change in the navigator while a roll-up is short of a child report (#1042).
- Retry a report draft save that another visit interrupts (#1023) (#1043).
- Keep bookmarks to switched-off docs pages (#1033) (#1045).
- Leaving the roll call waits for held marks to save before the next page loads (#1046).
- RC % and SP % round the same on the roster, roll-up and HQ health as on the report (#1047).
- Reopened report's notes are read-only on the roll call, no reload loop (#1021) (#1048).
- A 20-digit game or kept identity id gives 404, not 500 (#1050).
- The full LOA sync refuses to delete more than a few withdrawn LOAs (#1052).
- Message on Discord can DM every trooper twice (#1053).
- Ended-week KPIs leave out sections deactivated before the week ended (#1055).
- Shorter roll call head on a phone (#1059).
- Add includeSubDomains to the HSTS header (#1092).

### Other

- Pin base images by digest and let Dependabot update them (#1097).

## 0.9.0 (14DEC26)

### Roll call

- Setup gaps say what is missing, with an error code to give S6 (#971).
- Reach everyone still unsigned or owing a make-up in one action: a forum PM, or Discord where CavBot is set up (#972).
- Section leaders get a bell when a trooper replies they cannot attend or asks for a make-up (#973).
- The roll call post is checked in its linked thread (#974).
- Leaders see which signatures came in after the Cav week ended (#975).
- Find a make-up practice in another section for a trooper who owes one (#976).
- See why a week was excused automatically, and count it with one click (#977).
- Last week's training topic is offered on the Create step (#978).
- Link an unmatched player to a trooper from outside the section as a guest (#979).

### Fixes

- The portal fits a phone screen (#970).
- The regiment reads 7Cav in roster and roll-up titles (#980).
- Roster, Home and Reports are quicker at regiment scope (#981).
- A report link with any day of the week opens that week (#982).
- Game identities draws a hundred rows at a time (#983).
- The docs search index is sent once per visit (#984).
- Admins get a 404 for missing units, roll call heading levels are fixed, and failed jobs are pruned (#985).

## 0.8.3 (13DEC26)

### Removed

- The temporary Data transfer option under Developer, and its stored files (#1015).

## 0.8.2 (13DEC26)

### Fixed

- Data transfer: an export from a portal that still holds the reverted developer console imports (#1011).

## 0.8.1 (13DEC26)

### Access

- Sign-in now needs a role in the portal: a leader's billet, Admin, Regimental or battalion HQ staff, S6 HQ, a command team billet, a staff grant, or HQ staff who send their own staff report. Anyone else is turned back at the sign-in screen with the reason and a link to open a ticket for S6. A role that ends signs its holder out on their next click.
- Tightened up who can see the roadmap.
- Tightened up the tutorial and the pages that open without sign-in.

### Moving to the live portal

- Settings > Data transfer (Admins, under Developer) exports this portal's data to one encrypted file and imports it into another, with a backup made first. An Admin or S6 HQ turns it on in the portal, and it turns itself off after 2 hours. It is temporary.
- On a new install, nothing before the first week the portal was in use is due or owed.
- On a new install, the first roster sync starts the placement history, so nobody reads as transferred in that week.
- On a new install, every roll call week uses the new flow.

### Game identities

- Troopers are linked to their game IDs each night when the match is certain: the forum name is in the in-game name and the same ID shows in at least two of their last five training server sessions. The nightly run looks back 45 days, and for BattleMetrics servers it also reads the game ID from the player's own record when a session leaves it out. Troopers whose captured practices only gave a BattleMetrics number, or who were seen in one practice, are now checked against the servers too. Leaders can run it from Game identities with Find missing IDs, get a notification when links are made, and undo an automatic link.

### Roll call

- The standard reply ("I will be able to attend" / "I will not be able to attend") is read as a signature.
- Roll call live images show each trooper's own mark in their row ({{rc_image}} and {{sp_image}} go inside the trooper row).
- A template image with no address no longer prints an empty image in the post.
- An assistant section leader shows as ASL only on the roll call of the section their billet names.

### Fixes

- Calendar sync keeps running when a game calendar is empty or can't be read, and Games and servers names the calendar it skipped.
- The sign-in help lines point to the enlist page and the S6 ticket form.
- A status label's details open under the label.
- Page header buttons wrap on a phone instead of widening the page.
- The skill badge image in the template guide is sized in px.

### Host settings (.env)

- `SIGN_IN_REQUIRES_ROLE` is on by default. `SIGN_IN_REQUIRES_ROLE=false` turns the sign-in role rule off, should it keep someone out who needs in.

## 0.8.0 (12DEC26)

The first release of the Leadership Portal. Everything it does as of the CSC.

### The weekly cycle

- Roll call posts generated using templates customizable on all levels
- Automatic roll call signatures using forum thread replies
- Read replies now on Sign and mark, to sign troopers from the thread straight away
- Automatic practice attendance using CRCON, BattleMetrics and Nightwatch
- Ability to send section weekly reports
- Automatic command roll-up from section to regiment
- Ability to send staff reports
- Home briefing showing what needs each leader this week

### Troopers and units

- Roster synced hourly using the Cav roster
- Trooper records with attendance, service record, transfers and courses
- KPIs and at-risk detection
- Make-up and JSAM guest tracking
- Automatic LOA and ELOA sync, with error and wrong-board flagging
- Game identity linking per trooper
- Unit patches and guidons

### Administration

- Audit and activity logs
- Game and server feed management with health monitoring
- Roster sync history with LOA review
- Org structure and placement management
- Staff grants for temporary unit access
- View as and Act as
- Demo mode for showing the portal live: a test signer, made-up server reads and delete buttons for Admins
- Read skill badges now on Roster sync, for Admins

### Help

- Built-in guides and a hands-on tutorial
- Changelog, Roadmap and bug report policy
