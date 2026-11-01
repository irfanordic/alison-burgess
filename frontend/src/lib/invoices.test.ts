import { describe, expect, it } from "vitest";
import { linesBySection, overdueText } from "./invoices";
import type { InvoiceLine } from "./types";

const line = (id: number, kind: InvoiceLine["kind"], section: InvoiceLine["section"]): InvoiceLine => ({
  id, kind, section, date: null, description: "", timekeeper: null, hours: null, rate_cents: null, amount_cents: 100,
});

describe("linesBySection", () => {
  it("groups lines into fees, expenses and pass-through costs, skipping empty sections", () => {
    const groups = linesBySection([line(1, "flat_fee", "fees"), line(2, "pass_through", "pass_through"), line(3, "time", "fees")]);

    expect(groups.map((g) => g.key)).toEqual(["fees", "pass_through"]);
    expect(groups[0].lines.map((l) => l.id)).toEqual([1, 3]);
  });
});

describe("overdueText", () => {
  it("says how late an unpaid invoice is", () => {
    expect(overdueText(0)).toBe("not overdue");
    expect(overdueText(1)).toBe("1 day overdue");
    expect(overdueText(65)).toBe("65 days overdue");
  });
});
