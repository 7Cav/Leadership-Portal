import { makeupPmTitle } from "@/lib/makeupPm";
import { isLocked, signatureOf } from "@/lib/rollcall";
import { weekEnding } from "@/lib/forumDate";

// "PM the unsigned" (0.9.0): one forum conversation to everyone still unsigned on the roll call, or to everyone who owes
// a make-up. Like the make-up PM (`makeupPm.js`) the portal never writes to the forum: this is a link to the forum's
// own "Start conversation" form (XenForo 2 `conversations/add`) with the recipients and the title filled in. XenForo
// reads several recipients from `to`, comma separated, into the form's recipient box; the leader writes the message
// and sends it from the forum.

// The most recipients one link names. XenForo caps how many members one conversation may invite, per user group
// ("Maximum number of users invited to conversation"), and refuses the form when there are more. Its default for
// registered members is 5, the lowest a leader can have, so a longer list is split into several links of at most 5.
export const PM_RECIPIENT_CAP = 5;

// Who on the roll call has not signed: no signature yet, leaving out a trooper on LOA and one excused automatically
// (a recruit's or a transfer's first week), who are not asked to sign. The server's Discord message reads the same.
export function unsignedTroopers(troopers = []) {
    return troopers.filter(
        (trooper) => !isLocked(trooper) && signatureOf(trooper) === "unsigned",
    );
}

// "Roll call: please sign, Week Ending 18DEC26".
export function unsignedPmTitle(week) {
    return `Roll call: please sign, Week Ending ${weekEnding(week)}`;
}

// The links that open conversations to `troopers` titled `title`: `[{ url, names }]`, each naming at most `cap`
// recipients in roll call order. A trooper with no forum username cannot be PM'd and is returned in `left` instead.
// No links without a usable forum address.
export function groupPmLinks(baseUrl, troopers, title, cap = PM_RECIPIENT_CAP) {
    const base = String(baseUrl ?? "")
        .trim()
        .replace(/\/+$/, "");
    const left = troopers.filter(
        (trooper) => !String(trooper.name ?? "").trim(),
    );
    const names = [
        ...new Set(
            troopers
                .map((trooper) => String(trooper.name ?? "").trim())
                .filter(Boolean),
        ),
    ];
    if (!/^https?:\/\/[^/\s]+/i.test(base)) return { links: [], left };

    const size = Math.max(1, cap);
    const links = [];
    for (let i = 0; i < names.length; i += size) {
        const chunk = names.slice(i, i + size);
        links.push({
            url: `${base}/conversations/add?to=${encodeURIComponent(chunk.join(","))}&title=${encodeURIComponent(title)}`,
            names: chunk,
        });
    }

    return { links, left };
}

// The unsigned's links for the week (`YYYY-MM-DD`, its start).
export function unsignedPm(baseUrl, troopers, week) {
    return groupPmLinks(
        baseUrl,
        unsignedTroopers(troopers),
        unsignedPmTitle(week),
    );
}

// The links to those who owe a make-up, from the page's `makeupOwedList()` (`[{ trooper, weeks }]`): titled for every
// week any of them owes, as the single make-up PM is for one trooper.
export function makeupGroupPm(baseUrl, owed = []) {
    const weeks = owed.flatMap((row) => row.weeks ?? []);

    return groupPmLinks(
        baseUrl,
        owed.map((row) => row.trooper),
        makeupPmTitle(weeks),
    );
}

// What a link reads as: "PM on the forum", or "PM 1 to 5" and "PM 6 to 8" (or "PM 6") when the list is split.
export function groupPmLabel(links, index) {
    if (links.length < 2) return "PM on the forum";
    const from =
        links
            .slice(0, index)
            .reduce((sum, link) => sum + link.names.length, 0) + 1;
    const to = from + links[index].names.length - 1;

    return to === from ? `PM ${from}` : `PM ${from} to ${to}`;
}
