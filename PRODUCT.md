# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Volunteer leaders of the 7th Cavalry Gaming Regiment (section, platoon and company leaders, their HQ staff, and commanders above them). They use the portal on desktop once or several times a week, around game nights, with light or dark theme as personal preference. Jobs: run the weekly roll call for their unit, close the week with a report that rolls up the chain of command, send their staff report, and spot troopers who are drifting towards inactive.

## Product Purpose

An attendance-and-reporting workspace that replaces the chain of Google Sheets leadership kept by hand. Roll calls are pre-filled from game-server telemetry where possible, attendance rolls up the configured chain of command into per-echelon weekly reports, and a finished report is pushed to the unit's Sheet only on the leader's explicit confirmation. Success: leaders spend minutes, not hours, on the weekly cycle and prefer the portal over the Sheets (pilot gate: at least 75% of pilot section and platoon leaders).

## Positioning

The only tool that knows the 7Cav week, the chain of command and the game servers at once: numbers are entered once at section level and arrive correct at every echelon above.

## Operating Context

- The Cav week runs Saturday to Friday in UTC (Zulu); the weekly report is due at the end of it.
- Sign-in is SSO only, through the 7cav.us forum account. The forum stays the source of record for identity, rank, roster and LOA; the portal reads, never writes back.
- Roll call output is a BBCode post pasted on the forum.
- Visibility is billet-scoped and enforced on the server; admins can view as another leader.

## Capabilities and Constraints

- Stack: Laravel + Inertia + Vue 3, Tailwind 4, shadcn-vue (reka-ui) primitives owned in `resources/js/components/ui`, Phosphor icons, Storybook for components.
- Feedback after one month of testing (December 2026): too cluttered, too much information, especially on Home, Rollcall, Reports, and stacked banners and notices.
- Military shorthand (SP, LOA, NCO, MOS, Zulu, milpac) is never expanded in the interface.
- In-place feedback over toasts; no silent failures: stale or degraded data is labelled with its source and last sync time.

## Brand Commitments

- Name: 7Cav Leadership Portal. Crest: the 1st Cavalry Division shield (`public/assets/cav-shield.png`); unit guidons.
- Colours: cavalry gold as the single accent on olive-tinted neutrals, in light and dark.
- Voice: second person, verb-first, plain; no emoji in the interface.

## Evidence on Hand

Real unit names, ranks, billets and attendance come from the 7Cav roster API and game servers; demo data in Settings › Demo data. No user testimonials or metrics beyond the one-month testing feedback above.

## Product Principles

- Show what needs the leader this week; everything else is one click away, not on screen.
- Enter once, correct everywhere: never ask a leader to retype a number the system already has.
- Exceptions speak, normal stays quiet: status colour is for state that needs a decision.
- Nothing becomes official without the leader's confirmation.

## Accessibility & Inclusion

WCAG 2.2 AA: text contrast 4.5:1 (gold as text needs the deeper shade on light surfaces), visible focus, keyboard reachable, status never by colour alone.
