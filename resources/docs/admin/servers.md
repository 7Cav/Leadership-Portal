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

Open **Administration**, then **Games and servers**, open the **Servers** tab and choose **Fetch servers**. The portal asks each telemetry service whose key is set which servers it can see, and says what each one listed. Beside the tabs, each service shows whether its key is set.

CRCON lists one server per CRCON the portal is set up with, by the name the server gives itself. A new one comes with its game filled in when CRCON says which game it runs. If one CRCON cannot be reached, the others still list.

## Where each server is listed

The **Servers** tab sorts every fetched server into one of three lists. **Needs a decision** holds a server not selected, one the services no longer list, or a training server with no game. **Read for attendance** holds each selected training server with its game. **Known, never read** holds selected public servers, kept so they can be told apart from ours.

## Set up a server

In **Needs a decision**, a new server's choices are open: choose its **Game** and its **Type**, training or public. For a CRCON server, you can also choose a **Fallback**: the same server tracked on BattleMetrics, read when CRCON cannot be reached. Choose **Save as (game) training server** or **Save as public server**, and the server is selected and moves to the list it now belongs in.

To change a server in the other two lists, or one no longer listed, choose **Change** on its row, change **Selected**, **Game**, **Type** or **Fallback**, and choose **Save**. Untick **Selected** and save to stop reading a server. A server the services no longer list is marked **No longer listed** and is kept, so its past captures still show.

Once a game has a selected server, only its selected training servers are read for practice attendance, and a public one never is. Operations, FTXs and S7 classes are the exception: they are read on the game's training and public servers alike, since they are often played on a public one.

## Add the 7Cav Hell Let Loose servers

The unit runs a CRCON for each Hell Let Loose server, both WW2 and Vietnam. Once all of them are set up for the portal, **Fetch servers** lists each one by its name, with its game filled in. For each training server, check the **Game**, set **Type** to training and choose **Save as (game) training server**. Leave the public servers unselected, or select them as public; a public server is never read for attendance.

A CRCON server from before this list existed shows as **No longer listed**. It keeps reading the same CRCON it always did. Once the new rows are set up, choose **Change** on it, untick **Selected** and save.

## Add the Squad servers

Squad is read through BattleMetrics, by each player's EOS ID. On the **Games** tab, edit Squad: set **Attendance read by** to **BattleMetrics** and keep **EOS ID** among its **Player ID kinds**. Add **Steam ID** too if troopers link their Steam ID for Squad, so a player BattleMetrics knows only by a Steam ID is read by it.

**Fetch servers** then lists the servers the BattleMetrics key has RCON access to. The Squad servers only show once the Squad staff have given that key access to them. For each Squad training server, set **Game** to Squad, set **Type** to training and choose **Save as Squad training server**. Open Squad's **Reading** status and choose **Test again** to check the portal can read them.

## Check what each game reads

On the **Games** tab, **Reading** says for each game whether its attendance is read. Choose it to open the game's connections. They list every server a capture reads for the game, with when it was last read and, if it ever failed, when and why. A failure newer than the last read is shown in red, so a feed that is down does not pass for a practice nobody played.

A game with no server selected reads the server of its interface set in env, if that server is its own, whatever type it is, and selecting a training server for the game turns this off. A game with no server of its own reads nothing until a training server is selected. A game read by **None** says it is not set up yet, and its leaders mark attendance by hand. A game set to **None (impossible)** shows **Not applicable**: its attendance can never be read automatically, its leaders mark it by hand, and its reports say it is self-reported.

The times come from the captures and the tests, not from a check made when the page opens. A server that shows **credentials not set** is not read at all until its credentials are set. One that shows **no server selected** has its key set but no server, so select a training server for the game. The credentials and the server addresses are never shown.

## Test a connection

Open a game's connections from its **Reading** status and choose **Test again**. The portal reads each of its servers over the last ten minutes, the same way a capture does, and lists what each one answered. It only reads: nothing is sent to the game server and no attendance is marked. The outcome is kept as that server's last read or last failure.

## When a feed keeps failing

When a server's feed fails 3 reads in a row, the holders of S6 1IC and S6 2IC are told in the bell, with the game, the server, since when and the last reason. Every capture and every test counts as a read. They are told once for that run of failures, and again when the feed answers. One read that answers ends the run, so a feed that fails now and then does not alert. Choosing the notification opens this tab. The number of failed reads is `FEED_ALERT_AFTER_FAILURES` in the portal's settings, and 0 turns the alert off.
