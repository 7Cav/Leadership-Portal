---
title: Games and servers
summary: Add, edit and retire the games the regiment plays, and what reads their attendance.
section: admin
order: 4
updated: 2026-12-16
audience: admin
page: /settings/games
---

> [!why] A game here is what leaders link troopers' identities to, and what the practice capture reads attendance from. A game set up wrong means practices are not captured.

## Add a game

Open **Administration**, then **Games and servers**, and choose **Add a game**. The form opens on the right. Give its **Name**, its short name under **Short** (2 to 6 letters or digits, such as HLLV; left blank, it is made from the name), its **Player ID kinds** (such as Steam ID), and what its **Attendance read by**. Choose **Add game**.

A portal with no games yet shows three steps instead: add a game, set the server keys, then fetch the servers and pick the training ones.

## Pick what reads its attendance

**CRCON**, **BattleMetrics**, **Nightwatch** or **DCS Dragnet** reads the game's servers, and you pick its servers on the **Servers** tab ([Servers](/docs/admin/servers)). **DCS Dragnet** is for DCS World: it has no server set in env, so fetch its servers on the **Servers** tab and select the training one.

**None** means reading is not set up yet. Leaders mark attendance by hand, and reports show **No game server data** where a check could not be made. Existing games keep **None** until an Admin switches them.

**None (impossible)** is for a game whose attendance can never be read automatically, such as Battlefield 6, Foxhole or Star Citizen. Leaders mark attendance by hand, and staff reports for its units show no **No game server data** alerts. Instead, each report says once: "Server data can't be read automatically for Battlefield 6. All attendance is self-reported." The weekly reports of those units say the same once near the top, and so does each one's panel on the **Reports** overview. Troopers still link identities for either kind of game.

## See whether its attendance is read

On the **Games** tab, **Reading** says how each game stands. **Reading** means its servers answered, with when it was last read. **Stale** means they answered once, but the last good read is more than 8 days old; a game read at practice reads at least weekly, so check its connections. **Failing** means the last read failed and nothing answered since, and a red notice at the top of the page says since when and why. When a server's BattleMetrics fallback still answers, the notice says the game's roll calls are read from it until the server is fixed.

**No server selected** means you still need to pick a training server for it on the **Servers** tab. **Not set up** means it is read by **None**, or the key for its interface is not set in env. **Not applicable** means it is set to **None (impossible)**, for a game with no server the portal can read, and leaders mark it by hand.

![Games and servers: each game with its player IDs, what reads its attendance and whether reading is set up](/guide-img/guides/games.png)

Choose the status to open the game's connections (a game read by **None** or **None (impossible)** has none to open): every server a capture reads for it, its last good read and its last failure and why. **Test again** reads each one once, as a capture would, and lists what each answered. The keys live in env, so the page only says whether each is set. Replace a key there, then test again.

## Edit or retire a game

Choose **Edit** next to it, change it, and choose **Save changes**. The short name is what Org structure shows on the row of the highest line unit in an AO that plays the game, usually a battalion, and two games cannot share one.

For a game no longer played, open the **⋯** menu on its row and choose **Retire**. Its links stay, but no new ones can be made, and it stops being captured. Choose **Bring back** in the same menu to reinstate it. A game that is in use, with linked identities, captured practices or a unit that plays it, can only be retired, never deleted. **Delete**, in the same menu, is offered only for a game nothing uses.

## Set its forum calendars and calendar tags

A section's roll call lists the week's events on the 7Cav calendar for the game it plays, and a staff report offers them to pick as the FTX, operation or class. The forum files each game's events in its own calendars under Operations, Classes and FTX, such as Operations / Battlefield 6.

Choose **Edit** next to the game, then **Forum calendars** under the calendar tags. Paste the link of each of its calendars into **Operations**, **Classes** and **FTX**, such as `https://7cav.us/calendar/46/` (open the calendar on the forum to copy its link). Leave a kind empty when the game has no calendar for it. **Calendar tags** catch the game's events filed anywhere else: the text in an event's title that marks it as the game's, separated by commas, such as `[HLL]` or `SQUAD |`. Case is ignored, and a tag can be anywhere in the title. Choose **Save changes**. The calendar sync reads the new calendars within the hour, and the next roll call that opens lists their events.

An event filed in one of the game's calendars is the game's whatever its title says. A game with no calendars and no tags lists no events.

Operations, FTXs and S7 classes filed in the game's calendars are also read from its game servers once they end, over the event's length on the calendar, for the make-ups they give. An event only its title tag ties to the game, or one with no end time on the calendar, is listed but not read. When a read fails, a notice at the top of the **Games** tab lists the event and why. It is tried again every hour for eight days, or you can choose **Retry**.

## Apply existing Steam or Epic links

When a game asks for a Steam ID or an Epic ID, troopers may already have that account linked on another game. On the **Games** tab, the game then shows **Apply 3 Steam links** (or Epic), with how many troopers it would link. Choose it to link each of those troopers on this game with the ID they already have. It only runs when you choose it, and it is recorded in the audit log.

It only adds identities and never changes one that exists. A trooper who already has an identity on the game is left out, and so is one with two different IDs of that account on other games, or one whose ID another trooper holds on this game. Link those on **Game identities**.
