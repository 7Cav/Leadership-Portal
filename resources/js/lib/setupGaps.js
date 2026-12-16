// The setup a section's roll call needs and does not have (milestone 0.9.0, "Setup gaps say so"): the `setupGaps` prop,
// worked out on the server (App\Commands\Practices\RollcallSetupGaps), each with the code the leader gives S6. This only
// decides where each gap shows, so the page says it once.
//
// `replaces` says which of the page's own messages a gap stands in for: `slot` is the practice slot notice, which keeps
// its button and gains the gap's line; `telemetry` is the practice step's "capture is not set up" notice, left out while
// the gap says it at the top; `post` is why the forum post area is empty, which then reads the gap's words.

/**
 * @param {Array<{code: string, title: string, message: string, replaces: ?string}>} gaps the `setupGaps` prop
 * @param {{state: string, detail: ?string}|null} telemetry the `telemetry` prop
 */
export function setupGapView(gaps, telemetry) {
    const list = gaps ?? [];

    return {
        // The notices of their own, in the server's (code) order.
        notices: list.filter((gap) => gap.replaces !== 'slot'),
        slot: list.find((gap) => gap.replaces === 'slot') ?? null,
        // Only a "not configured" notice: a capture that failed is not a setup gap, and keeps its own notice and Try again.
        coversTelemetry: telemetry?.state === 'not_configured' && list.some((gap) => gap.replaces === 'telemetry'),
        post: list.find((gap) => gap.replaces === 'post') ?? null,
    };
}

// What the empty forum post area says for a gap that leaves no post: the gap's own words, with its code.
export function setupGapPostMessage(gap) {
    return `${gap.title}. ${gap.message}`;
}
