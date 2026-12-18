import { makeupPmTitle } from "@/lib/makeupPm";
import { isLocked, signatureOf } from "@/lib/rollcall";
import { weekEnding, weekLabel } from "@/lib/forumDate";

// "PM the unsigned" (0.9.0): one forum conversation to everyone still unsigned on the roll call, or to everyone who owes
// a make-up. Like the make-up PM (`makeupPm.js`) the portal never writes to the forum: this is a link to the forum's
// own "Start conversation" form (XenForo 2 `conversations/add`) with the recipients, the title and a first draft of the
// message filled in. XenForo reads several recipients from `to`, comma separated, into the form's recipient box, and
// `message` into the editor; the leader reads it, changes what they like and sends it from the forum.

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

// "Roll call: please sign, week ending 18DEC26".
export function unsignedPmTitle(week) {
    return `Roll call: please sign, week ending ${weekEnding(week)}`;
}

// The line that points at the week's roll call thread, or nothing while the thread link is not known yet.
function threadLine(threadUrl) {
    const url = String(threadUrl ?? "").trim();

    return /^https?:\/\/[^/\s]+/i.test(url)
        ? [`Roll call thread: ${url}`, ""]
        : [];
}

// The draft message to the unsigned: what to do and where, with the week's roll call thread when it is known.
export function unsignedPmMessage(week, threadUrl = null) {
    return [
        `You have not signed the roll call for the week ending ${weekEnding(week)} yet. Please sign it by replying in the roll call thread.`,
        "",
        ...threadLine(threadUrl),
        "Thanks,",
    ].join("\n");
}

// The draft message to those who owe a make-up: the weeks owed, oldest first, what to do about it, and the roll call
// thread of the week on screen when it is known.
export function makeupPmMessage(weeks = [], threadUrl = null) {
    const labels = [
        ...new Set(
            weeks.filter((week) => /^\d{4}-\d{2}-\d{2}$/.test(String(week))),
        ),
    ]
        .sort()
        .map(weekLabel);
    const owed = labels.length
        ? `You owe a section practice make-up for the ${labels.length === 1 ? "week" : "weeks"} ${labels.join(", ")}.`
        : "You owe a section practice make-up.";

    return [
        `${owed} Please attend another section's practice and let me know which one and when, so I can mark it on the roll call.`,
        "",
        ...threadLine(threadUrl),
        "Thanks,",
    ].join("\n");
}

// The links that open conversations to `troopers` titled `title`, with `message` as the draft when given:
// `[{ url, names }]`, each naming at most `cap` recipients in roll call order. A trooper with no forum username cannot
// be PM'd and is returned in `left` instead. No links without a usable forum address.
export function groupPmLinks(
    baseUrl,
    troopers,
    title,
    cap = PM_RECIPIENT_CAP,
    message = "",
) {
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
            url: `${base}/conversations/add?to=${encodeURIComponent(chunk.join(","))}&title=${encodeURIComponent(title)}${message ? `&message=${encodeURIComponent(message)}` : ""}`,
            names: chunk,
        });
    }

    return { links, left };
}

// The unsigned's links for the week (`YYYY-MM-DD`, its start), the draft naming the week's roll call thread when known.
export function unsignedPm(baseUrl, troopers, week, threadUrl = null) {
    return groupPmLinks(
        baseUrl,
        unsignedTroopers(troopers),
        unsignedPmTitle(week),
        PM_RECIPIENT_CAP,
        unsignedPmMessage(week, threadUrl),
    );
}

// The links to those who owe a make-up, from the page's `makeupOwedList()` (`[{ trooper, weeks }]`): titled for every
// week any of them owes, as the single make-up PM is for one trooper, with a draft naming those weeks and the roll call
// thread of the week on screen when known.
export function makeupGroupPm(baseUrl, owed = [], threadUrl = null) {
    const weeks = owed.flatMap((row) => row.weeks ?? []);

    return groupPmLinks(
        baseUrl,
        owed.map((row) => row.trooper),
        makeupPmTitle(weeks),
        PM_RECIPIENT_CAP,
        makeupPmMessage(weeks, threadUrl),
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
