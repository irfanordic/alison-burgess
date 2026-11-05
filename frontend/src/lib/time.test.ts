import { describe, expect, it } from "vitest";
import { addDays, centsToInput, formatElapsed, formatHours, formatMoney, parseDuration, parseMoney, roundSeconds, sumEntries, weekStart } from "./time";
import type { TimeEntry } from "./types";

describe("parseDuration", () => {
  it("reads decimal hours and clock-style durations as minutes", () => {
    expect(parseDuration("1.3")).toBe(78);
    expect(parseDuration(".5")).toBe(30);
    expect(parseDuration("2")).toBe(120);
    expect(parseDuration("1:20")).toBe(80);
    expect(parseDuration(" 0:06 ")).toBe(6);
  });

  it("rejects things that aren't a positive duration", () => {
    for (const input of ["", "0", "0:00", "abc", "1:75", "-1", "1.2.3", "100"]) {
      expect(parseDuration(input), input).toBeNull();
    }
  });
});

describe("formatElapsed", () => {
  it("shows hours, minutes and seconds", () => {
    expect(formatElapsed(0)).toBe("0:00:00");
    expect(formatElapsed(425)).toBe("0:07:05");
    expect(formatElapsed(3 * 3600 + 61)).toBe("3:01:01");
    expect(formatElapsed(-5)).toBe("0:00:00");
  });
});

describe("roundSeconds", () => {
  it("matches the API's rounding rules (the same cases as TimerTest)", () => {
    expect(roundSeconds(47 * 60, "up")).toBe(48);
    expect(roundSeconds(8 * 60, "nearest")).toBe(6);
    expect(roundSeconds(9 * 60, "nearest")).toBe(12);
    expect(roundSeconds(11 * 60, "down")).toBe(6);
  });

  it("never logs less than a tenth of an hour", () => {
    expect(roundSeconds(0, "up")).toBe(6);
    expect(roundSeconds(60, "down")).toBe(6);
  });

  it("writes minutes as tenths of an hour", () => {
    expect(formatHours(6)).toBe("0.1");
    expect(formatHours(78)).toBe("1.3");
    expect(formatHours(120)).toBe("2.0");
  });
});

describe("money", () => {
  it("formats cents as dollars", () => {
    expect(formatMoney(123450)).toBe("$1,234.50");
    expect(formatMoney(0)).toBe("$0.00");
  });

  it("parses typed amounts into cents without floating-point surprises", () => {
    expect(parseMoney("250")).toBe(25000);
    expect(parseMoney("$1,250.5")).toBe(125050);
    expect(parseMoney("0.29")).toBe(29); // 0.29 * 100 is 28.999999999999996 in floating point
    expect(parseMoney("12.345")).toBeNull();
    expect(parseMoney("abc")).toBeNull();
  });

  it("shows a rate in an input the way it would be typed", () => {
    expect(centsToInput(25000)).toBe("250");
    expect(centsToInput(12550)).toBe("125.50");
  });
});

describe("weeks", () => {
  it("finds the Monday of a week and moves by days", () => {
    expect(weekStart("2026-11-04")).toBe("2026-11-02"); // Wednesday
    expect(weekStart("2026-11-08")).toBe("2026-11-02"); // Sunday belongs to the week before
    expect(weekStart("2026-11-02")).toBe("2026-11-02");
    expect(addDays("2026-12-28", 7)).toBe("2027-01-04");
  });
});

describe("sumEntries", () => {
  const entry = (id: number, minutes: number, billable: boolean, amount_cents?: number): TimeEntry => ({
    id, matter_id: 1, worked_on: "2026-11-04", minutes, hours: "", description: "", billable, amount_cents, can_edit: true,
  });

  it("adds hours, billable hours and the billable amount", () => {
    expect(sumEntries([entry(1, 78, true, 32500), entry(2, 6, true, 1256), entry(3, 60, false, 25000)])).toEqual({
      hours: "2.4",
      billableHours: "1.4",
      amountCents: 33756,
    });
    expect(sumEntries([])).toEqual({ hours: "0.0", billableHours: "0.0", amountCents: 0 });
  });

  it("has no amount when the viewer isn't sent amounts", () => {
    expect(sumEntries([entry(1, 30, true)]).amountCents).toBeNull();
  });
});
