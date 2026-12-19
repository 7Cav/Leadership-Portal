---
title: Audit log
summary: "Every change made in the portal: who, what, when and why."
section: admin
order: 7
audience: admin
page: /settings/audit-log
---

> [!why] When something changed and nobody knows why, the audit log answers it. Every change in the portal is written here in the same step as the change itself, so nothing is missing.

## Find an entry

Open **Administration**, then **Audit log**. The newest entries are first, grouped by day, such as **Mon 07DEC26**. Narrow it with the chips along the top: **User**, **Action**, **Unit** and the dates. A unit includes everything under it. To pick a user, an action or a unit, open its chip and type part of the name, such as "Pike.S", "pike" or "moved". The dates chip opens **From** and **To**, and **More** opens **Target type** and **Target ID**.

Each chip applies as soon as you pick: a date as soon as it is set, a target type or ID when you leave the field or press Enter. Each chip shows what it is set to. Set it back to **Anyone**, **Any action** or **Any unit**, or empty the fields, to drop it, and when nothing matches, **Clear filters** starts again. **Newer** and **Older** at the foot move a page at a time and keep the filters.

![The audit log: the filters at the top and each change with when, who, what and the reason](/guide-img/guides/audit-log.png)

## Read an entry

Each entry is one line that reads as a sentence: who did what, and to what, with the reason beside it, such as "Pike.S moved a unit" over "3/1/A/1-7", and the time in Zulu. A dash under **Reason** means the action does not ask for one and none was given.

**System** means the portal did it itself, such as the roster sync removing an overseer who left active duty. When an Admin acted as someone, the entry says so in red, such as "acting as Vasquez.R", or names the billet. An Admin by billet (a Regimental HQ, S6 1IC or S6 2IC billet an Admin approved) shows like any other Admin. Approving such a billet reads "approved an Admin billet", and rejecting or revoking it "rejected or revoked an Admin billet".

What it was done to names the entry's subject, with its week or date where it has one, such as "Staff report of 1LT Lindqvist.P, week 17OCT26 to 23OCT26" or Roadmap topic "S2 weekly reports". Free text, such as a topic's details, is never shown here.

Starting and stopping view as, and act as, are recorded too. Entries cannot be edited or deleted from the portal.

## See an entry's details

Choose an entry to open its details on the right. **Target** says what it is about, with its type and ID, such as "Unit #7". **What changed** lists each change as before and after, such as "Slot: none → Wed 2359Z". **See it on** links the page that shows what changed now. **Done on** is the page the change was made on, such as **Roll call** or **Settings, Org structure**, opened at the same week or tab. Only pages on the portal are kept, so a change the portal made by itself, and one from before this was kept, has none. **Digest** is a fingerprint of the change, so a record can be proven unchanged since, and the copy button puts the whole digest on the clipboard.

An entry keeps the name it had when it was written, so it still reads the same after what it is about is deleted. Entries from before this was stored are named from what they are about as it is now, without the before and after. An action the portal has no words for yet shows as its key, such as `unit.moved`.

## Sign-ins and sign-outs

Each sign-in reads "signed in", and each sign-out "signed out". A forum account that completed the sign-in but was turned away reads "was refused sign-in", with why, such as "Refused: not linked to a serving 7Cav milpac". A sign-in or a refusal also shows "Via" and the portal address the sign-in was started from, and "Headed to" and the page they were trying to open when they were sent to sign in, such as a link to a report, if there was one.

An Admin who signs out while acting as someone is recorded as themselves. A sign-in that was cancelled, or that the forum could not complete, names nobody and is not recorded here.
