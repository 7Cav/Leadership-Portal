import { describe, expect, it } from "vitest";
import {
    groupPmLabel,
    groupPmLinks,
    makeupGroupPm,
    makeupPmMessage,
    PM_RECIPIENT_CAP,
    unsignedPm,
    unsignedPmMessage,
    unsignedPmTitle,
    unsignedTroopers,
} from "../groupPm";

// "PM the unsigned" (0.9.0): links to the forum's own "Start conversation" form with every recipient and a title filled
// in, split at the forum's recipient cap. The portal never sends anything to the forum.

const query = (url) => Object.fromEntries(new URL(url).searchParams);
const trooper = (id, name, extra = {}) => ({
    id,
    cavId: 1000 + id,
    name,
    rollcall: "unsigned",
    status: null,
    loa: null,
    excused: null,
    ...extra,
});

describe("unsignedTroopers", () => {
    it("keeps those with no signature, leaving out the signed, those on LOA and those excused automatically", () => {
        const troopers = [
            trooper(1, "Able.A"),
            trooper(2, "Baker.B", { rollcall: "will_attend" }),
            trooper(3, "Charlie.C", { loa: { state: "covered" } }),
            trooper(4, "Delta.D", { excused: "recruit" }),
            trooper(5, "Echo.E", { status: "loa" }),
            trooper(6, "Foxtrot.F", { rollcall: "excused" }),
            trooper(7, "Golf.G", { loa: { state: "needs_review" } }),
        ];

        expect(unsignedTroopers(troopers).map((t) => t.id)).toEqual([1, 7]);
    });
});

describe("unsignedPm", () => {
    it("titles the conversation for the week in the house date style", () => {
        expect(unsignedPmTitle("2026-12-12")).toBe(
            "Roll call: please sign, week ending 18DEC26",
        );
    });

    it("opens one conversation to every unsigned trooper, comma separated, with the title filled in", () => {
        const { links, left } = unsignedPm(
            "https://7cav.us/",
            [
                trooper(1, "Able.A"),
                trooper(2, "Baker.B"),
                trooper(3, "Signed.S", { rollcall: "will_attend" }),
            ],
            "2026-12-12",
        );

        expect(left).toEqual([]);
        expect(links).toHaveLength(1);
        expect(
            links[0].url.startsWith("https://7cav.us/conversations/add?"),
        ).toBe(true);
        expect(query(links[0].url)).toEqual({
            to: "Able.A,Baker.B",
            title: "Roll call: please sign, week ending 18DEC26",
            message: unsignedPmMessage("2026-12-12"),
        });
        expect(links[0].url).toContain(
            "to=Able.A%2CBaker.B&title=Roll%20call%3A%20please%20sign%2C%20week%20ending%2018DEC26&message=",
        );
    });

    it("drafts the message with the week's roll call thread when it is known", () => {
        const thread = "https://7cav.us/threads/roll-call.123/";
        const { links } = unsignedPm(
            "https://7cav.us",
            [trooper(1, "Able.A")],
            "2026-12-12",
            thread,
        );

        expect(query(links[0].url).message).toBe(
            "You have not signed the roll call for the week ending 18DEC26 yet. Please sign it by replying in the roll call thread.\n\n" +
                `Roll call thread: ${thread}\n\nThanks,`,
        );
        expect(unsignedPmMessage("2026-12-12", "not a link")).not.toContain(
            "Roll call thread",
        );
    });

    it("leaves out and returns a trooper with no forum username", () => {
        const nameless = trooper(2, null);
        const { links, left } = unsignedPm(
            "https://7cav.us",
            [trooper(1, "Able.A"), nameless, trooper(3, "  ")],
            "2026-12-12",
        );

        expect(query(links[0].url).to).toBe("Able.A");
        expect(left.map((t) => t.id)).toEqual([2, 3]);
    });

    it("encodes a username the query string would otherwise break", () => {
        const { links } = unsignedPm(
            "https://7cav.us",
            [trooper(1, "O'Neil & Sons.Q")],
            "2026-12-12",
        );

        expect(links[0].url).toContain("to=O'Neil%20%26%20Sons.Q&");
        expect(query(links[0].url).to).toBe("O'Neil & Sons.Q");
    });

    it("draws no link without a usable forum address", () => {
        expect(
            unsignedPm("", [trooper(1, "Able.A")], "2026-12-12").links,
        ).toEqual([]);
        expect(
            unsignedPm("7cav.us", [trooper(1, "Able.A")], "2026-12-12").links,
        ).toEqual([]);
        expect(
            unsignedPm(undefined, [trooper(1, "Able.A")], "2026-12-12").links,
        ).toEqual([]);
    });
});

describe("groupPmLinks", () => {
    const many = (n) =>
        Array.from({ length: n }, (_, i) => trooper(i + 1, `Name${i + 1}.X`));

    it(`splits a long list into links of at most ${PM_RECIPIENT_CAP} recipients, in order`, () => {
        const { links } = groupPmLinks("https://7cav.us", many(12), "T");

        expect(links.map((link) => link.names.length)).toEqual([5, 5, 2]);
        expect(query(links[2].url).to).toBe("Name11.X,Name12.X");
        expect(links.every((link) => query(link.url).title === "T")).toBe(true);
    });

    it("names each split link by the recipients it covers", () => {
        const { links } = groupPmLinks("https://7cav.us", many(11), "T");

        expect(links.map((_, i) => groupPmLabel(links, i))).toEqual([
            "PM 1 to 5",
            "PM 6 to 10",
            "PM 11",
        ]);
        expect(
            groupPmLabel(
                groupPmLinks("https://7cav.us", many(5), "T").links,
                0,
            ),
        ).toBe("PM on the forum");
    });

    it("names a recipient once", () => {
        const { links } = groupPmLinks(
            "https://7cav.us",
            [trooper(1, "Able.A"), trooper(2, "Able.A")],
            "T",
        );

        expect(query(links[0].url).to).toBe("Able.A");
    });
});

describe("makeupGroupPm", () => {
    it("opens one conversation to everyone who owes a make-up, titled for every week owed", () => {
        const owed = [
            { trooper: trooper(1, "Able.A"), weeks: ["2026-12-05"] },
            {
                trooper: trooper(2, "Baker.B"),
                weeks: ["2026-11-28", "2026-12-05"],
            },
            { trooper: trooper(3, null), weeks: ["2026-12-05"] },
        ];
        const { links, left } = makeupGroupPm("https://7cav.us", owed);

        expect(query(links[0].url)).toEqual({
            to: "Able.A,Baker.B",
            title: "Section practice makeup: weeks 28NOV26 to 04DEC26, 05DEC26 to 11DEC26",
            message: makeupPmMessage(["2026-11-28", "2026-12-05"]),
        });
        expect(left.map((t) => t.id)).toEqual([3]);
    });

    it("drafts the message with the weeks owed and the roll call thread when it is known", () => {
        const thread = "https://7cav.us/threads/roll-call.123/";
        const owed = [{ trooper: trooper(1, "Able.A"), weeks: ["2026-12-05"] }];

        expect(
            query(makeupGroupPm("https://7cav.us", owed, thread).links[0].url)
                .message,
        ).toBe(
            "You owe a section practice make-up for the week 05DEC26 to 11DEC26. Please attend another section's practice and let me know which one and when, so I can mark it on the roll call.\n\n" +
                `Roll call thread: ${thread}\n\nThanks,`,
        );
        expect(makeupPmMessage([])).toBe(
            "You owe a section practice make-up. Please attend another section's practice and let me know which one and when, so I can mark it on the roll call.\n\nThanks,",
        );
    });
});
