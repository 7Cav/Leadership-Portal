---
title: Write the changelog
summary: Read what changed in the portal, and for the changelog editors, add and import entries.
section: basics
order: 8
updated: 2026-11-15
audience: everyone
page: /changelog
---

> [!why] The changelog tells everyone what changed in the portal. A dot on **Changelog** in the sidebar means there is an entry you have not seen yet.

## Read the changelog

Choose **Changelog** under Help in the sidebar. The newest date is at the top, and dates are Zulu days. Under the page title you see how many changes are recorded and since which date. **Major changes** lists the bigger changes, and **Full changelog** lists every change, the major ones too. Choose either heading to open or close it. An entry with a small arrow in front of it has more to say: choose the arrow to open it, and again to close it.

The chips above the columns show only one kind of change: **Major**, **Added**, **Changed**, **Fixed**, **Removed** or **Security**, with **All** to show everything again. The filter applies to both columns. Changes that start with "Security:" carry a Security badge. If you see **Show technical and security items** next to the chips, tick it to also list behind-the-scenes work such as security fixes and updates. They are marked Technical, and a **Technical** chip appears. The page remembers your open headings, filter and tick in this browser.

Admins choose whether technical and security items are available to everyone with **Make technical and security items available to everyone**, behind the gear button (**Changelog settings**) at the top of the page. When it is off, only the changelog editors see them. The same place shows when the portal was last deployed.

## Add entries

Only the changelog editors can change the changelog, and only while signed in as themselves, never while someone acts as them, during View as, or in the tutorial. Choose **Add**, or **Add entry** on the blue "Changelog outdated" bar that shows after a new version goes live. Check the **Date**, which starts at today in Zulu.

Write one change per row, in plain words that say what changed for the reader. Use the names on the portal's own buttons and pages and keep it to one short sentence. Pick its tag at the start of the row: Added (the default), Changed, Fixed, Removed or Security. The tag is saved at the start of the text, such as "Fixed: Roster sort", so you do not type it. Press Enter, or choose the plus at the end of a row, to add a row below it. To add several empty rows at once, set the number next to **Add 3 rows** and choose it. Remove a row with its bin.

Every change goes in the full changelog. Tick **Major change** under a row to also list it under **Major changes**, or **Technical** for behind-the-scenes and security work; a change is never both. Picking the Security tag ticks Technical for you and keeps it ticked, since a security fix is always behind-the-scenes work. For a security fix, say what was fixed, not how it could be abused.

To italicize a feature name, wrap it in asterisks, such as "Fixed some access checks where \*Act as\* and your own milpac page meet". The page shows it in italics, and two asterisks on each side make it bold. Nothing else in the text is formatted. To say more about a change, tick **Add additional information** under its row and write it in Markdown. Raw HTML is removed.

To change several rows at once, tick the box at the start of each one, or **Select all** above the rows. Hold Shift while you tick a box to also tick every row between it and the last one you ticked. A bar then shows how many are selected, with **Set type**, **Mark major**, **Unmark major**, **Mark technical**, **Unmark technical**, **Remove** and **Clear selection**. Security rows stay technical, so **Mark major** skips them and says how many it skipped.

When you are done, choose the add button under the rows. It counts the entries, such as **Add 2 entries**, and leaves empty rows out. The bar goes away for both editors.

## Edit or delete an entry

Point at the entry and choose the pencil, change it, and choose **Save changes**. You can change the tag, or tick or clear **Major change** or **Technical**, there too. To remove it, choose the bin, give a reason, and choose **Delete entry**.

## Delete all entries

Choose **Delete all**. The dialog says how many entries go, such as "Delete all 265 entries?". Choose **Delete all** in the dialog and every entry leaves the page for everyone. For 72 hours a bar at the top says when they were deleted and until when you can bring them back. Choose **Restore** on it to bring every entry back as it was.

> [!good-to-know] If you delete all again within the 72 hours, **Restore** brings back both sets and the 72 hours start again. After 72 hours the deleted entries are gone for good.

## Import many entries at once

Choose **Bulk import** and paste Markdown like this:

```
## 2026-10-29
- One change per line
  Indented lines under a change are its additional information.
- Another change
- [major] A bigger change
- [technical] Dependency updates
```

Start a change with `[major]` to also list it under **Major changes**, or with `[technical]` to mark it as technical. The marker is not saved as part of the text, and a change cannot have both. Choose **Preview** and fix any line it lists as wrong. Leave **Skip changes that already exist on the same date** ticked to leave out entries you already have; the preview marks them. Then choose **Import**.

## Reword entries

Choose **Export**. The page downloads every entry as a Markdown file in the same shape as the import, with each change ending in its id, such as `{#42}`. Change the text, the date or the `[major]` and `[technical]` markers of the entries you want to reword, and keep the id at the end of each line. Lines you do not change can stay or go.

Choose **Bulk import**, paste the file, and choose **Preview**. It counts the new, updated and unchanged entries, and marks each line **Updated** or **Unchanged**. Choose **Import**. An updated entry keeps its place and is not shown as new, and a line without an id is added as a new entry. A line whose id no entry has, such as one deleted since the export, is refused with its line number; remove the id to add it as a new entry instead.

## Dismiss the bar

When a new version needs no entry, choose **Dismiss** on the bar. It stays away until the next version goes live.
