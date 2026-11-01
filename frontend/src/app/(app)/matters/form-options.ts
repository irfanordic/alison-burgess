import "server-only";
import { backendGet } from "@/lib/server-api";
import type { ConflictCheck, Paginated, RateSettings, Team } from "@/lib/types";

/** Choices for the matter form: who can be responsible, which checks are cleared, and (for billing people) rate tiers. */
export async function matterFormOptions() {
  const [team, checks, rates] = await Promise.all([
    backendGet<Team>("/api/members"),
    backendGet<Paginated<ConflictCheck>>("/api/conflict-checks"),
    backendGet<RateSettings>("/api/rate-tiers"), // 403 for paralegals: then the form hides the tier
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

  const rateTiers = rates.status === 200 ? (rates.data?.data ?? []) : null;

  return { teammates, clearedChecks, rateTiers };
}
