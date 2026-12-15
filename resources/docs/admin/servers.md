---
title: Servers
summary: Choose which game servers the portal reads attendance from, which game each one is for, and check that the portal can read them.
section: admin
order: 10
updated: 2026-12-15
audience: admin
page: /settings/games?tab=servers
---

> [!why] The practice capture only reads a server that is selected, set to a game and marked as training. A server left out, or set to the wrong game, means its practices are not captured.

## Fetch the servers

1. Open **Administration**, then **Games and servers**, open the **Servers** tab and choose **Fetch servers**.
2. The portal asks each telemetry service whose key is set which servers it can see, and says what each one listed. Beside the tabs, each service shows whether its key is set.
3. CRCON lists one server per CRCON the portal is set up with, by the name the server gives itself. A new one comes with its game filled in when CRCON says which game it runs. If one CRCON cannot be reached, the others still list.

## Where each server is listed

The **Servers** tab sorts every fetched server into one of three lists:

- **Needs a decision**: a server not selected, one the services no longer list, or a training server with no game.
- **Read for attendance**: a selected training server with its game.
- **Known, never read**: a selected public server, kept so it can be told apart from ours.

## Set up a server

1. In **Needs a decision**, a new server's choices are open: choose its **Game** and its **Type**, training or public.
2. For a CRCON server, you can choose a **Fallback**: the same server tracked on BattleMetrics, read when CRCON cannot be reached.
3. Choose **Save as (game) training server** or **Save as public server**. The server is selected and moves to the list it now belongs in.
4. To change a server in the other two lists, or one no longer listed, choose **Change** on its row, change **Selected**, **Game**, **Type** or **Fallback**, and choose **Save**.

## Add the 7Cav Hell Let Loose servers

The unit runs a CRCON for each Hell Let Loose server, both WW2 and Vietnam. Once all of them are set up for the portal, **Fetch servers** lists each one by its name, with its game filled in.

1. For each training server, check the **Game**, set **Type** to training and choose **Save as (game) training server**.
2. Leave the public servers unselected, or select them as public: a public server is never read for attendance.
3. A CRCON server from before this list existed shows as **No longer listed**. It keeps reading the same CRCON it always did; once the new rows are set up, choose **Change** on it, untick **Selected** and save.

## Add the Squad servers

Squad is read through BattleMetrics, by each player's EOS ID.

1. On the **Games** tab, edit Squad: set **Attendance read by** to **BattleMetrics** and keep **EOS ID** among its **Player ID kinds**. Add **Steam ID** too if troopers link their Steam ID for Squad: a player BattleMetrics knows only by a Steam ID is then read by it.
2. **Fetch servers** lists the servers the BattleMetrics key has RCON access to. The Squad servers only show once the Squad staff have given that key access to them.
3. For each Squad training server, set **Game** to Squad, set **Type** to training and choose **Save as Squad training server**.
4. Open Squad's **Reading** status and choose **Test again** to check the portal can read them.

## Check what each game reads

1. On the **Games** tab, **Reading** says for each game whether its attendance is read. Choose it to open the game's connections.
2. They list every server a capture reads for the game, with when it was last read and, if it ever failed, when and why. A failure newer than the last read is shown in red, so a feed that is down does not pass for a practice nobody played.
3. A game with no server selected reads the server of its interface set in env, if that server is its own, whatever type it is. Selecting a training server for the game turns this off. A game with no server of its own reads nothing until a training server is selected. A game read by **None** says it is not set up yet, and its leaders mark attendance by hand. A game set to **None (impossible)** shows **Not applicable**: its attendance can never be read automatically, its leaders mark it by hand, and its reports say it is self-reported.
4. The times come from the captures and the tests, not from a check made when the page opens. A server that shows **credentials not set** is not read at all until its credentials are set. One that shows **no server selected** has its key set but no server: select a training server for the game. The credentials and the server addresses are never shown.

## Test a connection

1. Open a game's connections from its **Reading** status and choose **Test again**.
2. The portal reads each of its servers over the last ten minutes, the same way a capture does, and lists what each one answered. It only reads: nothing is sent to the game server and no attendance is marked.
3. The outcome is kept as that server's last read or last failure.

## When a feed keeps failing

1. When a server's feed fails 3 reads in a row, the holders of S6 1IC and S6 2IC are told in the bell, with the game, the server, since when and the last reason. Every capture and every test counts as a read.
2. They are told once for that run of failures, and again when the feed answers. One read that answers ends the run, so a feed that fails now and then does not alert.
3. Choosing the notification opens this tab. The number of failed reads is `FEED_ALERT_AFTER_FAILURES` in the portal's settings; 0 turns the alert off.

> [!good-to-know] What this changes, and how to undo it: once a game has a selected server, only its selected training servers are read for practice attendance; a public one never is. Operations, FTXs and S7 classes are the exception: they are read on the game's training and public servers alike, since they are often played on a public one. Untick **Selected** and save to stop reading a server. A server the services no longer list is marked **No longer listed** and is kept, so its past captures still show.
