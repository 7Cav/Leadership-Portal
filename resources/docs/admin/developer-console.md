---
title: Developer console
summary: A shell on the portal's server, for the people given console access, with the live logs beside it.
section: admin
order: 11
audience: admin
page: /settings/console
---

> [!why] Checking a failed job or the logs used to mean asking someone with access to the server. The console gives that shell in the portal, with every line recorded.

## Who has it

Only people given console access see **Developer › Console**. It is granted from the server, never in the portal, and only to an Admin. It is not offered while you act as someone, view as someone, or are in the tutorial.

## Open a session

1. Open **Developer**, then **Console**.
2. Write why you are opening it, such as "LOA sync failed twice tonight". Admins see this in **Console history** beside every line you enter.
3. Select **Open session**. If you signed in to 7cav.us more than 15 minutes ago, the button reads **Confirm on 7cav.us and open**: you go to 7cav.us to confirm it is you and come straight back, and the session then opens on its own.

## Work in it

1. The terminal is `sh` in the portal's server, in `/var/www/html`, as `www-data`. Copy with **Ctrl+Shift+C** and paste with **Ctrl+Shift+V**; **Ctrl+C** still stops a command.
2. Press **Ctrl+K**, or select **Commands**, for common commands. Choosing one puts it at the prompt. Nothing runs until you press **Enter**.
3. The **+** beside the tabs opens another shell, each its own session. The tools on the right find in the scrollback, change the text size, show or hide the logs, and go full screen.
4. The **Logs** panel follows today's log from every container. Pause it, filter by level or by container, search it, and select **Context** on an entry to see its details.

## How it ends

1. A session closes after 30 minutes without input; 2 minutes before, a warning offers **Stay connected**. It always closes 4 hours after it opened; a tab added later without signing in again closes with the tab it was added beside.
2. **End session**, signing out, reloading the page, or losing your console access ends it within seconds. The scrollback stays readable until you leave the page.

> [!good-to-know] Every line you enter is recorded, in tinker too, but never what it prints: what the screen shows, and the keys you typed where they differ. If a line cannot be recorded, or is longer than 10,000 characters, it does not run and the session closes.

> [!warning] Keys typed at a hidden prompt, such as a password prompt, are recorded too, and every Admin can read Console history. Never type a secret into the console: read it from the environment or a file instead.
