import { describe, expect, it } from "vitest";
import { deadlinesToCheck, matterTabFrom, openTasks } from "./matter-tabs";
import type { Deadline, DeadlineStatus, Task } from "./types";

describe("matterTabFrom", () => {
  it("opens the tab named in the URL", () => {
    expect(matterTabFrom("tasks")).toBe("tasks");
    expect(matterTabFrom("people")).toBe("people");
  });

  it("opens Deadlines when there's no tab, or one it doesn't know", () => {
    expect(matterTabFrom(undefined)).toBe("deadlines");
    expect(matterTabFrom(null)).toBe("deadlines");
    expect(matterTabFrom("")).toBe("deadlines");
    expect(matterTabFrom("<script>")).toBe("deadlines");
  });

  it("sends the old section names to the tab that holds them now", () => {
    expect(matterTabFrom("hearings")).toBe("deadlines");
    expect(matterTabFrom("billing")).toBe("time");
  });

  it("uses the first value when the URL repeats ?tab=", () => {
    expect(matterTabFrom(["emails", "tasks"])).toBe("emails");
  });
});

describe("deadlinesToCheck", () => {
  const deadline = (status: DeadlineStatus) => ({ status }) as Deadline;

  it("counts calculated deadlines a lawyer hasn't confirmed yet", () => {
    expect(deadlinesToCheck([deadline("unconfirmed"), deadline("needs_review"), deadline("confirmed")])).toBe(2);
  });

  it("leaves out deadlines still waiting for a date: there's nothing to confirm yet", () => {
    expect(deadlinesToCheck([deadline("needs_date"), deadline("confirmed")])).toBe(0);
  });
});

describe("openTasks", () => {
  it("counts tasks not done yet", () => {
    const tasks = [{ done: false }, { done: true }, { done: false }] as Task[];
    expect(openTasks(tasks)).toBe(2);
    expect(openTasks([])).toBe(0);
  });
});
