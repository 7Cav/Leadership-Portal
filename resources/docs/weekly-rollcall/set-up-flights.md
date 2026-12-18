---
title: Set up flights
summary: Seat your pilots 1-1 to 1-4, then 2-1, and choose how the roll call post shows the flights.
section: weekly-rollcall
order: 6
audience: leader
---

> [!why] In an aviation section the roll call post lists your troopers by flight, the way they fly on the night.

## Which sections fly

1. A DCS section groups by flights instead of fireteams. Any other section can switch: on the roll call, set **Group by** to **Flights**.
2. Switching back to **Fireteams** keeps the seats, and switching to flights keeps the fireteams, so nothing is lost either way.

## Seat your troopers

1. Open your section's roll call and open **Choose seats**.
2. For each trooper, pick a seat. Seats run 1-1 to 1-4, then 2-1 and so on. Seat 1 of each flight is its flight lead.
3. A flight does not need a lead. Fill any seat first, and the SL and ASL take a seat like anyone else.
4. A seat someone else holds is greyed out. To move a trooper, pick their new seat, or **No flight** to take them out.

## Choose how the post shows them

1. Choose whether flights are **Shown** or **Hidden** in the post.
2. Choose how they are listed: **Leads above the rest** puts each flight lead under the SL and ASL, and **By flight** lists every seat in order, one flight after another.
3. The post shows the seats with no change to your template: the row number column (`{{n}}`) prints each trooper's seat, such as 1-2, and a Role column written for fireteams lists the flight leads. A trooper without a seat gets a dash. For more, such as a Flight column of its own, see [Roll call templates](/docs/admin/rollcall-templates) for a Flight column and a break line above each flight. Write the break line with `{{columns}}` as its width, such as `{tr}{td=colspan:{{columns}}}Flight {{flight_number}}{/td}{/tr}` in an `[XTABLE]`, and it spans the whole table however many columns your template has. For a coloured bar above each flight, named Alpha, Bravo and so on, put `{{group_bar}}` before the trooper row.

## Who may change what

1. A section's leaders seat their troopers and set its display options.
2. Company command can set one rule for every section: fireteams or flights, show or hide them, and leads first. While a company rule is set, the sections' own choice for it shows **Set by company**.
