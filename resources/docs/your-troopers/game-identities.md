---
title: Link a trooper's in-game identity
summary: Record each trooper's player ID, one per game, so the game server's data finds them.
section: your-troopers
order: 1
updated: 2026-12-18
audience: leader
page: /game-identities
---

> [!why] The game server knows players by their player ID. Once a trooper is linked, their attendance at a captured practice is marked for you.

## Open Game identities

Choose **Game identities** in the sidebar. Every serving trooper in your units is listed, with a column for each game. A linked game shows the ID, only its end for a long Steam, EOS, Epic or Reforger ID, and its kind where the game takes more than one. A missing one shows **Add**, in red for the game their unit plays.

The page opens on **Missing** followed by the game, such as **Missing HLL**: the troopers with no link for the game their unit plays. **Missing any game** also shows troopers missing only other games, and is left out when that is everyone. **No ID on any game** shows the troopers with no identity at all, and **Everyone** shows them all. Admins also see **Kept identities**.

![Game identities: how many are linked on each game, the tabs, and an Add for each missing game](/guide-img/guides/game-identities.png)

Admins see every unit, and so every game, at once. The game select above the figures narrows the page to the troopers whose unit plays one game, with that game's figure and column only. **No unit game** shows the troopers whose unit plays none, and **All games** shows everyone again.

Only the game a trooper's unit plays is needed. Links on other games are optional: they help when a trooper turns up on another game's server, but nothing warns about them. The figures at the top show, for each game, how many of the troopers whose unit plays it are linked. A game no unit of yours plays counts everyone and says it is optional.

## Link a trooper

Choose **Add** in the trooper's row, under the game. A panel opens on the right with the form for that game. (Choose the trooper's name instead to see every identity they have.) Enter the game's ID for them; the page says which ID that game uses, and their identity is shown by it. Choose **Link identity**. Each trooper has one identity per game. After a save the panel moves on to the next game they are missing, and closes when none is left.

**Add identity** in the panel opens on the game the trooper's unit plays, set on Org structure or inherited from the unit above, while they have no identity for it. A unit with no game set opens on the game most of its troopers have linked. Once that game is filled in, it opens on another game they are still missing.

If the ID already belongs to another trooper, the panel says who has it, and **Link identity** stays off until you change the ID. One ID belongs to one trooper, so remove it there first if it was linked to the wrong person.

## Fill in from the game server

On a Hell Let Loose game, an Xbox, PlayStation or Epic ID is 32 characters that tell you nothing about the player. The game server can say which kind of ID it is and what the player is called in game. Enter the 32-character ID on the form and **Fill in from game server** appears under it. Choose it, and the ID kind and the gamertag are filled in from what the server knows. Nothing is saved yet: check them and choose **Link identity**. If no server has seen the player, the page says so and you choose the kind yourself. A saved identity with no gamertag, or with a kind that does not fit, also offers **Fill in from game server**, and that one saves the change straight away.

The gamertag is shown under the ID as **Gamertag (from game server)** when the server gave it, or **Gamertag** when you typed it. A player can change their gamertag at any time, so it is only there to help you recognise them. Attendance is always matched on the ID, never on the gamertag.

## Link a Steam or Epic account to every game

A Steam ID is the same in every Steam game, and an Epic ID the same in every Epic game, so you can enter it once. Choose the trooper, a game, and **Steam ID** or **Epic ID** as the ID kind if the game asks for more than one. Enter the ID, tick **Also link it on every game that uses this Steam account** (or Epic account), and choose **Link identity**. The line under the tick names the other games it covers. Every active game that asks for that kind of ID is linked in one go, including a game whose server is not read yet.

A Steam ID is checked with Steam when you save it, on one game or on every game. If Steam has no account with that ID, nothing is saved and the page says so. If Steam cannot be reached, the ID is saved without the check.

Nothing is linked at all if the ID already belongs to another trooper on one of those games, or if this trooper already has a different ID of that kind on one. The message names each trooper and game, so you know what to fix first. A game where the trooper already has the same ID is left as it is.

Each identity says how it was made: **Typed** for one entered on a single game, **From account** for one linked to every game, **From rollcall** for one linked from an unmatched player, and **Auto** for one the portal linked on its own.

## Links the portal makes on its own

Every night the portal looks for the troopers with no identity on a game, and links them itself when the game's **training** servers leave no doubt who they are. Public servers are never read. It looks at the practices captured on that game, any section's, and then at the training servers over the last six weeks (45 days).

It links a trooper only when three things are all true. Their in-game name must hold their whole forum username, such as `[7Cav] PFC Ortega.M` for **Ortega.M**. Of the last five sessions their name was seen in, the same ID must have been there in at least two, with no other ID seen under their name. And the name must fit no other trooper, while the ID belongs to nobody and was not dismissed. Anything less is left for you, as before.

A new link also marks the trooper present at their own section's captured practices that saw them, in weeks not sent or confirmed yet. A manual or leave mark is never changed. The section's leader gets a message in the bell listing the troopers it linked; a leader who ran **Find missing IDs** themselves sees the result on the page instead.

### Find missing IDs now

Choose **Find missing IDs** at the top of the page to run the same search for the troopers you lead, without waiting for the night. It takes a few minutes. Reload the page to see what it linked, and what it left for you and why.

### Undo a wrong link

Choose the trooper's name, then **Undo automatic link** next to the game, and confirm. The link goes, and the portal never links that trooper to that ID on its own again. You can still link them by hand. Attendance it already marked stays, so change it on the roll call if it was wrong.

## Troopers missing an identity

When a trooper you lead has no identity for the game their unit plays, a warning shows at the top of **Home**, of the section's roll call and of the roster, and a warning icon sits beside their name. The game server cannot see them, so their practice attendance and make-ups will not be recorded automatically. The warning goes away once they are linked here. Departed troopers, groups such as ELOA or Reservists, and units with no game set are left out.

Any of the game's ID kinds counts, so a Steam ID or an Epic ID both clear it, except on a game that takes an EOS ID, such as Hell Let Loose: Vietnam. Its servers log every player by their EOS ID, so only an EOS ID clears the warning there, and the warning asks for one by name. Capture still finds a trooper linked by a Steam, Xbox or PlayStation ID through their game server profile, but link the EOS ID to be sure.

On a game whose attendance is marked by hand, such as Battlefield 6, nothing is missed without a link, so there is no warning at the top of the page. Only the icon beside each name stays, as a reminder to link them when you can.

## Change or remove one

Choose **Edit** next to the game, change it, and choose **Save changes**. Or choose **Remove**: only that game's identity goes, even if it came from an account, and their past attendance stays as it is. When the same Steam or Epic ID is linked on more than one game, the identity offers to remove it everywhere, named after its kind, such as **Remove Steam ID everywhere**. The page names each game first, and you choose the button again to confirm. Every identity of the trooper's with that ID goes, however it was made.

You can also link a player straight from a captured practice's roll call: see [Link or dismiss an unmatched player](/docs/weekly-rollcall/unmatched-players).
