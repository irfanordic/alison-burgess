import { describe, expect, it } from "vitest";
import { pageHref, pageParam, pageSummary } from "./pagination";

describe("pageParam", () => {
  it("reads a page number from the URL, falling back to 1", () => {
    expect(pageParam("3")).toBe(3);
    expect(pageParam(undefined)).toBe(1);
    expect(pageParam("0")).toBe(1);
    expect(pageParam("-2")).toBe(1);
    expect(pageParam("2; drop table")).toBe(1);
    expect(pageParam(["2", "3"])).toBe(1);
  });
});

describe("pageHref", () => {
  it("keeps the list's filters and adds the page", () => {
    expect(pageHref("/matters", { status: "open", q: "rivera" }, 3)).toBe("/matters?status=open&q=rivera&page=3");
  });

  it("drops empty filters and leaves page 1 off", () => {
    expect(pageHref("/matters", { status: "open", q: "", practice_area: null }, 1)).toBe("/matters?status=open");
    expect(pageHref("/conflicts", {}, 1)).toBe("/conflicts");
  });

  it("never doubles up an old page filter", () => {
    expect(pageHref("/billing", { status: "paid", page: "4" }, 2)).toBe("/billing?status=paid&page=2");
  });
});

describe("pageSummary", () => {
  it("says which rows are on screen", () => {
    expect(pageSummary(1, 25, 112, "matters")).toBe("Showing 1–25 of 112 matters");
    expect(pageSummary(5, 25, 112, "matters")).toBe("Showing 101–112 of 112 matters");
  });

  it("explains an empty page past the end", () => {
    expect(pageSummary(9, 25, 112, "matters")).toBe("No matters on page 9");
  });
});
