// The roll call's and roster's missing-identity notice (components/home/MissingIdentities.vue), built from the page's own
// rows: each row with `missingGame` (a game name, or null) also carries the warning icon; `missingGameAutomatic` says
// whether that game's server is read. `[{ game, count, automatic, troopers: [{ id, name }] }]`, one entry per game in the
// order first met; empty when everyone is linked.
const nameOf = (trooper) => trooper.displayName ?? [trooper.rankShort, trooper.username].filter(Boolean).join(' ');

export function missingIdentityGroups(troopers = []) {
    const byGame = new Map();
    for (const trooper of troopers) {
        if (!trooper.missingGame) continue;
        if (!byGame.has(trooper.missingGame)) byGame.set(trooper.missingGame, { automatic: false, troopers: [] });
        const group = byGame.get(trooper.missingGame);
        group.troopers.push({ id: trooper.id, name: nameOf(trooper) });
        // `missingGameAutomatic`: whether the game's server is read at all; one game has one answer.
        group.automatic ||= trooper.missingGameAutomatic !== false;
    }

    return [...byGame].map(([game, { automatic, troopers: missing }]) => ({ game, count: missing.length, automatic, troopers: missing }));
}
