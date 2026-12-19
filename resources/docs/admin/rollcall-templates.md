---
title: Roll call templates
summary: Who can edit the templates a roll call post is built from, where to find them, and how to add, edit, switch on and roll back a template.
section: admin
order: 3
audience: leader
page: /settings/templates
updated: 2026-12-18
---

> [!why] Every section's roll call post is built from a template. Leaders can edit their own unit's templates, not only Admins. A mistake in one shows in the roll call post of every section that uses it that week.

## Who can edit which

A section's own templates are edited by its SL and ASL, the platoon command, the company command and everyone above, and anyone an Admin made acting lead of the section or a unit above it. Only that section's roll call can use them. A company's templates are edited by its command (CO, XO, 1SG), the battalion and regiment command above it, and an acting lead of the company. The regiment default is for Admins only; it shows in every company's list and is used when nothing else is picked. Admins can edit all of them. A staff grant, or someone viewing as a leader, can read templates but not change them.

The ICS messages are kept the same way, on the **ICS** tab of the same page. See [Send the ICS to new troopers](/docs/your-troopers/send-the-ics).

## Open the templates

In the sidebar, open **Administration**, then **Templates**. You see it if you can edit at least one unit's templates. Under **Company**, choose the company, and under **Templates of**, choose **The company** for the company's templates or a section for that section's own.

The list under them shows each template with its version and whether sections may use it. **Default** marks the regiment default and **Company's** the company default. Choose one to open it on the right, with two tabs: **Edit** and **Versions**.

## Make your own from the regiment default

The regiment default is only a starting point, so that no section is ever left without a post. Your company or section can have its own: open the company or section, choose **New template**, and it starts as a copy of the template you had open. Change it as you like, then switch it on or pick it on the roll call page. The default itself stays as it is for everyone else.

## Add a template

Open the company or section the template is for, and choose **New template** under the list. Give it a **Name** and a **Reason for the record**, then choose **Add template**. It starts as a copy of the template you had open, or of the default. A company template starts switched on for the company's sections. A section's own template is used only once its leader picks it.

## Edit and preview it

Choose the template in the list. **Edit** opens the editor in **Visual**: the text formatted as the forum shows it, each code as a gold chip named for what it prints (**Trooper name**, **Roll call mark**), and the trooper loop as a row marked **Repeats for each trooper**. **Source** shows the template as written, BBCode and codes, for whoever prefers to type it. Both edit the same text, switching between them changes nothing, and the page remembers which one you used last.

Type into **Visual** as into any text. Select text and use the toolbar for bold, italic, underline, size, colour, centre and a link, or press Ctrl+B, Ctrl+I or Ctrl+U. The toolbar also adds a divider line on a line of its own, an image, a trooper table, and a column after the one the cursor is in (or removes it), in the header and the trooper row alike. **Undo** and **Redo** at the start of the toolbar (or Ctrl+Z and Ctrl+Shift+Z) take a change back and make it again, typing and toolbar changes alike.

![A company template in the visual editor, with the preview filled in for one of its sections below](/guide-img/guides/templates.png)

**Insert code** lists only the codes that can go where the cursor is: the post's own codes (callsign, week, counts, the live images) anywhere, a trooper's own codes as well inside the trooper loop, and the loop itself as well outside it. A chip is deleted whole with Backspace. Deleting either end of a condition (**If Will attend** … **End**) removes the condition but keeps what it showed.

The 😀 button lists only the emoji the forum shows: its smilies first (the 7Cav ones included), then the standard emoji by category. Find one by name, or move through them with the arrow keys and press Enter, and Esc closes the list. It puts in the forum's code, such as `:grinning:` or `(y)`, which the editor shows as typed and the preview shows as the emoji. A code such as `:grinning:` gets a space between it and a word or a code it would touch, since the forum does not read it there, and the code counts towards the template's length.

**Preview**, beside the editor, shows the post as it would be this week, as you type. Beside **Filled with**, pick which section fills it, or **Sample section**. A mistake shows under the editor as you type, with the line and column and the same words the save would be refused with, and **Show in Source** selects it.

**Start from the default**, under the list, fills the editor with the starter template. If the editor has changes that are not saved, it asks first, and **Replace** drops them. Nothing is saved until you save: give a **Reason** and choose **Save as version** with the next number. A template with a mistake is refused, so it never reaches a roll call. Until you save, **Not saved** shows over the editor, and **Discard** puts back the active text.

## Choose what the sections use

Open a company template and tick **Offer to sections**, beside its name, so its sections can pick it, or clear it to stop offering it. Choose **Make company default**, beside its name, on the one sections use when their leader picks nothing. Only a switched-on template can be the company default.

A section's leader picks the template on the roll call page, under **Template**: one of the section's own, a switched-on company template, the regiment default, or **Company default**. The pick is kept for later weeks (see [Run this week's roll call](/docs/weekly-rollcall/run-rollcall)). With no pick, a section uses the company default, else the regiment default, so a post is never blank.

## Versions and rollback

Every save is a new version, and the newest is active. Older ones are listed on the **Versions** tab and never overwritten. **View** shows a version's text, and **Compare with active** shows line by line what it has that the active one does not. To roll back, choose **Make active** on an earlier version, give a **Reason** in the box that opens under the list, and choose **Make active** there. The next roll call post uses it.

A save or a rollback changes the next roll call post in every section using that template. To undo it, make the previous version active, or switch the template off. Every save, switch and activation is in the audit log.

## The template language

Write the BBCode as normal and put codes where the week's data goes. `{{name}}` prints a value.

`{{#troopers}}...{{/troopers}}` repeats for each trooper. `{{#name}}...{{/name}}` shows only when a value or flag is set, and `{{^name}}...{{/name}}` only when it is not.

`{{name|upper}}` and `{{name|lower}}` print a value in capitals or small letters.

### The code list

**Template codes**, folded under the editor on the **Edit** tab, lists every code you can use, with an example. Open it to see them, and copy one with the button beside it. Click one to put it in the template at the cursor, in **Visual** or **Source**. A code not on the list is refused when you save.

### Live roll call marks

To keep each trooper's Signed RC and Attended SP mark current after the post is on the forum, put their live images in the trooper row, inside `{{#troopers}}...{{/troopers}}`: `[IMG]{{rc_image}}[/IMG]` for their roll call answer and `[IMG]{{sp_image}}[/IMG]` for their practice mark, such as `[td][IMG]{{rc_image}}[/IMG][/td]`. Each image shows that one trooper's mark: a green ✓, a red ✗, MU-REQ (make-up requested) or MU (make-up complete), EX, LOA, or `-` when there is none yet. The portal draws it from the marks as they are when the forum fetches it, so a mark changed later shows without pasting the post again (the forum may reuse an image for about a minute). Outside the trooper loop the two codes are refused when you save. An empty image is left out of the post.

### The training date and topic

To show the week's training in the post, use `{{training_date}}` for when practice starts (such as `Wed 20May26 2300Z`) and `{{training_topic}}` for the topic, which is the same one the weekly report shows. Either is empty until it is set, so `{{#training_topic}}Topic: {{training_topic}}{{/training_topic}}` leaves the line out when there is none.

### The chain of command

`{{coc}}` prints the section's chain of command up to its battalion, one line per billet: Assistant Section Leader and Section Leader, Platoon Sergeant and Platoon Leader, the company's First Sergeant, Executive Officer and Commanding Officer, then the battalion's Sergeant Major, Executive Officer and Commanding Officer. Each holder is written as their full rank and milpac name, linked to their milpac on 7cav.us. A billet nobody holds reads `Vacant`, and a lead an Admin assigned ends in `(acting)`. A level the section does not have is left out. For DEVCOM, the 1IC and 2IC are the battalion's Commanding Officer and Executive Officer, and there is no Sergeant Major line. It comes from Org structure, so it changes when a billet does.

`{{coc_levels}}` prints the same chain grouped by level. Each level has a bold heading of its own, `Section Leadership:`, `Platoon Leadership:`, `Company Leadership:` and `Battalion Leadership:`, with its billets on the lines below. Use it instead of `{{coc}}` for a post that lists each level apart.

### Events and classes

`{{events}}` prints the week's events on the 7Cav calendar for the section's game, one per line: the start with its weekday, a colon, then the name linked to the event on the calendar, such as `21NOV26 1900Z (SAT): [url=https://7cav.us/events/1064/]SQUAD | Squad Saturday @1900Z[/url]`. To lay each one out yourself, use `{{#events}}...{{/events}}` with `{{event_name}}`, `{{event_start}}` and `{{event_url}}` (the event's page on the calendar) inside, such as `[LIST]{{#events}}[*]{{event_start}}: [url={{event_url}}]{{event_name}}[/url]{{/events}}[/LIST]`, and `{{^events}}...{{/events}}` for a week with none. It prints nothing when the section has no game or the calendar could not be read. Once the week's report is sent, the post keeps the events it had.

Classes are not among them. `{{classes}}` prints the week's classes the same way: those filed in the game's Classes calendar on the 7Cav calendar, such as a VCTS course. Put them under a heading of their own, such as `Classes this week`, and use `{{#classes}}...{{/classes}}` with the same `{{event_name}}`, `{{event_start}}` and `{{event_url}}` to lay each one out, and `{{^classes}}...{{/classes}}` for a week with none. A template that printed `{{events}}` before 14DEC26 was given a `Classes this week` block after it, so its post kept the classes.

To list events and classes together instead, use `{{events_and_classes}}`: one list in the order they start, printed like `{{events}}`. `{{#events_and_classes}}...{{/events_and_classes}}` lays each one out with the same event codes.

### Who attended practice

`{{sp_attendance}}` prints everyone who attended this roll call's section practice, one per line as short rank and name, senior rank first, such as `SGT Jay.JH`. It lists the section's troopers marked as attended and the guests listed at the practice: troopers from other sections and staff. A make-up done at another practice is not on it. It is empty when nobody attended, so put a heading above it inside `{{#sp_attendance}}...{{/sp_attendance}}` to leave the heading out then.

### The nickname

`{{nickname}}` prints the section's nickname, as an Admin set it on Org structure: the section's own, else its platoon's. It is empty when neither has one, so `{{#nickname}}"{{nickname}}"{{/nickname}}` leaves the quotes out then. In the preview an empty nickname shows as a red **Note: no nickname found** that links to the section on Org structure, where an Admin sets it. The post you copy never carries the note: it prints nothing there.

### Milpac links and rank insignia

Inside the trooper loop, `{{name_link}}` prints the trooper's name like `{{name}}`, linked to their milpac page on 7cav.us, such as `[url=https://7cav.us/rosters/profile/12345/]Jay.JH[/url]`. A trooper with no milpac page gets just the name. To link something else, such as the rank and name, `{{milpac_url}}` is only the address: write `[url={{milpac_url}}]{{display_name}}[/url]`.

To put rank and name in columns of their own, give each its own cell: `[td]{{rank_short}}[/td][td]{{name_link}}[/td]`. `{{rank_insignia}}` prints the rank as its insignia image instead of words, sized so every rank looks the same, such as `[td]{{rank_insignia}}[/td]`. A rank Cav has no insignia for prints its short rank in words.

### Pasting a forum roll call

You can paste a roll call you already post on the forum, as it is, and put codes in it. A table written with the forum's `[XTABLE]` (rows and cells in braces, such as `{tr}{td}...{/td}{/tr}`) is kept exactly as written and posts the same way. **Visual** and the **Preview** both draw it as a table: type in its cells, add or remove a column, and a cell's options (such as `colspan` and `bcolor`) stay as written. Column widths cannot be dragged in an `[XTABLE]`, because the forum draws its columns at their own widths. To repeat a row for each trooper, put `{{#troopers}}` before its `{tr}` and `{{/troopers}}` after its `{/tr}`.

### The unit patch

`{{patch}}` prints the section's unit patch as an image 200 pixels high, or the patch of the nearest unit above it when the section has none. With no patch anywhere up the chain it prints nothing. A unit's patch is set on its **Unit settings**, **Unit look** tab (see [Set your unit's patch](/docs/your-troopers/unit-patch)).

### Skill badges

Inside the trooper loop, `{{qualification}}` prints the image of the trooper's skill badge from their milpac, and `{{qualification_name}}` its name. Which badge depends on the trooper's MOS: wings for aviation (Master, Senior or Army Aviator, then the Aircrew badges), the Cavalry Spurs for armor and cavalry scouts, and the Combat or Expert Field Medical Badge for medics. The highest one they hold is shown. A badge only counts in a section that plays the game it was earned in, which the award's citation names, or else the milpac record from the day of the award. Arma wings don't show in a DCS section. Both codes are empty for a trooper without a badge, so a Wings column reads `{{#qualification}}[img width="60px" height="auto"]{{qualification}}[/img]{{/qualification}}{{^qualification}}-{{/qualification}}`. A badge in an `[img]` with no width shows 60px wide; give the tag a width of your own, such as `[img width="40px" height="auto"]`, to change it. The badges are read from the milpacs once a day, so a new award shows the next day.

### Airframes and vehicles

Inside the trooper loop, `{{airframe}}` prints the airframe or vehicle the trooper's section leaders picked for them on the roll call, from the approved list their platoon or a unit above it keeps on its **Unit settings**, **Roll call** tab. `{{vehicle}}` prints the same value, for units that crew vehicles. Both are empty when nothing is picked. Outside the loop, `{{airframe_label}}` prints Airframe or Vehicle, as the list says, and `{{#airframes_shown}}...{{/airframes_shown}}` shows what is inside only in sections that have a list. An Airframe column reads `{{#airframes_shown}}[th]{{airframe_label}}[/th]{{/airframes_shown}}` in the heading row and `{{#airframes_shown}}[td]{{#airframe}}{{airframe}}{{/airframe}}{{^airframe}}-{{/airframe}}[/td]{{/airframes_shown}}` in the trooper row (see [Set airframes and vehicles](/docs/weekly-rollcall/airframes-and-vehicles)).

### Aviator callsigns

Inside the trooper loop, `{{wings_callsign}}` prints the trooper's aviator callsign in the AO the section is in, as the AO's HQ set it on the trooper's page. It is empty for a trooper without one, so a column reads `{{#wings_callsign}}{{wings_callsign}}{{/wings_callsign}}{{^wings_callsign}}-{{/wings_callsign}}`. The story behind a callsign is never printed (see [Give aviator callsigns](/docs/your-troopers/aviator-callsigns)).

### Flights

In a section that shows its flights, `{{n}}` prints each trooper's seat instead of a row number (a dash for a trooper without one), and `{{#fireteams_shown}}` holds too, so a Role column written for fireteams lists the flight leads: a template need not change. `{{flight}}` inside the trooper loop also prints the trooper's seat, such as 1-2, and `{{flight_number}}` the number of their flight. Both are empty for a trooper with no seat and while the section hides its flights. `{{#is_flight_lead}}...{{/is_flight_lead}}` shows for seat 1 of each flight, and `{{#flight_start}}...{{/flight_start}}` for the first trooper listed in each flight, so a break line above each flight reads `{{#flight_start}}{tr}{td=colspan:{{columns}}}Flight {{flight_number}}{/td}{/tr}{{/flight_start}}` in an `[XTABLE]` (see [Table width](#table-width) for `{{columns}}`). Outside the loop, `{{#flights_shown}}...{{/flights_shown}}` shows what is inside only when the section shows flights and has a trooper in a seat, so a Flight column reads `{{#flights_shown}}[th]Flight[/th]{{/flights_shown}}` in the heading row and `{{#flights_shown}}[td]{{#flight}}{{flight}}{{/flight}}{{^flight}}-{{/flight}}[/td]{{/flights_shown}}` in the trooper row (see [Set up flights](/docs/weekly-rollcall/set-up-flights)).

### Table width

To make a column narrower or wider, drag the line between two columns in **Visual**, as in the forum's editor. The widths go into the post the way the forum writes them, as `[th width="25%"]` on the table's first row, and the **Preview** shows them. Double click the line to take a table's widths away.

`{{columns}}` prints how many columns the table it is written in has, counted when the post is written out: the widest row, other than rows that span the table themselves. A row of one cell that spans the whole table therefore still fits when you add a column, or when a column only some sections show (such as Flight or Airframe) is left out. In the forum's `[XTABLE]` write `{tr}{td=colspan:{{columns}}}...{/td}{/tr}`, which the forum draws as one wide cell. The forum's plain `[TABLE]` cannot merge cells, so there `[TR][TD colspan="{{columns}}"]...[/TD][/TR]` posts as one cell followed by empty cells to the end of the row. Outside a table `{{columns}}` prints nothing.

### Fireteam and flight bars

`{{group_bar}}` puts a bar above each fireteam or flight, as A/ACD's roll call does: a dark row as wide as the table, with the group's name in its own colour (Alpha green, Bravo blue, then orange, red, purple and teal). Put it inside the trooper loop, just before the trooper row: `{{#troopers}}{{group_bar}}{tr}...{/tr}{{/troopers}}`. It prints at the first trooper of each group while the section lists its troopers by fireteam or by flight, and nothing otherwise. The forum draws the dark band only in an `[XTABLE]`; in a plain `[TABLE]` the bar is the coloured name followed by empty cells. Flights are named in the company's alphabet too, so flight 1 is Alpha. To build a break line of your own, `{{group}}` prints the group's name and `{{#group_start}}...{{/group_start}}` shows at the first trooper of each group.
