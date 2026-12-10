---
title: Activity log
summary: Which pages someone opened and when, to retrace the steps behind a bug report.
section: admin
order: 8
audience: admin
page: /settings/activity-log
---

> [!why] When someone reports a bug, the audit log shows what they changed but not what they were looking at. The activity log shows the pages they opened, in order, so you can follow the same steps and see the bug yourself.

## Find their visits

1. Open **Settings**, then **Activity log**. The newest visits are first, grouped by day, for every user until you pick one.
2. Open the **User** chip, type part of the name, such as "Pike.S" or "pike", and pick the person. Then set the dates around when the bug happened: open the dates chip for **From** and **To**, and choose **Apply**. Or pick a span, such as **Last 7 days**, which applies at once.
3. **Clear** starts again. The arrows at the foot move a page at a time and keep the filters.

## Read a visit

1. Each row is one page they opened: the time in Zulu and its address, which opens the page. While no user is picked, the row also names who.
2. If they were viewing as someone, the row has a quiet **Viewing as** tag. If an Admin was acting as someone, it says **Acting as** in red.

> [!good-to-know] Only page addresses and times are kept, never what anyone typed. Sign-in addresses and anything that looks like a token are left out. Visits are deleted after 30 days.
