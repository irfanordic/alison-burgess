import { describe, expect, it } from "vitest";
import { addDays, clock, isValidDate, monthGrid, shift, weekDays } from "./calendar";

describe("monthGrid", () => {
  it("covers November 2026 in whole Sunday-to-Saturday weeks", () => {
    const weeks = monthGrid("2026-11-15");
    expect(weeks).toHaveLength(5);
    expect(weeks[0][0]).toBe("2026-11-01"); // Nov 1, 2026 is a Sunday
    expect(weeks.at(-1)!.at(-1)).toBe("2026-12-05");
    expect(weeks.every((week) => week.length === 7)).toBe(true);
  });

  it("starts in the previous month when the 1st isn't a Sunday", () => {
    expect(monthGrid("2027-01-10")[0][0]).toBe("2026-12-27"); // Jan 1, 2027 is a Friday
  });

  it("needs six rows for a long month that starts late in the week", () => {
    expect(monthGrid("2027-05-01")).toHaveLength(6); // May 2027 starts on a Saturday
  });

  it("handles February in a leap year", () => {
    expect(monthGrid("2028-02-01").flat()).toContain("2028-02-29");
  });
});

describe("weekDays", () => {
  it("returns Sunday to Saturday around the date", () => {
    expect(weekDays("2026-11-04")).toEqual(["2026-11-01", "2026-11-02", "2026-11-03", "2026-11-04", "2026-11-05", "2026-11-06", "2026-11-07"]);
  });
});

describe("shift", () => {
  it("moves by a whole week", () => {
    expect(shift("2026-12-29", "week", 1)).toBe("2027-01-05");
  });

  it("moves by a month, clamping to the last day", () => {
    expect(shift("2027-01-31", "month", 1)).toBe("2027-02-28");
    expect(shift("2028-03-31", "month", -1)).toBe("2028-02-29");
    expect(shift("2026-12-15", "month", 1)).toBe("2027-01-15");
  });
});

describe("addDays", () => {
  it("is never thrown off by daylight saving (Nov 1, 2026 in the US)", () => {
    expect(addDays("2026-10-31", 1)).toBe("2026-11-01");
    expect(addDays("2026-11-01", 1)).toBe("2026-11-02");
    expect(addDays("2027-03-14", 1)).toBe("2027-03-15"); // DST starts
  });
});

describe("isValidDate", () => {
  it("accepts real dates only", () => {
    expect(isValidDate("2026-11-04")).toBe(true);
    expect(isValidDate("2026-02-30")).toBe(false);
    expect(isValidDate("next tuesday")).toBe(false);
    expect(isValidDate(undefined)).toBe(false);
  });
});

describe("clock", () => {
  it("formats 24-hour times for people", () => {
    expect(clock("09:00")).toBe("9:00 AM");
    expect(clock("00:30")).toBe("12:30 AM");
    expect(clock("12:00")).toBe("12:00 PM");
    expect(clock("14:05")).toBe("2:05 PM");
  });
});
