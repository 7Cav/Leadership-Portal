import { beforeEach, describe, expect, it, vi } from "vitest";
import { reactive } from "vue";
import { mount } from "@vue/test-utils";
import Ics from "../Ics.vue";

const page = reactive({
    url: "/ics",
    props: { forum: { baseUrl: "https://7cav.us" } },
});
const post = vi.fn();
const put = vi.fn();
const get = vi.fn();
const copied = vi.fn();

vi.mock("@inertiajs/vue3", async (importOriginal) => ({
    ...(await importOriginal()),
    Head: { template: "<head></head>" },
    router: {
        post: (...args) => post(...args),
        put: (...args) => put(...args),
        get: (...args) => get(...args),
    },
    usePage: () => page,
}));
vi.mock("@/lib/clipboard", () => ({ copyText: (...args) => copied(...args) }));

const CODES = {
    display_name: "Rank and name",
    name: "Username",
    sender: "Your rank and name",
};
const SECTION = { id: 47, designation: "1/1/B/2-7", name: "Hammer" };
const trooper = (id, overrides = {}) => ({
    id,
    displayName: `PVT Doe${id}.J`,
    username: `Doe${id}.J`,
    joinedAt: "2026-12-01T12:00:00Z",
    isNew: true,
    sent: null,
    message: `Hello PVT Doe${id}.J`,
    ...overrides,
});

const factory = (props = {}) =>
    mount(Ics, {
        props: {
            sections: [SECTION, { id: 48, designation: "2/1/B/2-7", name: "" }],
            section: SECTION,
            title: "ICS: 1/1/B/2-7",
            canMark: true,
            message: {
                body: "Hello {{display_name}}",
                from: {
                    unitId: 47,
                    designation: "1/1/B/2-7",
                    own: true,
                    updatedAt: null,
                    updatedBy: "SSG Leader.A",
                },
            },
            editable: [
                {
                    unitId: 47,
                    designation: "1/1/B/2-7",
                    name: "Hammer",
                    body: "Hello {{display_name}}",
                },
            ],
            troopers: [
                trooper(1),
                trooper(2, {
                    isNew: false,
                    joinedAt: null,
                    sent: { at: "2026-11-01T12:00:00Z", by: "SSG Leader.A" },
                }),
            ],
            counts: { total: 2, sent: 1, newWaiting: 1 },
            codes: CODES,
            starter: "Hello {{display_name}}, welcome.",
            ...props,
        },
        global: { stubs: { teleport: true } },
    });

describe("Ics page", () => {
    beforeEach(() => {
        post.mockReset();
        put.mockReset();
        get.mockReset();
        copied.mockReset();
    });

    it("lists the section, where its message comes from and the counts", () => {
        const wrapper = factory();

        expect(wrapper.get('[data-testid="ics-message-from"]').text()).toBe(
            "This section's own message, last saved by SSG Leader.A.",
        );
        expect(wrapper.get('[data-testid="ics-message-body"]').text()).toBe(
            "Hello {{display_name}}",
        );
        expect(wrapper.get('[data-testid="ics-counts"]').text()).toContain(
            "1 of 2 sent",
        );
        expect(wrapper.get('[data-testid="ics-counts"]').text()).toContain(
            "1 new trooper waits",
        );
        expect(wrapper.get('[data-testid="ics-row-2"]').text()).toContain(
            "Joined before the portal",
        );
    });

    it("names the unit above when the section uses that one's message, and the starter when none", () => {
        expect(
            factory({
                message: {
                    body: "x",
                    from: { unitId: 3, designation: "1/B/2-7", own: false },
                },
            })
                .get('[data-testid="ics-message-from"]')
                .text(),
        ).toBe(
            "The message of 1/B/2-7, used by every section under it that has none of its own.",
        );
        expect(
            factory({ message: { body: "x", from: null } })
                .get('[data-testid="ics-message-from"]')
                .text(),
        ).toContain("The portal's starting text");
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

    it("offers no marking and no editing to a viewer who may only read", () => {
        const wrapper = factory({ canMark: false, editable: [] });

        expect(wrapper.find('[data-testid="ics-mark"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="ics-unmark"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="ics-edit"]').exists()).toBe(false);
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
});
