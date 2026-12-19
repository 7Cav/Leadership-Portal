---
title: Set airframes and vehicles
summary: Keep your unit's approved airframes or vehicles, and pick one for each trooper on the roll call.
section: weekly-rollcall
order: 5
audience: leader
updated: 2026-12-18
---

> [!why] Units that fly or crew vehicles list each trooper's airframe or vehicle in their roll call post, like an Airframe column. The portal keeps it per trooper, so you pick it once and every week's post prints it.

## Make the approved list

1. Company or platoon leadership opens **Unit settings** in the sidebar, picks their unit and chooses the **Roll call** tab. The list shows on a company or platoon that flies or drives: it plays DCS, or its leadership ticked **Aviation**, **Armor** or **Combined arms** under **What this unit flies or drives** on the same tab. A tick on a company counts for its platoons too. Battalions and the regiment don't keep one.
2. Under **Airframes and vehicles**, choose whether the list names **Airframes** or **Vehicles**.
3. Type a name, such as F-15E or M1A2 Abrams, and select **Add**. Add as many as the unit uses, then **Save**.
4. Every section under the unit uses this list, unless a unit nearer to it has its own. A platoon's list wins over its company's.
5. To go back to the list above, select **Use the ... list**. A unit with no list above it shows **Remove the list**.

## Pick one for each trooper

1. Open your section's roll call and go to the post step. **Airframes** (or **Vehicles**) sits under the fireteams.
2. Open **Choose airframes** and pick one for each trooper from the dropdown, or **No airframe**.
3. Each pick saves at once and stays with the trooper every week until you change it. A trooper who moves keeps it.
4. A name taken off the list stays on the troopers who have it, marked **(no longer on the list)**, until you pick another.

## Show it in the post

1. In your company's roll call template, `{{airframe}}` prints the trooper's pick inside `{{#troopers}}...{{/troopers}}`. `{{vehicle}}` prints the same.
2. `{{airframe_label}}` prints Airframe or Vehicle, and `{{#airframes_shown}}...{{/airframes_shown}}` shows a column only in sections that have a list, such as `{{#airframes_shown}}[th]{{airframe_label}}[/th]{{/airframes_shown}}`.
3. See [Roll call templates](/docs/admin/rollcall-templates) for a full table row.

> [!good-to-know] Section leaders and everyone above them pick for their troopers; a staff grant only reads. Every list change and pick is in the audit log.
