// The contact links beside a trooper's name (#1228): their milpac, a new forum PM to them, and their Discord profile.
// Only links: the PM opens the forum's own "Start conversation" form (XenForo 2 `conversations/add`, as the makeup PM
// does), and the leader writes and sends it there. Each builder answers null when there is nothing to link to, so the
// caller draws no icon.

// A Discord user id: a snowflake of 17 to 20 digits, as the roster sync keeps it (`CavRosterEntry::DISCORD_ID`).
const DISCORD_ID = /^\d{17,20}$/;

// Where a Discord link opens: the web client in a new tab, or the installed Discord app.
export const DISCORD_TARGETS = ['browser', 'app'];

// The forum URL that opens a new conversation to `username`, or null with no username or no usable forum address.
export function pmUrl(baseUrl, username) {
    const base = String(baseUrl ?? '').trim().replace(/\/+$/, '');
    const to = String(username ?? '').trim();
    if (!to || !/^https?:\/\/[^/\s]+/i.test(base)) return null;

    return `${base}/conversations/add?to=${encodeURIComponent(to)}`;
}

// The trooper's Discord profile: `https://discord.com/users/{id}` for the browser, `discord://-/users/{id}` for the
// app. Null for anything but a snowflake, so a stray value never becomes a link.
export function discordUrl(discordId, target) {
    const id = String(discordId ?? '').trim();
    if (!DISCORD_ID.test(id) || !DISCORD_TARGETS.includes(target)) return null;

    return target === 'app' ? `discord://-/users/${id}` : `https://discord.com/users/${id}`;
}
