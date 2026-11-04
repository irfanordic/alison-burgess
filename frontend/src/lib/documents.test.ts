import { describe, expect, it } from "vitest";
import { byFolder, fileKind, formatBytes } from "./documents";
import type { MatterDocument } from "./types";

function doc(id: number, folder: string | null): MatterDocument {
  return { id, matter_id: 1, name: `Doc ${id}`, folder, original_held_at: null, archived: false, versions: [] };
}

describe("formatBytes", () => {
  it("uses the largest unit that keeps the number readable", () => {
    expect(formatBytes(512)).toBe("512 B");
    expect(formatBytes(1536)).toBe("1.5 KB");
    expect(formatBytes(250 * 1024)).toBe("250 KB");
    expect(formatBytes(50 * 1024 * 1024)).toBe("50 MB");
  });
});

describe("fileKind", () => {
  it("names the types we accept", () => {
    expect(fileKind("application/pdf")).toBe("PDF");
    expect(fileKind("application/vnd.openxmlformats-officedocument.wordprocessingml.document")).toBe("Word");
    expect(fileKind("image/heic")).toBe("Image");
  });
});

describe("byFolder", () => {
  it("lists folders A–Z and puts documents without a folder last", () => {
    const groups = byFolder([doc(1, null), doc(2, "Medical"), doc(3, "Court filings"), doc(4, "Medical")]);

    expect(groups.map((g) => g.folder)).toEqual(["Court filings", "Medical", null]);
    expect(groups[1].documents.map((d) => d.id)).toEqual([2, 4]);
  });
});
