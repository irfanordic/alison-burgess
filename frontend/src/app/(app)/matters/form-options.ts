import "server-only";
import { backendGet } from "@/lib/server-api";
import type { ConflictCheck, Paginated, Team } from "@/lib/types";

/** Choices for the matter form: who can be responsible, and which checks are cleared. */
export async function matterFormOptions() {
  const [team, checks] = await Promise.all([
    backendGet<Team>("/api/members"),
    backendGet<Paginated<ConflictCheck>>("/api/conflict-checks"),
  ]);

  const teammates = (team.data?.members ?? [])
    .filter((member) => member.role !== "paralegal")
    .map((member) => ({ id: member.id, label: member.name }));

  const clearedChecks = (checks.data?.data ?? [])
    .filter((check) => check.decision === "clear" || check.decision === "waived")
    .map((check) => ({
      id: check.id,
      label: `${check.subject || check.parties.map((party) => party.name).join(", ")} (${check.decision})`,
    }));

  return { teammates, clearedChecks };
}
