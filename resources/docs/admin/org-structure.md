---
title: Org structure, acting leads and oversight
summary: Keep the unit tree right, put someone in charge of a unit without the billet, and name who oversees a battalion.
section: admin
order: 1
audience: admin
page: /settings/org-structure
updated: 2026-12-10
---

> [!why] Everyone's access comes from where their billet sits in this tree. A unit in the wrong place gives the wrong people access to it, and a missing acting lead leaves a unit with nobody who can run its roll call.

## Read the page

The units are on the left. Find one by name or callsign in **Find a unit**, or open it in the tree. Every unit in the tree starts open, and the page scrolls to your own unit. **Collapse all**, beside **Chain of command**, folds everything under the battalions and the staff portfolios; **Expand all** opens it again. The arrow on a row folds just that branch. **Chain of command** holds the regiment, its battalions (ACD and DEVCOM, Development Command, included) and everything under them. **Regimental staff** holds the portfolios, their departments and the holding groups. ACD and DEVCOM also show under Reserve & Development Command, 1-7 under the Chief of Staff, 3-7 and 2-7 under the two Deputy Chiefs of Staff, and DEVCOM Staff under DEVCOM, as reference rows. Choose one to open the unit where it really sits.

The unit you choose opens on the right: its actions at the top (**Add a ... under it**, **Deactivate**, **Delete**), then one line each for **Under**, **Name**, **Lead**, **Oversight** and **Game**. The pencil on a line opens its form in place.

> [!good-to-know] A line unit with nobody in it or under it is hidden, and so are inactive units and New Recruits. The line under the tree says what is hidden, such as "Hidden: 12 empty, 2 inactive, New Recruits". Choose **Show** there and tick **Show empty units**, **Show inactive** or **Show New Recruits**. An empty unit shows again on its own once someone is placed in it.

> [!good-to-know] A unit whose lead billet is empty has a dot on its row. Hover it for **CO vacant**, **PL vacant**, **SL vacant**, **HQ vacant**, or **Oversight & CO vacant** when a battalion has no overseer either. Select the unit to see who stands in on its **Lead** line, such as "MAJ Dread.M (XO, acting CO)". The stand-in is the first one serving of the CO, XO and SGM on a battalion, the Commander, XO and 1SG on a company, the PL and PSG on a platoon, and the SL and ASL on a section. This is only shown: the stand-in gets no extra rights.

## Import from the Cav roster

1. Open **Administration**, then **Org structure**. On a portal with nothing imported yet, the page shows "Import the regiment".
2. Choose **Import from Cav roster**. It adds units the roster has and the portal does not, and maps billets to units. When Cav has moved a billet to another unit, the import moves its mapping too, so the next roster sync places the holder in the new unit. A mapping someone corrected by hand is kept, and the import says how many it kept.

The page then says what the import did. **Roster sync** keeps each import run with when it ran and who started it.

The import also builds the whole regimental staff tree: every portfolio and department exists after it runs, even one no Cav billet maps to yet, such as JAG under the Executive Officer. The Office of the Commanding Officer, led by the Regimental Commanding Officer, holds the Executive Officer. A group that already exists stays where it is, so on a tree imported before the Office of the Commanding Officer existed, move the Executive Officer under it yourself.

> [!good-to-know] What this changes, and how to undo it: the import adds units and maps billets; it never deletes a unit. To undo a unit it added, delete that unit while it is still empty.

## Billets

Every billet places its holder in one unit. Select a unit: **Billets** under its lines shows each billet that lands there, how many troopers hold it now, and why:

- **Rule**, with the rule in words, such as "line billet in A/1-7" or "staff billet of S6": the import placed it from the Cav roster. When the import kept no words for the rule, the billet's own name and unit stand in, such as "Rule: Section Leader, 1/1/A/1-7".

A billet's name leaves out the unit you are looking at, so in 1/1/A/1-7 "Section Leader 1/1/A/1-7" reads **Section Leader**. Hover it for the full name.
- **Placed by an Admin**: someone placed it by hand. It stays there even if the Cav would put it elsewhere: the import keeps it and the roster sync places the holder there.
- **Commands this unit**: a leader's billet with no placement of its own. Its holder lands in the unit they command.

1. To add a billet to the unit, choose **Place a billet here**, pick it from the billets the Cav lists, give a reason and choose **Add billet**.
2. To move a billet to another unit, choose **Move** on it, pick the unit, give a reason and choose **Move billet**.
3. To take back a placement made by hand, choose **Remove** on it and give a reason. The billet goes back to where the rules put it, or to no unit if no rule places it. A rule's placement has no **Remove**: it follows the Cav.

The holders move on the next roster sync.

> [!good-to-know] One billet name has one unit placed by hand. If an Admin already placed that billet, or another of the same name, in another unit, the portal asks before moving it. Choose **Move it here** to move them all, or **Keep it there**.

> [!good-to-know] A billet whose title names a unit level belongs in a unit of that level: "Trooper 1/1/A/1-7" and "Section Leader 1/1/A/1-7" in a section, "Platoon Leader 1/A/1-7" in a platoon, "Commander A/1-7" or "First Sergeant A/1-7" in a company, "1-7 Commanding Officer" or "1-7 Sergeant Major" in a battalion. Placed in a unit of any other level, higher or lower, the regiment or a group included, the portal asks first, such as "Platoon Leader 1/A/1-7 is a platoon billet. Place it in A/1-7, a company, anyway?" Choose **Place it anyway** or **Cancel**. A section billet placed in a platoon is asked about too. A billet whose title names no level, such as a start-up or regimental staff billet, goes anywhere without asking.

### Needs a look

**Needs a look**, above the tree, lists what waits, with its count; the sidebar shows the billets' count beside **Org structure**. It opens on its own while no unit is selected. It lists the billets below, one row each with a tag (**Renamed**, **Two units**, **Same name** or **Unplaced**) and its buttons on the right, then the people still placed in an inactive unit, and how many troopers the roster sync could not place, with **Place them on the roster**, which opens the roster's **Unplaced** view:

- **Renamed**: the Cav renamed a placed billet, shown as "old name is now new name" with its unit. It stays in its unit. Choose **Still fits** once the unit still fits the new name, or **Move it** to open the unit and move the billet.
- **In two units**: two different cases, each in its own row.
  - **Same billet name in two units**: two Cav billets share one name, such as the two "Regimental Deputy Chief of Staff" billets, one in DCOS1 and one in DCOS2. Nobody is placed wrong, since each holder lands by their own billet, but rosters and reports show only the name (hover the line to read this). Choose **Fine as it is** and say why, or open a unit with **Open DCOS1** and move its billet. To rename one, change it in the Cav.
  - **Two units**, such as "Recruiting NCO is in two units": one billet an Admin placed in one unit while its automatic placement (the import's rules, or the unit it commands) puts it in another. The line says which is which, such as "An Admin placed it in S1; the rule places it in A/1-7." Its holder can only be in one, the Admin's unit. Choose **Keep in** the Admin's unit to leave it there, or **Keep in** the automatic unit to remove the Admin's placement, so the holder moves there on the next roster sync. The reason starts as "Kept in" the unit; change it if you like.
- **Unplaced**, such as "Battalion Signal NCO, new": billets nothing places yet, held or vacant, such as a start-up game's. Choose **Place it** to pick a unit, or **Leave unplaced** with a reason. A billet left unplaced comes back when the Cav renames it or lists it in another group.

A billet marked fine, or kept in the Admin's unit, leaves **Needs a look** and the sidebar count. Each unit's **Billets** list shows a quiet line such as "Regimental Deputy Chief of Staff: also in DCOS2 · marked fine", with **Flag again** to bring it back. It stays marked fine only while its billets sit where they were: if one is added to another unit, moved, or taken out of one, or another billet takes the same name, it shows again.

Billets in Cav groups for troopers who no longer serve, such as Retired or Discharged, are never listed as new. A renamed billet that makes its holder an Admin is also confirmed on **Staff grants**, which decides the Admin rights. This page only decides the unit.

> [!good-to-know] What this changes, and how to undo it: every assignment, move, removal, confirmation, billet marked fine or flagged again, and billet left unplaced is in the audit log with its reason. Move a billet back or choose **Remove** to undo a placement.

## Add, rename or move a unit

1. To add a unit, select the unit it goes under and choose the button at the top of it, **Add under it** (hover it to see what it adds, such as "Add a platoon under 1st Platoon"). A separate **Add a unit** window opens with the **Echelon** and, under it, the **Parent**. A section takes no units under it, so it has no **Add under it**.
2. Pick which one it is from the list, such as "2nd Section" or "Bravo Company". The list only offers the ones the parent does not have yet, so a platoon with a 1st and 3rd Section still offers the 2nd. The name and callsign follow from your pick and the parent's callsign, the same way the import names units (2nd Section under 1/A/3-7 is 2/1/A/3-7), and cannot be typed in. Choose **Add unit**. The new unit is selected in the tree. It has nobody in it yet, so **Show empty units** is ticked for you.
> [!good-to-know] Who can add: for now only Admins add and move units. Everyone else does not see the button. Added the wrong unit? Delete it while it is still empty.

3. To rename a unit, select it, choose the pencil on its **Name** line, change **Name** or **Callsign** and choose **Save unit**. To move it, choose the pencil on its **Under** line. The **Move** window opens: pick its new parent in **Move under**. It shows the callsign before and after, and lists what changes, each unit under Now and After with its name, its parent and its callsign, such as 1st Platoon, Alpha Company, 1/A/1-7 becoming 1st Platoon, Golf Company, 1/G/1-7. The units under it are listed in a section you can open, such as "Its 2 sections", each with its callsign before and after. Confirm with **Move unit**.
4. To add a staff group, such as a department, select the regiment or the staff group it goes under and choose "Add a staff group under ...". Give it a name and choose **Add group**. It has no callsign. Add the billets it holds from its **Billets** list.

> [!good-to-know] A moved unit takes its callsign from its new parent and keeps its number or letter: 1st Platoon 1/A/1-7 moved under Golf Company becomes 1/G/1-7, and its sections follow, so 1/1/A/1-7 becomes 1/1/G/1-7. A name that was the standard one, such as 1st Platoon, follows a new number; a name you chose is kept. Units without a callsign of that shape, such as groups or ACD, keep theirs.

> [!good-to-know] If the new parent already has that callsign, the window says so, such as "Golf Company already has a 1st Platoon (1/G/1-7)", and the move waits until you pick one way to settle it: **Swap the two platoons**, so the platoon already there takes the old place and callsign of the one you move; **Renumber the platoon already in Golf Company**; or **Give the moved platoon a different number**. For a company it says letter instead of number. The free numbers are listed like in **Add a unit**, and the Now and After rows show the result of the option and number you pick before you confirm. Swapping or renumbering the unit already there needs it in your write scope; otherwise only the last choice is offered and the window says why. Everything is saved together or not at all, and the move is refused if a callsign was taken in the meantime. The audit log lists each callsign before and after.

> [!warning] The import from the Cav roster finds units by callsign. If Cav still lists the old designation, the next import adds a unit with the old callsign again and moves the billets Cav lists there to it. Change the billets on the Cav roster too, or move the unit back.

> [!good-to-know] What this changes, and how to undo it: moving a unit moves everyone's access with it on the next page load. Move it back the same way. A unit with troopers, reports or anything else attached cannot be deleted.

> [!good-to-know] Moving a platoon or section to another company copies the roll call templates its sections use into the new company, named like "Training (from A/1-7)", so their posts read the same. The new company owns the copies from then on; the old company's changes no longer reach them. Moving it back makes new copies the same way. A section's own templates belong to the section, so they move with it and are not copied.

## Deactivate a unit

Deactivate a unit or staff group that no longer exists in the real org, such as an office that was closed. Nothing is deleted, so it can come back.

1. Select the unit and choose **Deactivate** at the top of it.
2. The window says how many people are placed in it or under it. Give a reason if you like and choose **Deactivate**.

The unit and everything under it are then hidden everywhere else: the roster and its unit pickers, Home, the reports and roll-ups (a roll-up no longer waits on it), staff reports, the Staff grants unit picker, the unit switcher and the headcounts. Reports already sent keep what they show. A staff grant on it stays on Staff grants for Admins, tagged **Inactive unit**, and gives no access until the unit is reactivated.

> [!warning] People still placed in an inactive unit count nowhere, and their milpac page shows them as unplaced. **Needs a look** lists them, with the unit each one is in. Move each one, or reactivate the unit. If the roster sync places someone there, they show in that list too.

> [!good-to-know] Only Admins see inactive units. Choose **Show** under the tree and tick **Show inactive** to see them, greyed, with the one you deactivated tagged **Inactive**. To bring one back, select it and choose **Reactivate**. Everything under it comes back with it. A unit is never added or moved under an inactive one. **Import from Cav roster** does not reactivate a unit or make it again. Both changes are in the audit log.

## Make someone acting lead

1. Select the unit and choose the pencil on its **Lead** line.
2. Search for the trooper, pick them, give a reason, and save. They get exactly a platoon leader's rights over that unit and everything under it.

Both Deputy Chiefs of Staff hold the same billet, so the import cannot tell whose portfolio is whose. Make each one acting lead of theirs: Deputy Chief of Staff 1 (S5, RRD, RTC) and Deputy Chief of Staff 2 (S3, S7). On the regimental staff, only a portfolio takes an acting lead, never a department or holding group.

> [!good-to-know] A unit whose leader billet (CO, PL or SL, or a portfolio's officer) someone serving holds already has its lead, so it takes no acting lead. You cannot make yourself acting lead either: ask another Admin.

> [!good-to-know] What this changes, and how to undo it: choose **Remove acting lead** with a reason. Their access to the unit ends on their next page load. Both are in the audit log.

## Set the game a unit plays

1. Select a unit, choose the pencil on its **Game** line, pick the game from the list, and choose **Save game**. Any unit can have its own game while no unit above it has one. The list has the games kept on the Games page that are not retired.
2. Every unit under it plays the same game. That unit's row shows the game's abbreviation as a chip, such as HLLV; the units under it show no game in the tree, and their **Game** line shows it, such as "Hell Let Loose: Vietnam, from 2-7", locked in its form.

Admins and Regimental HQ staff can change any unit's game. An overseer can change the games of the units they oversee and those under them, and DEVCOM's 1IC and 2IC those of DEVCOM and its units. Nobody else sees the control.

> [!good-to-know] What this changes, and how to undo it: Game identities opens Add identity on this game, and the practice capture reads the section's practice from it. Pick the inherited choice at the top of the list to clear it. A unit keeps a game that has since been retired, marked retired, until you change it. A unit under one with a game keeps a game of its own set before until you choose **Clear game**; no new one can be set there. A unit with units under it that have their own games cannot be given one until you clear those; the error names them. Both are in the audit log.

## Set what counts for battalion accountability

1. Select a battalion. Under **What counts for Battalion HQ accountability**, tick the options and choose **Save**. Regimental HQ staff can do this too: they see **Org structure** under **Administration** in the sidebar.
2. Below it, greyed out, is what each unit under the battalion uses now, each linked to its roster's Admin tab. See [Set what counts for accountability](/docs/your-troopers/accountability-options).

## Set a nickname

1. Select the unit, choose the pencil on its **Name** line, fill in **Nickname**, such as Jaegers, and choose **Save nickname**. It shows next to the unit's name on the rosters of that unit and of the company or platoon above it, not in the Org structure tree or across a battalion. It is free text and changes nothing else; to rename the unit itself, change **Name** in the same form.

## Set who oversees a battalion

1. Select a battalion or the Reservists, choose the pencil on its **Oversight** line, and search for the trooper.
2. Pick them, give a reason, and choose **Set overseer**. Only a trooper on the active duty roster can be picked. They can then see that unit and everything under it, read only, while they serve.

> [!good-to-know] What this changes, and how to undo it: to change the overseer, pick someone else and choose **Set overseer** again. To remove them, choose **Clear overseer** with a reason. Their access ends on their next page load. Every change is in the audit log. The portal sets none of these itself; an Admin enters each one.

> [!good-to-know] When the roster sync no longer finds an overseer on the active duty roster (they went ELOA, to the Reservists or were discharged), it removes them as overseer. The audit log shows it with **System** as the user and the reason "No longer found on active duty roster (ELOA, discharge, etc.)". Set a new overseer as usual.
