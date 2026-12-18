---
title: Give aviator callsigns
summary: Keep each aviator's callsign and the story behind it, and print the callsign on the roll call.
section: your-troopers
order: 11
audience: leader
updated: 2026-12-18
---

> [!why] A callsign outlasts the people who were there when it was given. Writing down where it comes from keeps that story with the unit.

## Who sets them

A callsign belongs to an AO: the game the trooper's unit plays. The HQ of the unit that sets that game sets and reads callsigns, so Company HQ for a company that plays its own game, and Battalion HQ once a battalion does. Admins can too. Section and platoon leaders see the callsign on the trooper's page and in the roll call, never the story.

## Add a callsign

Open the trooper's page, where **Aviator callsign** sits at the top of the right column. Select **Add callsign**, type the callsign, and write where it comes from under **Where does it come from?**. If nobody knows, tick **Unknown**. A callsign needs wings earned in the AO's game on the trooper's milpac; for a trooper without them, tick **Give a callsign without wings**. Select **Save**. To take it away, select **Edit**, then **Remove callsign**.

Every change is in the audit log, which shows the callsign but only says whether the story was added or changed, never its words.

## Who still needs one

Home and the roster tell the AO's HQ which troopers hold wings earned in the AO's game but have no callsign there yet, with a link to each trooper's page. The notice goes away once each of them has a callsign. Section and platoon leaders don't see it.

## More than one AO

A trooper keeps one callsign per AO. One who moves to another AO keeps the old callsign, and the new AO's HQ can give them another. The trooper's page lists the callsigns from other AOs under **In other AOs**, without their stories.

## Show it in the post

In your roll call template, `{{wings_callsign}}` prints the trooper's callsign inside `{{#troopers}}...{{/troopers}}`, for the AO the section is in. A column reads `{{#wings_callsign}}{{wings_callsign}}{{/wings_callsign}}{{^wings_callsign}}-{{/wings_callsign}}`. The story is never printed. See [Roll call templates](/docs/admin/rollcall-templates).
