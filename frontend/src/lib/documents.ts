import type { MatterDocument } from "./types";

/** Must match DocumentController::MAX_KILOBYTES. Checked here too so a huge file fails at once, not after a long upload. */
export const MAX_UPLOAD_BYTES = 50 * 1024 * 1024;

/** What the file picker offers. The server checks the real contents either way. */
export const ACCEPT = ".pdf,.docx,.jpg,.jpeg,.png,.webp,.heic,application/pdf,image/*";

/** Suggested when filing a document; any folder name can be typed. */
export const SUGGESTED_FOLDERS = ["Court filings", "Correspondence", "Medical", "Financial", "Signed originals", "Identity documents"];

/** 1536 → "1.5 KB", 52428800 → "50 MB". */
export function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  const units = ["KB", "MB", "GB"];
  let value = bytes / 1024;
  let unit = 0;
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit++;
  }
  return `${value >= 10 ? Math.round(value) : Math.round(value * 10) / 10} ${units[unit]}`;
}

/** A short, human label for a file type. */
export function fileKind(mimeType: string): string {
  if (mimeType === "application/pdf") return "PDF";
  if (mimeType.includes("wordprocessingml")) return "Word";
  if (mimeType.startsWith("image/")) return "Image";
  return "File";
}

/**
 * Groups documents by folder, in the order the API sent them (folders A–Z),
 * with documents that aren't in a folder last.
 */
export function byFolder(documents: MatterDocument[]): { folder: string | null; documents: MatterDocument[] }[] {
  const groups = new Map<string | null, MatterDocument[]>();
  for (const document of documents) {
    groups.set(document.folder, [...(groups.get(document.folder) ?? []), document]);
  }
  return [...groups.entries()]
    .sort(([a], [b]) => (a === null ? 1 : b === null ? -1 : a.localeCompare(b)))
    .map(([folder, documents]) => ({ folder, documents }));
}
