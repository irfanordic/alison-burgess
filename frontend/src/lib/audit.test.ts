import { describe, expect, it } from "vitest";
import { auditLabel, auditLink, auditValue, describeChanges } from "./audit";

describe("auditLabel and auditValue", () => {
  it("turns column names and values into words", () => {
    expect(auditLabel("closing_reason")).toBe("Closing reason");
    expect(auditLabel("total_cents")).toBe("Total");
    expect(auditValue("total_cents", 250000)).toBe("$2,500.00");
    expect(auditValue("billable", true)).toBe("Yes");
    expect(auditValue("closed_on", null)).toBe("—");
  });
});

describe("describeChanges", () => {
  it("lists what a new record was created with, without ids", () => {
    expect(describeChanges({ before: null, after: { matter_id: 4, minutes: 48, billable: true }, metadata: { source: "timer" } })).toEqual([
      "Minutes: 48",
      "Billable: Yes",
      "Source: timer",
    ]);
  });

  it("shows an edit as before → after, skipping unchanged fields", () => {
    expect(describeChanges({ before: { title: "Will", status: "open" }, after: { title: "Will and trust", status: "open" }, metadata: null })).toEqual([
      "Title: Will → Will and trust",
    ]);
  });

  it("shows what was removed", () => {
    expect(describeChanges({ before: { closing_reason: "Estate settled" }, after: null, metadata: null })).toEqual(["Closing reason: Estate settled"]);
  });

  it("caps long lists", () => {
    const after = Object.fromEntries(Array.from({ length: 9 }, (_, i) => [`field_${i}`, i]));
    const lines = describeChanges({ before: null, after, metadata: null });
    expect(lines).toHaveLength(7);
    expect(lines.at(-1)).toBe("+3 more");
  });
});

describe("auditLink", () => {
  it("links to records that have a page", () => {
    expect(auditLink("App\\Models\\Matter", 4)).toBe("/matters/4");
    expect(auditLink("App\\Models\\TimeEntry", 9)).toBeNull();
    expect(auditLink(null, null)).toBeNull();
  });
});
