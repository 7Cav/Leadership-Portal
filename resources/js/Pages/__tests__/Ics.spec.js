import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import { mount } from "@vue/test-utils";
import Ics from "../Ics.vue";

const page = reactive({
    url: "/ics",
    props: { forum: { baseUrl: "https://7cav.us" } },
});
const post = vi.fn();
const get = vi.fn();
const reload = vi.fn();
const copied = vi.fn();

vi.mock("@inertiajs/vue3", async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: "<head></head>" },
    router: {
        post: (...args) => post(...args),
        get: (...args) => get(...args),
        reload: (...args) => reload(...args),
    },
    usePage: () => page,
}));
vi.mock("@/lib/clipboard", () => ({ copyText: (...args) => copied(...args) }));

const SECTION = { id: 47, designation: "1/1/B/2-7", name: "Hammer" };
const trooper = (id, overrides = {}) => ({
    id,
    displayName: `PVT Doe${id}.J`,
    username: `Doe${id}.J`,
    type: "ics_new_trooper",
    joinedAt: "2026-12-01T12:00:00Z",
    from: null,
    signal: "placed",
    detected: overrides.type ?? "ics_new_trooper",
    isNew: true,
    sent: null,
    message: `Hello PVT Doe${id}.J`,
    ...overrides,
});
const message = (type, label, overrides = {}) => ({
    type,
    label,
    name: "Regiment default",
    source: "default",
    version: 1,
    body: `Hello {{display_name}} (${label})`,
    count: 1,
    picker: {
        options: [
            {
                id: 1,
                name: "Regiment default",
                isRegimentDefault: true,
                isSection: false,
                version: 1,
            },
            {
                id: 9,
                name: "Hammer ICS",
                isRegimentDefault: false,
                isSection: true,
                version: 2,
            },
        ],
        picked: null,
        moved: null,
    },
    edit: `/settings/templates?type=${type}&company=3&template=1`,
    ...overrides,
});

const factory = (props = {}) =>
    mount(Ics, {
        props: {
            sections: [SECTION, { id: 48, designation: "2/1/B/2-7", name: "" }],
            section: SECTION,
            title: "ICS: 1/1/B/2-7",
            canMark: true,
            canPick: true,
            messages: [
                message("ics_new_trooper", "New trooper", {
                    name: "Hammer ICS",
                    source: "picked",
                    version: 2,
                    picker: { ...message("x", "x").picker, picked: 9 },
                }),
                message("ics_reenlistment", "Re-enlistment"),
                message("ics_transfer", "Incoming transfer", { count: 0 }),
            ],
            sectionTemplates:
                "/settings/templates?type=ics_new_trooper&section=47",
            troopers: [
                trooper(1),
                trooper(2, {
                    isNew: false,
                    joinedAt: null,
                    sent: { at: "2026-11-01T12:00:00Z", by: "SSG Leader.A" },
                }),
                trooper(3, {
                    type: "ics_reenlistment",
                    joinedAt: "2026-12-03T12:00:00Z",
                    signal: "returned",
                }),
                trooper(4, {
                    type: "ics_transfer",
                    joinedAt: "2026-12-02T12:00:00Z",
                    from: "2/2/B/1-7",
                    signal: "moved",
                }),
            ],
            counts: { total: 4, sent: 1, newWaiting: 3 },
            ...props,
        },
        global: { stubs: { teleport: true } },
    });

describe("Ics page", () => {
    beforeEach(() => {
        post.mockReset();
        get.mockReset();
        reload.mockReset();
        copied.mockReset();
    });
    afterEach(() => vi.useRealTimers());

    it("lists each kind of message with the template the section uses and why, and the counts", () => {
        const wrapper = factory();
        const first = wrapper.get(
            '[data-testid="ics-message-ics_new_trooper"]',
        );

        expect(first.get('[data-testid="ics-message-from"]').text()).toBe(
            "Hammer ICS, picked for this section, version 2",
        );
        expect(
            first
                .get('[data-testid="ics-message-body-ics_new_trooper"]')
                .text(),
        ).toBe("Hello {{display_name}} (New trooper)");
        expect(
            wrapper
                .get(
                    '[data-testid="ics-message-ics_reenlistment"] [data-testid="ics-message-from"]',
                )
                .text(),
        ).toBe("Regiment default, version 1");
        expect(
            wrapper.get('[data-testid="ics-message-ics_transfer"]').text(),
        ).toContain("0 troopers");
        expect(wrapper.get('[data-testid="ics-counts"]').text()).toContain(
            "1 of 4 sent",
        );
        expect(wrapper.get('[data-testid="ics-counts"]').text()).toContain(
            "3 new troopers wait",
        );
        expect(
            wrapper
                .get('[data-testid="ics-edit-ics_transfer"]')
                .attributes("href"),
        ).toBe("/settings/templates?type=ics_transfer&company=3&template=1");
    });

    it("says how each trooper arrived, when, from where for a transfer, and which message they get", () => {
        const wrapper = factory({ canMark: false });
        const line = (id) =>
            wrapper.get(
                `[data-testid="ics-row-${id}"] [data-testid="ics-joined"]`,
            );

        const more = (id) => wrapper.get(`[data-testid="ics-row-${id}"] [data-testid="ics-joined-more"]`).text();

        // How they arrived sits in brackets behind the name; the rest on the line under it.
        expect(wrapper.get('[data-testid="ics-row-1"]').text()).toMatch(/\(Joined 01DEC26\)/);
        expect(line(1).text()).toBe("(Joined 01DEC26)");
        expect(more(1)).toBe("New in the last 30 days · New trooper message");
        expect(line(2).text()).toBe("(Joined before the portal)");
        expect(line(3).text()).toBe("(Re-enlisted 03DEC26)");
        expect(more(3)).toBe("New in the last 30 days · Re-enlistment message");
        expect(line(3).attributes("title")).toContain("come back to the Cav");
        expect(line(4).text()).toBe("(Transferred in 02DEC26 from 2/2/B/1-7)");
        expect(more(4)).toBe("New in the last 30 days · Incoming transfer message");
        expect(line(4).attributes("title")).toContain("another unit");
    });

    it("keeps each message row to one line, its text under a Preview toggle", async () => {
        const wrapper = factory();
        const body = wrapper.get('[data-testid="ics-message-body-ics_new_trooper"]');
        expect(body.element.style.display).toBe("none");

        await wrapper.get('[data-testid="ics-preview-ics_new_trooper"]').trigger("click");
        expect(body.element.style.display).toBe("");
        expect(wrapper.get('[data-testid="ics-edit-ics_transfer"]').text()).toBe("Edit");
    });

    it("picks another template of a kind for the section, or goes back to the company's", async () => {
        const wrapper = factory();
        const select = wrapper.get(
            'select[data-testid="ics-pick-ics_reenlistment"]',
        );

        await select.setValue("9");
        expect(post).toHaveBeenCalledWith(
            "/ics/47/templates",
            { type: "ics_reenlistment", template_id: 9 },
            expect.anything(),
        );

        // The picker waits for the answer before another pick.
        expect(
            wrapper
                .get('select[data-testid="ics-pick-ics_new_trooper"]')
                .attributes("disabled"),
        ).toBeDefined();
        post.mock.calls[0][2].onFinish();
        await wrapper.vm.$nextTick();
        await wrapper
            .get('select[data-testid="ics-pick-ics_new_trooper"]')
            .setValue("");
        expect(post).toHaveBeenLastCalledWith(
            "/ics/47/templates",
            { type: "ics_new_trooper", template_id: null },
            expect.anything(),
        );
    });

    it("copies the trooper's filled-in message and links the forum's new conversation to them", async () => {
        const wrapper = factory();
        const row = wrapper.get('[data-testid="ics-row-1"]');

        await row.get('[data-testid="ics-copy"]').trigger("click");
        expect(copied).toHaveBeenCalledWith(
            "Hello PVT Doe1.J",
            "Message copied",
            expect.anything(),
        );
        expect(row.get('[data-testid="ics-pm"]').attributes("href")).toBe(
            "https://7cav.us/conversations/add?to=Doe1.J&title=ICS%3A%201%2F1%2FB%2F2-7",
        );
    });

    it("marks a trooper sent, and undoes a mark", async () => {
        const wrapper = factory();

        await wrapper
            .get('[data-testid="ics-row-1"] [data-testid="ics-mark"]')
            .trigger("click");
        expect(post).toHaveBeenCalledWith(
            "/ics/47/troopers/1",
            { sent: true },
            expect.anything(),
        );

        await wrapper
            .get('[data-testid="ics-row-2"] [data-testid="ics-unmark"]')
            .trigger("click");
        expect(post).toHaveBeenLastCalledWith(
            "/ics/47/troopers/2",
            { sent: false },
            expect.anything(),
        );
    });

    it("offers no marking and no picking to a viewer who may only read", () => {
        const wrapper = factory({ canMark: false, canPick: false });

        expect(wrapper.find('[data-testid="ics-mark"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="ics-unmark"]').exists()).toBe(false);
        expect(
            wrapper.find('[data-testid="ics-pick-ics_new_trooper"]').exists(),
        ).toBe(false);
        expect(
            wrapper.find('[data-testid="ics-section-templates"]').exists(),
        ).toBe(false);
    });

    it("opens another section from the picker", async () => {
        const wrapper = factory();

        await wrapper
            .get(
                '[data-testid="ics-section"] select, select[data-testid="ics-section"]',
            )
            .setValue("48");
        expect(get).toHaveBeenCalledWith(
            "/ics",
            { section: "48" },
            expect.anything(),
        );
    });
    it("leaves a note for the other leaders when a leader copies a message or opens the PM, once", async () => {
        const wrapper = factory();

        await wrapper
            .get('[data-testid="ics-row-1"] [data-testid="ics-copy"]')
            .trigger("click");
        expect(post).toHaveBeenCalledWith(
            "/ics/47/troopers/1/started",
            {},
            expect.objectContaining({ only: ["troopers", "counts"] }),
        );

        // Opening the PM of a trooper already marked leaves none.
        post.mockReset();
        const pm = wrapper.get(
            '[data-testid="ics-row-2"] [data-testid="ics-pm"]',
        );
        pm.element.addEventListener("click", (event) => event.preventDefault());
        await pm.trigger("click");
        expect(post).not.toHaveBeenCalled();

        // Nor does a viewer who may only read.
        const reader = factory({ canMark: false });
        await reader
            .get('[data-testid="ics-row-1"] [data-testid="ics-copy"]')
            .trigger("click");
        expect(post).not.toHaveBeenCalled();
    });

    it("shows who started on a trooper's message, and who sent it when, by roster name", () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date("2026-12-07T08:05:00Z"));
        const wrapper = factory({
            troopers: [
                trooper(1, {
                    started: {
                        at: "2026-12-07T08:01:00Z",
                        byName: "SGT Vasquez.R",
                        byYou: false,
                    },
                }),
                trooper(3, {
                    started: {
                        at: "2026-12-07T08:04:50Z",
                        byName: "SGT Me.A",
                        byYou: true,
                    },
                }),
                trooper(2, {
                    sent: {
                        at: "2026-12-07T07:40:00Z",
                        by: "Leader.A",
                        byName: "SSG Leader.A",
                    },
                }),
            ],
        });

        expect(
            wrapper
                .get('[data-testid="ics-row-1"] [data-testid="ics-started"]')
                .text(),
        ).toBe("SGT Vasquez.R started it 4 min ago");
        expect(
            wrapper
                .get('[data-testid="ics-row-3"] [data-testid="ics-started"]')
                .text(),
        ).toBe("You started it");
        expect(
            wrapper
                .get('[data-testid="ics-row-2"] [data-testid="ics-sent"]')
                .text(),
        ).toMatch(/^Sent 07DEC26 07.40Z by SSG Leader\.A$/);
    });

    it("reloads the list every few seconds while in view, not while a mark is on its way, and stops when left", async () => {
        vi.useFakeTimers();
        const wrapper = factory();

        vi.advanceTimersByTime(10000);
        expect(reload).toHaveBeenCalledWith(
            expect.objectContaining({
                only: ["troopers", "counts"],
                preserveScroll: true,
            }),
        );

        reload.mockReset();
        await wrapper
            .get('[data-testid="ics-row-1"] [data-testid="ics-mark"]')
            .trigger("click");
        vi.advanceTimersByTime(10000);
        expect(reload).not.toHaveBeenCalled();

        wrapper.unmount();
        vi.advanceTimersByTime(30000);
        expect(reload).not.toHaveBeenCalled();
    });

    it("shows why a mark was refused, such as another leader marking first", async () => {
        const wrapper = factory();

        await wrapper
            .get('[data-testid="ics-row-1"] [data-testid="ics-mark"]')
            .trigger("click");
        post.mock.calls[0][2].onError({
            ics: "SGT Vasquez.R already marked this trooper sent on 07DEC26 07 40Z. The list now shows it.",
        });
        await wrapper.vm.$nextTick();
        expect(wrapper.get('[data-testid="ics-error"]').text()).toContain(
            "SGT Vasquez.R already marked",
        );
    });
    it("groups the section picker by company", () => {
        const wrapper = factory({
            sections: [
                { ...SECTION, company: "Bravo Company B/2-7" },
                { id: 48, designation: "2/1/B/2-7", name: "", company: "Bravo Company B/2-7" },
                { id: 49, designation: "1/1/A/2-7", name: "", company: "Alpha Company A/2-7" },
            ],
        });
        const groups = wrapper.findAll('[data-testid="ics-section"] optgroup');

        expect(groups.map((group) => group.attributes("label"))).toEqual(["Bravo Company B/2-7", "Alpha Company A/2-7"]);
        expect(groups[0].findAll("option")).toHaveLength(2);
    });

    it("shows Send via IMO.Bot greyed out once above the list until it is switched on, and only to a leader who may mark", () => {
        const wrapper = factory();
        const bot = wrapper.get('[data-testid="ics-bot"]');

        expect(bot.get("button").attributes("disabled")).toBeDefined();
        expect(bot.attributes("title")).toContain("Not switched on yet");
        expect(wrapper.findAll('[data-testid="ics-bot"]')).toHaveLength(1);
        expect(
            wrapper
                .find('[data-testid="ics-row-1"] [data-testid="ics-bot"]')
                .exists(),
        ).toBe(false);
        expect(
            factory({ canMark: false })
                .find('[data-testid="ics-bot"]')
                .exists(),
        ).toBe(false);
    });

    it("lets a leader pick which message a trooper gets, say where a transfer came from, or go back to what the portal read", async () => {
        const wrapper = factory({
            troopers: [
                trooper(1),
                trooper(5, {
                    type: "ics_transfer",
                    detected: "ics_new_trooper",
                    signal: "picked",
                    from: null,
                }),
            ],
        });
        const kind = (id) => wrapper.get(`[data-testid="ics-kind-${id}"]`);

        expect(kind(1).element.value).toBe("");
        expect(kind(1).find("option").text()).toContain(
            "New trooper (from the roster)",
        );
        expect(wrapper.find('[data-testid="ics-from-1"]').exists()).toBe(false);

        await kind(1).setValue("ics_reenlistment");
        expect(post).toHaveBeenLastCalledWith(
            "/ics/47/troopers/1/kind",
            { type: "ics_reenlistment", from_unit: null },
            expect.objectContaining({ preserveScroll: true }),
        );

        post.mock.lastCall[2].onFinish();
        await wrapper.vm.$nextTick();
        expect(kind(5).element.value).toBe("ics_transfer");
        await wrapper.get('[data-testid="ics-from-5"]').setValue("1/1/A/1-7");
        expect(post).toHaveBeenLastCalledWith(
            "/ics/47/troopers/5/kind",
            { type: "ics_transfer", from_unit: "1/1/A/1-7" },
            expect.anything(),
        );

        post.mock.lastCall[2].onFinish();
        await wrapper.vm.$nextTick();
        await kind(5).setValue("");
        expect(post).toHaveBeenLastCalledWith(
            "/ics/47/troopers/5/kind",
            { type: null, from_unit: null },
            expect.anything(),
        );

        expect(
            factory({ canMark: false })
                .find('[data-testid^="ics-kind-"]')
                .exists(),
        ).toBe(false);
    });

    describe("IMO.Bot switched on", () => {
        const on = { available: true, autoAdd: [{ unitId: 9, name: "1/B", on: false }] };

        it("previews one trooper's message, lets the leader edit it, and sends what they wrote", async () => {
            post.mockClear();
            const wrapper = factory({
                bot: on,
                troopers: [trooper(1, { hasForum: true, isNew: true, message: "Welcome" })],
            });

            await wrapper.get('[data-testid="ics-bot-open"]').trigger("click");
            const text = wrapper.get('[data-testid="ics-bot-text"]');
            expect(text.element.value).toBe("Welcome");
            await text.setValue("Welcome aboard");
            await wrapper.get('[data-testid="ics-bot-send"]').trigger("click");

            expect(post).toHaveBeenCalledWith(
                expect.stringMatching(/\/bot$/),
                { messages: { 1: "Welcome aboard" } },
                expect.any(Object),
            );
        });

        it("says Sending while IMO.Bot has it, names a trooper with no forum account, and offers Join on a bot PM", () => {
            const wrapper = factory({
                bot: on,
                troopers: [
                    trooper(1, { hasForum: true, bot: { status: "sending", error: null, joined: false } }),
                    trooper(2, { hasForum: false }),
                    trooper(3, {
                        hasForum: true,
                        sent: { at: "2026-12-15T10:00:00Z", by: "a", byName: "SGT A", via: "bot", conversationUrl: "https://forum.test/conversations/5/" },
                        bot: { status: "sent", error: null, joined: false },
                    }),
                ],
            });

            expect(wrapper.find('[data-testid="ics-row-1"] [data-testid="ics-bot-sending"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="ics-row-2"] [data-testid="ics-no-forum"]').exists()).toBe(true);
            expect(wrapper.find('[data-testid="ics-row-3"] [data-testid="ics-join"]').exists()).toBe(true);
            expect(wrapper.get('[data-testid="ics-row-3"] [data-testid="ics-sent"]').text()).toContain("by IMO.Bot");
            expect(wrapper.find('[data-testid="ics-auto-add-9"]').exists()).toBe(true);
        });
    });
});
