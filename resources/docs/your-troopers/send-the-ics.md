---
title: Send the ICS to new troopers
summary: Send each new, returning or transferring trooper the right welcome message, filled in for them, and track who has had it.
section: your-troopers
order: 8
updated: 2026-12-15
audience: leader
page: /ics
---

> [!why] Every new trooper should get the ICS from their section staff. The ICS page keeps the message in one place, fills in each trooper's name for you, and shows who still needs it, so nobody is missed when leadership changes.


> [!short]
>
> 1. Choose **ICS** in the sidebar. New troopers who still need it are listed first.
> 2. On a trooper's row, choose **Copy message**, then **Open forum PM**.
> 3. Paste the message in the PM and send it on the forum.
> 4. Back in the portal, choose **Mark sent**.

## Open the ICS page

1. Choose **ICS** in the sidebar. The page is titled Initial Counseling Statement.
2. It opens on your own section. Leaders of a platoon or above pick a section at the top, listed by company. Sections nobody is placed in are left out.
3. New troopers who have not had the ICS are listed first. A trooper counts as new for 30 days after they arrived in the section. A trooper placed before the portal tracked placements shows **Joined before the portal**.
4. How the trooper arrived is in brackets behind their name, and they get the message for it:
   - **Re-enlisted** and the date: they left the Cav and came back. The portal knows this from 06DEC26 on.
   - **Transferred in** and the date, with the unit they came from: they moved here from another unit.
   - **Joined** and the date: anyone else.
   Hover over the line to see what the portal read it from.
5. If the portal got it wrong, change it under the trooper's name in the **Message** list. The first choice, marked **(from the roster)**, goes back to what the portal read. For an incoming transfer you pick yourself, type the unit they came from in the box beside it, and the message uses it. Every change is in the audit log.

## Send it

1. On a trooper's row, choose **Copy message**. The copied text already has their name, rank and unit filled in.
2. Choose **Open forum PM**. A new forum conversation opens with the trooper and the title filled in. Paste the message and send it there.
3. Back in the portal, choose **Mark sent**. The row shows who marked it and when. **Undo** takes the mark away if it was a mistake.

## When more than one leader sends it

The list keeps itself up to date while the page is open, so you see another leader's work without refreshing.

- When a leader copies a trooper's message or opens their PM, the row shows **SGT Doe.J started it 2 min ago** to everyone else. Check with them before you send a second one. The note goes away after 30 minutes, or once the trooper is marked sent.
- If another leader marked the trooper sent before you, **Mark sent** says who did and when instead.

## Send it from the portal

Once S6 switches it on, the portal can send the forum PM for you, from your own forum account. Until then **Send PM** is greyed out.

1. Choose **Send PM** above the list. New troopers who still need it are ticked.
2. Tick the troopers to send it to. With one ticked, the message shows and you can change it before it goes. With several, each gets the message on their row.
3. Choose **Send**. The row shows **Sending PM…**, then **Sent** by you.

The PM comes from your forum account, to the trooper and the section's SL and ASL. It shows in your forum inbox like any PM you send. **Open conversation** opens it on the forum. A leader who is not on it can choose **Join the PM**.

- A trooper with **No forum account** can't be sent one from the portal. Use **Open forum PM**.
- If it could not be sent, the row says why. Send it again, or use **Open forum PM**.
- It can't be sent while you act as someone, because it would come from their account.
- A PSG, PL or anyone above can tick **Always add me to new ICS PMs** above the list. You are then added to every new one in that unit until you untick it or leave the billet.

> [!good-to-know] Nothing goes out until you choose **Send**. Each trooper gets one ICS PM from the portal per section.

## Choose the messages

The section has three messages: one for a new trooper, one for a re-enlistment and one for an incoming transfer. The **Messages** box shows which template the section uses for each, and why: picked for this section, the company default, or the regiment default.

1. To use another one, choose it in the list beside that kind. **The company's choice** goes back to the company default.
2. Choose **Preview** to read it, and **Edit** to open it in Templates.

## Write the messages

1. Go to **Administration**, **Templates**, then the **ICS** tab, and choose **New trooper**, **Re-enlistment** or **Incoming transfer**. Or choose **This section's own templates** on the ICS page.
2. It works like the roll call templates: a company keeps its own and picks a company default, a section can keep its own, and every save is a new version you can roll back. See [Roll call templates](/docs/admin/rollcall-templates) for the steps.
3. Write the message as you would on the forum. **Insert code** adds a code that is filled in for each trooper:
   - `{{display_name}}`: rank and name, such as SPC Doe.J
   - `{{name}}`: the username, such as Doe.J
   - `{{rank}}` and `{{rank_short}}`: the full and the short rank
   - `{{unit}}` and `{{unit_name}}`: the section's designation and its name
   - `{{nickname}}`: the section's nickname
   - `{{sender}}`: your own rank and name
   - `{{from_unit}}`: where a trooper who transferred in came from, empty for anyone else
   - `{{sptime}}`: the section's weekly practice slot, such as Thursdays 0200Z, empty when none is set
   - `{{coc}}`: the section's chain of command up to its battalion, one line per billet, each name linked to their milpac
   - `{{patch}}`: the section's unit patch as an image, or nothing when no unit up the chain has one
   - `{{airframe}}` or `{{vehicle}}`: the airframe or vehicle picked for the trooper on the roll call, empty when none is picked
4. The 😀 button adds an emoji the forum shows, as its forum code (`:grinning:`, `(y)`), the same as in the roll call templates.
5. The preview shows the message filled in for a sample trooper, each emoji code as its emoji.

> [!good-to-know] A section's own ICS templates are written by its SL and ASL and everyone above them. A company's are written by its command. Only Admins edit the regiment defaults. Every save, pick and mark is recorded in the audit log.
