import type { ParticipantRole, PayerType, PracticeArea } from "./types";

// Mirrors the backend enums (App\Enums\*). The API validates; these only drive the UI.

export const PRACTICE_AREAS: { value: PracticeArea; label: string }[] = [
  { value: "estate_planning", label: "Estate planning" },
  { value: "probate", label: "Probate" },
  { value: "guardianship", label: "Guardianship" },
  { value: "mental_health", label: "Mental health" },
  { value: "other", label: "Other" },
];

export const PAYER_TYPES: { value: PayerType; label: string }[] = [
  { value: "private_flat_fee", label: "Private — flat fee" },
  { value: "private_hourly", label: "Private — hourly" },
  { value: "private_flat_fee_hourly", label: "Private — flat fee + hourly" },
  { value: "court_appointed", label: "Court-appointed (CPCS)" },
  { value: "pro_bono", label: "Pro bono" },
];

/** Mirrors PayerType::defaultsToBillable() / allowsBillableTime() — the API enforces them. */
export function billableByDefault(payer: PayerType): boolean {
  return payer !== "private_flat_fee" && payer !== "pro_bono";
}

export function allowsBillableTime(payer: PayerType): boolean {
  return payer !== "pro_bono";
}

export const PARTICIPANT_ROLES: { value: ParticipantRole; label: string }[] = [
  { value: "client", label: "Client" },
  { value: "respondent", label: "Respondent" },
  { value: "petitioner", label: "Petitioner" },
  { value: "personal_representative", label: "Personal representative" },
  { value: "decedent", label: "Decedent" },
  { value: "guardian", label: "Guardian" },
  { value: "family_member", label: "Family member" },
  { value: "opposing_party", label: "Opposing party" },
  { value: "opposing_counsel", label: "Opposing counsel" },
  { value: "clinician", label: "Clinician" },
  { value: "court", label: "Court" },
  { value: "other", label: "Other" },
];

export const selectClass =
  "h-9 w-full rounded-lg border border-input bg-transparent px-2.5 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 aria-invalid:border-destructive dark:bg-input/30";

/** One row per matter with all of a person's roles in it ("Client, Respondent"), not one row per role. */
export function groupRolesByMatter<T extends { reference: string; title: string; status: string }>(
  items: T[],
  roleOf: (item: T) => string,
): (T & { roles: string[] })[] {
  const byMatter = new Map<string, T & { roles: string[] }>();
  for (const item of items) {
    const existing = byMatter.get(item.reference);
    if (existing) existing.roles.push(roleOf(item));
    else byMatter.set(item.reference, { ...item, roles: [roleOf(item)] });
  }
  return [...byMatter.values()];
}
