import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { enableAutoUnmount, flushPromises, mount } from "@vue/test-utils";
import DiscordPing from "../DiscordPing.vue";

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

const factory = (props = {}) =>
    mount(DiscordPing, {
        props: { sectionId: 7, trooperId: 3, reason: "rollcall-sign", week: "2026-12-12", name: "Able.A", ...props },
    });

describe("DiscordPing", () => {
    it("pings once and says so", async () => {
        postJson.mockResolvedValue({ ok: true, status: 200, data: { message: "Pinged Able.A on Discord.", last: { at: "16 20Z", by: "Vasquez.R", outcome: "sent" } } });
        const wrapper = factory();

        await wrapper.get('[data-testid="discord-ping-button"]').trigger("click");
        await flushPromises();

        expect(postJson).toHaveBeenCalledWith("/discord/ping", { section: 7, trooper: 3, reason: "rollcall-sign", week: "2026-12-12", confirm: false });
        expect(toast.success).toHaveBeenCalled();
        expect(wrapper.get('[data-testid="discord-ping-button"]').attributes("title")).toContain("last 16 20Z by Vasquez.R");
    });

    it("asks inline before pinging again within the hour", async () => {
        postJson.mockResolvedValueOnce({ ok: false, status: 409, data: { confirm: true, message: "Pinged at 16 20Z." } });
        postJson.mockResolvedValueOnce({ ok: true, status: 200, data: { message: "Pinged.", last: null } });
        const wrapper = factory();

        await wrapper.get('[data-testid="discord-ping-button"]').trigger("click");
        await flushPromises();
        expect(wrapper.text()).toContain("Pinged at 16 20Z.");

        await wrapper.get('[data-testid="discord-ping-again"]').trigger("click");
        await flushPromises();
        expect(postJson.mock.calls[1][1].confirm).toBe(true);
        expect(toast.error).not.toHaveBeenCalled();
    });

    it("is disabled when no Discord account is linked", () => {
        const button = factory({ unlinked: true }).get('[data-testid="discord-ping-button"]');

        expect(button.attributes("disabled")).toBeDefined();
        expect(button.attributes("title")).toContain("No Discord account");
    });
});
