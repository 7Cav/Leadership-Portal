---
title: Staff grants
summary: Let someone without a leadership billet read a unit, without ever changing anything there.
section: admin
order: 2
audience: admin
page: /settings/staff-grants
updated: 2026-12-10
---

> [!why] Staff such as S1 need to see units they do not command. A grant gives read access only: the holder can open the unit's roster, roll call, reports and game identities, and can never mark, send or change anything there.

## Find someone's access

The page lists everyone with access beyond their own billet down the left: the staff with a grant, the Admins by billet (marked with a shield) and the Regimental HQ staff. Search by name or unit above the list. A dot marks someone who needs a look: a grant that ends or lapses within 7 days or already has, a holder who no longer serves, a grant on an inactive unit, or an Admin billet they hold waiting for a decision. The Admins and Regimental HQ staff come first, in command order (Commanding Officer, Executive Officer, Chief of Staff, the deputies, Command Sergeant Major, then the staff), then the grant holders, those needing a look first. While nobody holds a grant the list is headed **Admins** and the page says there are no staff grants yet; choose **Grant scope** to open the form.

Choose a person to see their access on the right: what their billet gives them (Admin by billet, or the whole regiment from Regimental HQ), then each grant as a card with its unit, when it was granted and how it ends.

## Grant or revoke scope

1. Open **Administration**, then **Staff grants**.
2. Choose **Grant scope** at the top, or **Add a grant** on the person.
3. Choose the **Staff member** and the unit under **Scope over**. The grant covers the unit and everything under it.
4. Under **Ends**, leave **No end**, or choose **Ends on a date** or **Lapses until renewed** and pick 7, 30 or 90 days or a date.
5. Give a reason and choose **Grant scope**.
6. To take a grant back, choose **Revoke** on its card, give a reason and choose **Revoke grant**. The holder loses read access to that unit on their next page load. To undo it, grant it again. Granting and revoking are both in the audit log.

## End dates and renewals

A grant with an end date counts until 23 59Z on that day. From then on it gives no access.

- **Ends on a date**: the grant is revoked for good, and the audit log records it. Give a new grant if they need it again.
- **Lapses until renewed**: the grant stops working and shows **Lapsed since** the date until someone renews it. Choose **Renew** on its card: it opens there, with a reason. Leave the date empty and it moves on by the same number of days, counted from today if it had already lapsed, or pick the date it lapses next.

To change or remove an end date, choose **Change end** on the grant's card, pick the new one or **No end**, and give a reason. Grants that end or lapse within 7 days are listed first, marked in amber, and their holder comes first among the grant holders.

> [!good-to-know] A grant only counts while its holder is a serving trooper. When they leave the Cav, it stops counting at once and is shown as lapsed.

> [!good-to-know] A grant on a unit an Admin deactivated on Org structure stays listed, tagged **Inactive unit**, so you can revoke it. It gives no access while the unit is inactive, and works again once the unit is reactivated. Only Admins see these grants.

> [!good-to-know] Regimental HQ staff, such as the Chief of Staff and the Adjutants General, need no grant. They read the whole regiment, and are Admins once an Admin approves their billet.

## See who is Admin by billet

Choose **Admin billets** under the people; it says how many are approved and how many wait. Under **Admins by billet**, the page lists every approved billet: its title and group, everyone who holds it now (a billet can have more than one holder, such as two Adjutants General), and when and by whom it was approved. Whoever holds one of these billets is an Admin because of the billet, not a grant. They lose it as soon as they leave the billet or stop serving. Where they sit in the org structure does not matter, so the S6 1IC and 2IC in the S6 department count too.

A billet tagged **Not an Admin billet** is in a group, or has a title, that can no longer make an Admin, so its holders are not Admins.

The Regimental HQ staff placed on the regiment are in the people list, with "The whole regiment, read-only, by placement on Regimental HQ" under what their billet gives. They read the whole regiment whether or not their billet is approved, until Cav moves them to a billet outside Regimental HQ.

## Revoke an Admin billet

1. Under **Admin billets**, **Admins by billet**, choose **Revoke** next to the billet.
2. Give a reason. It goes to the audit log as a rejection.

Its holders stop being Admins on their next page load, and the billet moves up to **Waiting for a decision** as rejected. You cannot revoke the billet you hold yourself; it is marked **Your own**.

## Approve an Admin billet

Every Regimental HQ billet the org import finds, and the S6 1IC and S6 2IC billets, is listed under **Admin billets**, **Waiting for a decision**, as waiting for an Admin. Each row shows the billet's title and group now, who holds it (or **Vacant**), and its status. Approved billets move down to **Admins by billet**.

1. Choose **Approve** to make whoever holds the billet an Admin, or **Reject** to leave it a plain billet.
2. Give a reason. It goes to the audit log.

> [!good-to-know] When the Cav renames a billet or moves it to another group, the billet waits here again, tagged **Renamed**, with "approved as" and the old names beside its group. Its holder stops being an Admin until someone approves the new names. A rejected billet stays rejected until its name changes.

> [!good-to-know] A billet moved out of Regimental HQ, or an S6 1IC or S6 2IC billet renamed to another title, is tagged **Not an Admin billet** and cannot be approved. Reject it, or wait for Cav to move it back or restore its title.

> [!good-to-know] You cannot approve or reject the billet you hold yourself. Ask another Admin.

While any billet waits, Admins see a count beside **Staff grants** in the sidebar. Rejected billets do not count.
