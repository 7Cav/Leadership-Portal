import { beforeEach, describe, expect, it, vi } from "vitest";
import { mount } from "@vue/test-utils";
import PatchPanel from "../PatchPanel.vue";

const post = vi.fn();
const del = vi.fn();
const copied = vi.fn();

vi.mock("@inertiajs/vue3", async (importOriginal) => ({
    ...(await importOriginal()),
    router: {
        post: (...args) => post(...args),
        delete: (...args) => del(...args),
    },
}));
vi.mock("@/lib/clipboard", () => ({ copyText: (...args) => copied(...args) }));

const ADDRESS = "https://portal.example/patches/5.png";
const factory = (current) =>
    mount(PatchPanel, {
        props: { unitId: 5, patch: { address: ADDRESS, current } },
    });

describe("PatchPanel", () => {
    beforeEach(() => {
        post.mockReset();
        del.mockReset();
        copied.mockReset();
    });

    it("says when the unit has no patch anywhere up the chain, and offers an upload only", () => {
        const wrapper = factory(null);

        expect(wrapper.get('[data-testid="patch-note"]').text()).toContain(
            "No patch yet",
        );
        expect(wrapper.get('[data-testid="patch-upload"]').text()).toBe(
            "Upload patch",
        );
        expect(wrapper.find('[data-testid="patch-remove"]').exists()).toBe(
            false,
        );
        expect(wrapper.find('[data-testid="patch-image"]').exists()).toBe(
            false,
        );
    });

    it("names the unit above whose patch shows, and removes none", () => {
        const wrapper = factory({
            url: `${ADDRESS}?v=abc`,
            own: false,
            from: "C/2-7",
            source: "upload",
        });

        expect(wrapper.get('[data-testid="patch-note"]').text()).toBe(
            "Shown from C/2-7. Upload one to give this unit its own.",
        );
        expect(
            wrapper.get('[data-testid="patch-image"]').attributes("src"),
        ).toBe(`${ADDRESS}?v=abc`);
        expect(wrapper.find('[data-testid="patch-remove"]').exists()).toBe(
            false,
        );
    });

    it("takes only PNG, JPEG and WebP in the file picker, and sends the file as form data", async () => {
        const wrapper = factory({
            url: ADDRESS,
            own: true,
            from: "1/1/C/2-7",
            source: "wiki",
            updatedBy: "Doe.A",
        });
        const input = wrapper.get('[data-testid="patch-file"]');
        const file = new File(["x"], "patch.png", { type: "image/png" });

        expect(input.attributes("accept")).toBe(
            "image/png,image/jpeg,image/webp",
        );
        expect(wrapper.get('[data-testid="patch-note"]').text()).toBe(
            "Imported from the wiki by Doe.A.",
        );
        Object.defineProperty(input.element, "files", { value: [file] });
        await input.trigger("change");

        expect(post).toHaveBeenCalledWith(
            "/units/5/patch",
            { patch: file },
            expect.objectContaining({ forceFormData: true }),
        );
    });

    it("shows the server's refusal, and removes the unit's own patch", async () => {
        post.mockImplementation((url, data, options) => {
            options.onError({ patch: "Animated images are not taken." });
            options.onFinish();
        });
        const wrapper = factory({
            url: ADDRESS,
            own: true,
            from: "1/1/C/2-7",
            source: "upload",
        });
        const input = wrapper.get('[data-testid="patch-file"]');
        Object.defineProperty(input.element, "files", {
            value: [new File(["x"], "a.png")],
        });
        await input.trigger("change");

        expect(wrapper.get('[data-testid="patch-error"]').text()).toBe(
            "Animated images are not taken.",
        );

        await wrapper.get('[data-testid="patch-remove"]').trigger("click");
        expect(del).toHaveBeenCalledWith("/units/5/patch", expect.anything());
    });

    it("copies the address for the wiki", async () => {
        await factory(null)
            .get('[data-testid="patch-address"]')
            .trigger("click");

        expect(copied).toHaveBeenCalledWith(
            ADDRESS,
            "Address copied",
            expect.anything(),
        );
    });
});
