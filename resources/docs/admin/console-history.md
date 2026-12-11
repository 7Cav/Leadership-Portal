---
title: Console history
summary: Every developer console session, who opened it and why, and each line they entered.
section: admin
order: 10
audience: admin
page: /settings/console-history
---

> [!why] The developer console is a shell on the portal's server, so what is done in it must be open to every Admin, not only to the people who hold console access.

## Find a session

1. Open **Administration**, then **Console history**. The newest sessions are first, grouped by day.
2. Pick a person on the **Who** chip, or set **From** and **To**, to narrow the list. Each applies at once.
3. Each row shows when it opened, who opened it and why, how long it lasted, how many lines were entered, and how it ended.

## Read a session

1. Select a row. The panel shows the reason, when they confirmed their 7cav.us sign-in, the address and browser they came from, and how the session ended.
2. **Lines entered** lists every line typed, in order, with its time in Zulu, an empty Enter included. Where the keys typed differ from what the screen showed (a line edited, recalled from history, or typed with echo off), they are shown under it as **Keys typed**, with control keys such as Backspace written ^?.

> [!good-to-know] What the commands printed is never kept. The lines cannot be edited or deleted: each is also an entry in the audit log.
