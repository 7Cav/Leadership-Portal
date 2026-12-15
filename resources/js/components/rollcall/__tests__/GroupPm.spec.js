import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { enableAutoUnmount, flushPromises, mount } from "@vue/test-utils";
import GroupPm from "../GroupPm.vue";
import { groupPmLinks } from "@/lib/groupPm";

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }));
vi.mock("vue-sonner", () => ({ toast }));
const postJson = vi.hoisted(() => vi.fn());
vi.mock("@/lib/postJson", () => ({ postJson }));

enableAutoUnmount(afterEach);
beforeEach(() => {
    postJson.mockReset();
    toast.success.mockReset();
    toast.error.mockReset();
});

const troopers = (n) =>
    Array.from({ length: n }, (_, i) => ({
        id: i + 1,
        cavId: 100 + i,
        name: `Name${i + 1}.X`,
    }));
const factory = (props = {}) =>
    mount(GroupPm, {
        props: {
            sectionId: 7,
            week: "2026-12-12",
            kind: "unsigned",
            label: "3 unsigned",
            pm: groupPmLinks("https://7cav.us", troopers(3), "T"),
            ...props,
        },
    });

describe("GroupPm", () => {
    it("links one forum PM to everyone, and offers no Discord message unless cavbot2 is configured", () => {
        const wrapper = factory();

        expect(
            wrapper
                .findAll('[data-testid="group-pm-unsigned-link"]')
                .map((a) => a.text()),
        ).toEqual(["PM on the forum (opens the forum in a new tab)"]);
        expect(
            wrapper.find('[data-testid="group-pm-unsigned-discord"]').exists(),
        ).toBe(false);
    });

    it("draws one link per split, and names who has no forum account", () => {
        const wrapper = factory({
            pm: groupPmLinks(
                "https://7cav.us",
                [...troopers(7), { id: 9, cavId: 4321, name: null }],
                "T",
            ),
        });

        expect(
            wrapper.findAll('[data-testid="group-pm-unsigned-link"]'),
        ).toHaveLength(2);
        expect(
            wrapper.get('[data-testid="group-pm-unsigned-left"]').text(),
        ).toBe("No forum account: #4321");
    });

    it("messages them on Discord and says how it went", async () => {
        postJson.mockResolvedValue({
            ok: true,
            status: 200,
            data: { message: "Sent to 2. 1 has no Discord linked: Name3.X." },
        });
        const wrapper = factory({ discord: true });

        await wrapper
            .get('[data-testid="group-pm-unsigned-discord"]')
            .trigger("click");
        await flushPromises();

        expect(postJson).toHaveBeenCalledWith("/rollcall/7/discord/unsigned", {
            week: "2026-12-12",
        });
        expect(toast.success).toHaveBeenCalledWith("Sent on Discord", {
            description: "Sent to 2. 1 has no Discord linked: Name3.X.",
        });
    });

    it("says nothing was sent when CavBot is down", async () => {
        postJson.mockResolvedValue({
            ok: false,
            status: 503,
            data: {
                message: "CavBot could not be reached. Nothing was sent.",
                unavailable: true,
            },
        });
        const wrapper = factory({
            discord: true,
            kind: "makeup",
            label: "1 owes a make-up",
        });

        await wrapper
            .get('[data-testid="group-pm-makeup-discord"]')
            .trigger("click");
        await flushPromises();

        expect(toast.error).toHaveBeenCalledWith("Not sent on Discord", {
            description: "CavBot could not be reached. Nothing was sent.",
        });
    });
});
